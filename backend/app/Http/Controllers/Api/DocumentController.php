<?php

namespace App\Http\Controllers\Api;

use App\Constants\DocumentLimits;
use App\Http\Controllers\Controller;
use App\Rules\SupportedDocument;
use App\Services\DocumentReader;
use App\Services\DocumentReviewService;
use App\Services\DocumentVault;
use App\Services\GroqReview;
use App\Services\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller
{
    private function owner(Request $request): int
    {
        abort_if($request->query->has('password') || $request->query->has('password_confirmation') || $request->query->has('legacy_password'), 400);
        $member = $request->user('member');
        abort_unless($member, 401);
        abort_unless($member->role->isMember(), 403);

        return $member->id;
    }

    public function index(Request $request, UploadLimits $limits): JsonResponse
    {
        $owner = $this->owner($request);
        $items = DB::table('documents')->where('user_id', $owner)
            ->latest()->orderBy('id')->get(['id', 'encrypted_name', 'created_at'])
            ->map(fn (object $row): array => [
                'id' => $row->id, 'name' => Crypt::decryptString($row->encrypted_name), 'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
            ]);

        return response()->json([
            'documents' => $items,
            'limits' => [
                'pdfMb' => DocumentLimits::PDF_MB,
                'otherMb' => DocumentLimits::OTHER_MB,
                'photosPerDay' => $limits->hasImagePlan($owner) ? null : DocumentLimits::FREE_PHOTOS_PER_DAY,
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, DocumentVault $vault, DocumentReader $reader, UploadLimits $limits): JsonResponse
    {
        $owner = $this->owner($request);
        if (array_diff(array_keys($request->allFiles()), ['document'])) {
            throw ValidationException::withMessages(['document' => 'Upload one document at a time.']);
        }
        $upload = $request->file('document');
        $isPdf = $upload instanceof UploadedFile && strtolower($upload->getClientOriginalExtension()) === 'pdf';
        $maxMb = $isPdf ? DocumentLimits::PDF_MB : DocumentLimits::OTHER_MB;
        $input = $request->validate([
            'document' => ['bail', 'required', 'file', 'max:'.($maxMb * 1024), new SupportedDocument],
        ], ['document.max' => "Choose a file up to $maxMb MB.", 'document.uploaded' => 'Upload failed. PDFs can be up to '.DocumentLimits::PDF_MB.' MB, images and Word files up to '.DocumentLimits::OTHER_MB.' MB.']);
        $file = $input['document'];
        $type = $limits->documentType($file);
        $id = (string) Str::uuid();
        $name = $file->getClientOriginalName();
        $encryptedName = Crypt::encryptString($name);
        $payload = $reader->prepare($file);
        $sealed = $vault->seal($payload, "$owner:$id:$encryptedName");
        $createdAt = DB::transaction(function () use ($owner, $type, $limits, $id, $encryptedName, $sealed): Carbon {
            if ($type === 'image') {
                // Serialize concurrent photo uploads even when there is no previous document to lock.
                DB::table('users')->where('id', $owner)->lockForUpdate()->first(['id']);
            }
            $createdAt = now()->startOfSecond();
            if ($type === 'image') {
                $limits->checkPhoto($owner, $createdAt);
            }
            DB::table('documents')->insert([
                'id' => $id, 'user_id' => $owner, 'encrypted_name' => $encryptedName, 'document_type' => $type,
                'ciphertext' => $sealed, 'created_at' => $createdAt, 'updated_at' => $createdAt,
            ]);

            return $createdAt;
        });

        return response()->json(['id' => $id, 'name' => $name, 'created_at' => $createdAt->toIso8601String()], 201)->header('Cache-Control', 'private, no-store');
    }

    public function open(Request $request, string $id, DocumentVault $vault, DocumentReader $reader, GroqReview $groq): JsonResponse
    {
        $owner = $this->owner($request);
        $member = $request->user('member');
        $input = $request->validate([
            'password' => ['sometimes', 'string', 'max:256'],
            'legacy_password' => ['sometimes', 'string', 'max:256'],
            'reader_token' => ['sometimes', 'string', 'size:'.DocumentLimits::READER_TOKEN_LENGTH],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $row = DB::table('documents')->where('user_id', $owner)->where('id', $id)->first();
        abort_unless($row, 404);

        $context = "$owner:$id:$row->encrypted_name";
        $session = $request->session();
        $continuing = $this->hasReaderAccess($request, $owner, $id, $input['reader_token'] ?? null);
        $key = "reader-attempts:$owner";
        if (! $continuing) {
            abort_if(RateLimiter::tooManyAttempts($key, 5), 429);
            if ($member->google_id) {
                $proof = $session->get('google_reader');
                if (! $proof || $proof['owner'] !== $owner || $proof['id'] !== $id || $proof['expires'] <= time()) {
                    throw ValidationException::withMessages(['google' => 'Verify your Google account to continue.']);
                }
            } elseif (! isset($input['password']) || ! Hash::check($input['password'], $member->password)) {
                RateLimiter::hit($key, 60);
                throw ValidationException::withMessages(['password' => 'Enter your current ReadMyPact account password.']);
            }
        }

        if (str_starts_with($row->ciphertext, 'v1.')) {
            try {
                $payload = $vault->unlockLegacy($row->ciphertext, $input['legacy_password'] ?? $input['password'] ?? '', $context);
            } catch (ValidationException $exception) {
                RateLimiter::hit($key, 60);
                throw $exception;
            }
            DB::table('documents')->where('user_id', $owner)->where('id', $id)
                ->where('ciphertext', 'like', 'v1.%')->update([
                    'ciphertext' => $vault->seal($payload, $context), 'updated_at' => now(),
                ]);
        } else {
            $payload = $vault->unlock($row->ciphertext, $context);
        }

        if (! $continuing) {
            RateLimiter::clear($key);
            $session->forget('google_reader');
        }
        $page = $reader->page($payload, (int) ($input['page'] ?? 1));
        $token = Str::random(DocumentLimits::READER_TOKEN_LENGTH);
        $session->put('reader', ['owner' => $owner, 'id' => $id, 'token' => $token, 'expires' => now()->addMinutes(DocumentLimits::READER_SESSION_MINUTES)->timestamp]);
        $page['reader_token'] = $token;
        $page['ai_available'] = $groq->configured();

        return response()->json($page)
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    private function hasReaderAccess(Request $request, int $owner, string $id, ?string $token): bool
    {
        $access = $request->session()->get('reader');

        return $token !== null && $access && $access['owner'] === $owner && $access['id'] === $id
            && $access['expires'] > now()->timestamp && hash_equals($access['token'], $token);
    }

    public function review(Request $request, string $id, DocumentVault $vault, DocumentReader $reader, DocumentReviewService $service, GroqReview $groq): JsonResponse
    {
        $owner = $this->owner($request);
        $input = validator($request->post(), [
            'reader_token' => ['required', 'string', 'size:'.DocumentLimits::READER_TOKEN_LENGTH],
            'mode' => ['required', 'in:local,groq,questions,translate'],
            'consent' => ['sometimes', 'accepted'],
            'refresh' => ['sometimes', 'boolean'],
            'language' => ['required_if:mode,translate', 'in:hi,bn,ta,te,mr,gu,kn,ml,pa,ur,es,fr,ar'],
            'review' => ['sometimes', 'array'],
        ])->validate();
        abort_unless($this->hasReaderAccess($request, $owner, $id, $input['reader_token']), 403);
        $row = DB::table('documents')->where('user_id', $owner)->where('id', $id)->first();
        abort_unless($row, 404);

        if ($input['mode'] === 'translate') {
            $languageNames = ['hi' => 'Hindi', 'bn' => 'Bengali', 'ta' => 'Tamil', 'te' => 'Telugu', 'mr' => 'Marathi', 'gu' => 'Gujarati', 'kn' => 'Kannada', 'ml' => 'Malayalam', 'pa' => 'Punjabi', 'ur' => 'Urdu', 'es' => 'Spanish', 'fr' => 'French', 'ar' => 'Arabic'];
            $review = $input['review'] ?? ($row->question_review_ciphertext
                ? json_decode(Crypt::decryptString($row->question_review_ciphertext), true, flags: JSON_THROW_ON_ERROR)
                : null);
            abort_unless(is_array($review), 409, 'Run a document review before translating it.');
            $reviewHash = hash('sha256', json_encode($review, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $cache = $row->review_translation_cache_ciphertext
                ? json_decode(Crypt::decryptString($row->review_translation_cache_ciphertext), true, flags: JSON_THROW_ON_ERROR)
                : [];
            $cacheKey = $input['language'].':'.$reviewHash;
            if (isset($cache[$cacheKey])) {
                return response()->json($cache[$cacheKey])->header('Cache-Control', 'private, no-store');
            }
            $labels = [
                'back' => 'Back to document', 'refresh' => 'Refresh suggestions', 'spot' => 'Spot Important Details',
                'translate' => 'Translate', 'show_english' => 'Show English', 'choose_language' => 'Choose a language',
                'translation_sharing' => 'Translation sends the review and its quoted text to Groq. The original file is not sent.',
                'translating' => 'Translating review…', 'checking' => 'Checking text…', 'heading' => 'What you may want to check',
                'purpose' => 'About this document', 'clarification' => 'Things that may need clarification',
                'nothing_unclear' => 'We didn’t find anything unclear in the text we could read.',
                'skipped_before' => 'We couldn’t check pages', 'skipped_after' => '.',
                'questions' => 'Questions you may want to ask', 'issuer' => 'Questions for the other person or company',
                'original_wording' => 'See original wording', 'translation_notice' => 'This translation was made by AI. Check important wording against the original document.',
                'details_found' => 'Details we found',
                'local_note' => 'We checked the readable text for common keywords. We may miss details in scanned pages, pictures, or the page layout. Check the original document too.',
                'no_match' => 'We didn’t find a match here. Please check the document yourself too.',
                'category_risks' => 'Possible problems', 'category_pricing' => 'Rent and payments',
                'category_exceptions' => 'Exceptions and special rules', 'category_coverage' => 'What each person must do',
            ];
            $cache[$cacheKey] = $groq->translateQuestionReview($review, $labels, $languageNames[$input['language']]);
            DB::table('documents')->where('user_id', $owner)->where('id', $id)->update([
                'review_translation_cache_ciphertext' => Crypt::encryptString(json_encode($cache, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
                'updated_at' => now(),
            ]);

            return response()->json($cache[$cacheKey])->header('Cache-Control', 'private, no-store');
        }

        if ($input['mode'] === 'questions' && ! ($input['refresh'] ?? false) && $row->question_review_ciphertext) {
            return response()->json(json_decode(Crypt::decryptString($row->question_review_ciphertext), true, flags: JSON_THROW_ON_ERROR))
                ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
        }

        if (in_array($input['mode'], ['groq', 'questions'], true) && ($input['consent'] ?? null) !== '1' && ($input['consent'] ?? null) !== true) {
            throw ValidationException::withMessages(['consent' => 'Please confirm before sending readable document text for AI review.']);
        }

        $payload = $vault->unlock($row->ciphertext, "$owner:$id:$row->encrypted_name");
        $text = $reader->reviewText($payload);

        $review = $service->review($text['sources'], $text['skipped'], $input['mode']);
        if ($input['mode'] === 'questions') {
            DB::table('documents')->where('user_id', $owner)->where('id', $id)->update([
                'question_review_ciphertext' => Crypt::encryptString(json_encode($review, JSON_THROW_ON_ERROR)),
                'updated_at' => now(),
            ]);
        }

        return response()->json($review)
            ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }
}
