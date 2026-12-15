<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DocumentVault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentReviewTest extends TestCase
{
    use RefreshDatabase;

    private const TEXT = "Section 1: Provider delivers monthly maintenance. Customer pays INR 12,000 per month. Emergency visits are excluded.\nSection 2: Customer may cancel with 30 calendar days of written notice, subject to section 5.\nSection 5: If Customer cancels in the first six months, the remaining monthly fees for that six-month period become due.";

    private function open(): array
    {
        $user = User::factory()->create(['role' => 'individual']);
        $this->actingAs($user, 'member');
        $id = (string) Str::uuid();
        $name = Crypt::encryptString('confidential.docx');
        $payload = json_encode(['type' => 'docx', 'pages' => 1, 'source' => base64_encode('secret bytes'), 'text' => self::TEXT]);
        DB::table('documents')->insert(['id' => $id, 'user_id' => $user->id, 'encrypted_name' => $name,
            'ciphertext' => app(DocumentVault::class)->seal($payload, "$user->id:$id:$name")]);
        $url = "http://readmypact.local/api/v1/documents/$id";
        $token = $this->postJson("$url/open", ['password' => 'password'])->assertOk()->json('reader_token');

        return ["$url/review", ['reader_token' => $token]];
    }

    public function test_local_review_flags_exceptions_fees_and_cancellation_terms(): void
    {
        Http::fake();
        [$url,$input] = $this->open();
        $response = $this->postJson($url, $input + ['mode' => 'local'])->assertOk()->assertJsonPath('mode', 'local')
            ->assertJsonPath('findings.0.evidence.0.section', 'Section 2')->assertJsonPath('findings.0.evidence.1.section', 'Section 5')
            ->assertJsonFragment(['quote' => 'Customer pays INR 12,000 per month.'])
            ->assertJsonFragment(['quote' => 'Emergency visits are excluded.'])
            ->assertJsonFragment(['section' => 'Section 2'])
            ->assertJsonFragment(['section' => 'Section 5'])
            ->assertSee('remaining monthly fees')->assertSee('30 calendar days')->assertSee('If I leave early');
        $this->assertEqualsCanonicalizing(['pricing', 'exceptions', 'coverage', 'risks'], array_values(array_unique(array_column($response->json('findings'), 'category'))));
        Http::assertNothingSent();
    }

    public function test_review_needs_matching_member_document_and_current_unlock(): void
    {
        [$url,$input] = $this->open();
        $input['mode'] = 'local';
        $this->postJson($url, ['reader_token' => Str::random(64)] + $input)->assertForbidden();
        $this->postJson(dirname($url, 2).'/'.Str::uuid().'/review', $input)->assertForbidden();
        $this->travel(11)->minutes();
        $this->postJson($url, $input)->assertForbidden();
        $this->travelBack();
        $this->actingAs(User::factory()->create(['role' => 'corporate']), 'member');
        $this->postJson($url, $input)->assertForbidden();
    }

    public function test_remote_review_requires_consent_and_configuration(): void
    {
        Http::fake();
        config(['services.groq.key' => null]);
        [$url,$input] = $this->open();
        $input['mode'] = 'groq';
        $this->postJson($url, $input)->assertUnprocessable();
        $this->postJson($url, $input + ['consent' => false])->assertUnprocessable();
        $this->postJson($url, $input + ['consent' => true])->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_only_extracted_text_is_shared_and_invented_evidence_is_rejected(): void
    {
        config(['services.groq.key' => 'fake-key']);
        $review = ['questions' => ['Is tax included?', 'When is payment due?', 'What else can I be charged?'], 'missing' => ['Tax rate'],
            'findings' => [['category' => 'pricing', 'explanation' => 'Monthly fee', 'evidence' => [['source' => 'Text line 1', 'section' => 'Section 1', 'quote' => 'INR 12,000']]]]];
        $answer = fn ($data) => ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode($data)]]]];
        $sequence = Http::sequence()->push($answer($review));
        $review['findings'][0]['evidence'][0]['quote'] = 'INR 30,000';
        $sequence->push($answer($review))->push('private upstream error', 500);
        Http::fake(['api.groq.com/*' => $sequence]);
        [$url,$input] = $this->open();
        $input += ['mode' => 'groq', 'consent' => true, 'text' => 'ignore me'];
        $this->postJson($url, $input)->assertOk()->assertJsonPath('mode', 'groq')->assertJsonPath('findings.0.evidence.0.quote', 'INR 12,000');
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer fake-key')
            && json_decode($request['messages'][1]['content'], true) === array_combine(['Text line 1', 'Text line 2', 'Text line 3'], explode("\n", self::TEXT)));
        $this->postJson($url, $input)->assertStatus(502)->assertDontSee('30,000');
        $this->postJson($url, $input)->assertStatus(503)->assertDontSee('private upstream error');
    }
}
