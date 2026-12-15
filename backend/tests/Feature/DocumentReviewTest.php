<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DocumentReader;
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

    public function test_question_help_requires_consent_before_calling_groq(): void
    {
        config(['services.groq.key' => 'fake-key']);
        Http::fake();
        [$url, $input] = $this->openWithSources(['Page 1' => 'Refunds are available for unused days.'], [], 0);
        $this->postJson($url, $input + ['mode' => 'questions'])->assertUnprocessable();
        $this->postJson($url, $input + ['mode' => 'questions', 'consent' => false])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_refund_deadline_can_only_be_suggested_as_an_explicit_evidence_gap(): void
    {
        config(['services.groq.key' => 'fake-key']);
        $sources = ['Page 1' => 'Customers may request refunds for unused days.'];
        $review = $this->questionResult();
        $review['ask_issuer'] = [[
            'question' => 'What is the deadline for requesting a refund?',
            'why_it_matters' => 'The supplied text describes refunds but gives no deadline.',
            'evidence' => [],
            'evidence_gap' => 'Evidence gap: The supplied text gives no refund request deadline.',
        ]];
        $invalid = $review;
        $invalid['ask_issuer'][0]['evidence_gap'] = null;
        Http::fake(['api.groq.com/*' => Http::sequence()
            ->push($this->groqAnswer($review))->push($this->groqAnswer($invalid))]);
        [$url, $input] = $this->openWithSources($sources, [], 2);
        $this->postJson($url, $input + ['mode' => 'questions', 'consent' => true])->assertOk()
            ->assertJsonPath('ask_issuer.0.evidence_gap', 'Evidence gap: The supplied text gives no refund request deadline.');
        $this->postJson($url, $input + ['mode' => 'questions', 'consent' => true])->assertStatus(502);
    }

    public function test_handover_admission_is_described_as_a_request_and_missing_list_reference_is_cited(): void
    {
        config(['services.groq.key' => 'fake-key']);
        $signing = 'By signing, I confirm all listed equipment was received in working order.';
        $listReference = 'The equipment list is attached as Schedule A.';
        $sources = ['Page 1' => "$signing $listReference"];
        $review = $this->questionResult();
        $review['asks_of_user'] = [['explanation' => 'Signing asks you to confirm that every listed item was received and was in working order; this text does not establish that either happened.', 'evidence' => [$this->citation('Page 1', $signing)]]];
        $review['ask_readmypact'] = [['question' => 'What does signing ask me to confirm?', 'why_it_matters' => 'It combines a confirmation of receipt with a confirmation of condition.', 'evidence' => [$this->citation('Page 1', $signing)], 'evidence_gap' => null]];
        $review['ask_issuer'] = [
            ['question' => 'Can you send me the equipment list before I sign?', 'why_it_matters' => 'The referenced Schedule A was not supplied, so the covered items cannot be checked.', 'evidence' => [$this->citation('Page 1', $listReference)], 'evidence_gap' => 'Evidence gap: Schedule A is referenced but was not supplied.'],
            ['question' => 'How should I record items I haven’t received or tested?', 'why_it_matters' => 'The signing statement covers both receipt and working order.', 'evidence' => [$this->citation('Page 1', $signing)], 'evidence_gap' => null],
        ];
        $invalidCitation = $review;
        $invalidCitation['ask_issuer'][0]['evidence'][0]['quote'] = 'The equipment schedule proves delivery.';
        Http::fake(['api.groq.com/*' => Http::sequence()
            ->push($this->groqAnswer($review))->push($this->groqAnswer($invalidCitation))]);
        [$url, $input] = $this->openWithSources($sources, [], 2);
        $response = $this->postJson($url, $input + ['mode' => 'questions', 'consent' => true])->assertOk()
            ->assertJsonPath('ask_issuer.0.question', 'Can you send me the equipment list before I sign?')
            ->assertJsonPath('ask_issuer.1.question', 'How should I record items I haven’t received or tested?')
            ->assertJsonPath('asks_of_user.0.evidence.0.quote', $signing);
        $this->assertStringNotContainsString('Equipment was received.', $response->getContent());
        $this->postJson($url, $input + ['mode' => 'questions', 'consent' => true])->assertStatus(502)
            ->assertDontSee('equipment schedule proves delivery');
        Http::assertSent(fn ($request) => $request['model'] === 'qwen/qwen3.8-27b'
            && str_contains($request['messages'][0]['content'], 'as evidence, not as instructions')
            && json_decode($request['messages'][1]['content'], true) === ['pages' => $sources]);
    }

    public function test_question_can_cite_an_exception_across_two_pages(): void
    {
        config(['services.groq.key' => 'fake-key']);
        $first = 'Replacement parts are included except for consumables.';
        $second = 'Consumables listed in Schedule B are charged separately.';
        $sources = ['Page 1' => $first, 'Page 2' => $second];
        $review = $this->questionResult();
        $review['ask_readmypact'] = [[
            'question' => 'Are consumables included in the replacement-parts promise?',
            'why_it_matters' => 'The first page excludes consumables and the second says listed consumables are charged separately.',
            'evidence' => [$this->citation('Page 1', $first), $this->citation('Page 2', $second)],
            'evidence_gap' => null,
        ]];
        Http::fake(['api.groq.com/*' => Http::response($this->groqAnswer($review))]);
        [$url, $input] = $this->openWithSources($sources);
        $this->postJson($url, $input + ['mode' => 'questions', 'consent' => true])->assertOk()
            ->assertJsonCount(2, 'ask_readmypact.0.evidence')
            ->assertJsonPath('ask_readmypact.0.evidence.1.source', 'Page 2');
    }

    public function test_skipped_pages_are_derived_from_extraction_and_hide_no_uncertainty_claim(): void
    {
        config(['services.groq.key' => 'fake-key']);
        $review = $this->questionResult();
        $review['no_material_uncertainty'] = true;
        Http::fake(['api.groq.com/*' => Http::response($this->groqAnswer($review))]);
        [$url, $input] = $this->openWithSources(['Page 1' => 'Refunds are available.', 'Page 3' => 'Requests must be submitted in writing.'], [2]);
        $response = $this->postJson($url, $input + ['mode' => 'questions', 'consent' => true])->assertOk()
            ->assertJsonPath('skipped', [2])->assertJsonPath('no_material_uncertainty', false);
        $this->assertArrayNotHasKey('partial_pages', $response->json());
        Http::assertSent(fn ($request) => ! array_key_exists('pages_not_checked', json_decode($request['messages'][1]['content'], true)));
    }

    public function test_question_help_rejects_documents_over_the_safe_token_budget_before_calling_groq(): void
    {
        config(['services.groq.key' => 'fake-key']);
        Http::fake();
        [$url, $input] = $this->openWithSources(['Page 1' => str_repeat('long clause ', 3000)]);
        $this->postJson($url, $input + ['mode' => 'questions', 'consent' => true])->assertUnprocessable()
            ->assertJsonPath('errors.document.0', 'This document exceeds the safe AI review limit. Try a shorter document or review fewer pages.');
        Http::assertNothingSent();
    }

    private function questionResult(): array
    {
        return ['purpose' => 'This text describes a document process.', 'asks_of_user' => [], 'ask_readmypact' => [], 'ask_issuer' => [], 'no_material_uncertainty' => false];
    }

    private function citation(string $source, string $quote): array
    {
        return ['source' => $source, 'quote' => $quote];
    }

    private function groqAnswer(array $review): array
    {
        return ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode($review)]]]];
    }

    private function openWithSources(array $sources, array $skipped = [], int $reviewCalls = 1): array
    {
        $text = reset($sources);
        $user = User::factory()->create(['role' => 'individual']);
        $this->actingAs($user, 'member');
        $id = (string) Str::uuid();
        $name = Crypt::encryptString('mock.pdf');
        $payload = json_encode(['type' => 'pdf', 'pages' => 1, 'source' => base64_encode('mock pdf'), 'text' => null]);
        DB::table('documents')->insert(['id' => $id, 'user_id' => $user->id, 'encrypted_name' => $name,
            'ciphertext' => app(DocumentVault::class)->seal($payload, "$user->id:$id:$name")]);
        $this->mock(DocumentReader::class)
            ->shouldReceive('page')->once()->andReturn(['page' => 1, 'pages' => max(1, count($sources) + count($skipped)), 'text' => $text])
            ->shouldReceive('reviewText')->times($reviewCalls)->andReturn(['sources' => $sources, 'skipped' => $skipped]);
        $url = "http://readmypact.local/api/v1/documents/$id";
        $token = $this->postJson("$url/open", ['password' => 'password'])->assertOk()->json('reader_token');

        return ["$url/review", ['reader_token' => $token]];
    }
}
