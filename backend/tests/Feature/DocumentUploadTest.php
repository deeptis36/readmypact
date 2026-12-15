<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SubscriptionMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class DocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://readmypact.local/api/v1/documents';

    public function test_only_members_can_upload_on_the_frontend(): void
    {
        $this->postJson(self::URL)->assertUnauthorized();
        $staff = User::factory()->create(['role' => 'admin']);
        $this->actingAs($staff)->postJson(self::URL)->assertUnauthorized();
        $this->actingAs($staff, 'member')->postJson(self::URL)->assertForbidden();
        $this->postJson('http://admin.readmypact.local/api/v1/documents')->assertNotFound();
    }

    public function test_individuals_can_upload_pdf_and_images(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'individual']), 'member');
        $id = $this->upload('contract.PDF', $this->pdf())->assertCreated()->json('id');
        $first = $this->postJson(self::URL."/$id/open", ['password' => 'password'])->assertOk();
        $this->postJson(self::URL."/$id/review", ['reader_token' => $first->json('reader_token'), 'mode' => 'local'])
            ->assertOk()->assertJsonPath('skipped', [2])->assertJsonPath('findings.0.evidence.0.source', 'Page 1')
            ->assertJsonPath('findings.0.evidence.0.quote', 'INR 12000');
        $this->postJson(self::URL."/$id/open", ['reader_token' => $first->json('reader_token'), 'page' => 2])->assertOk()->assertJsonPath('pages', 2)->assertJsonPath('page', 2)->assertJsonStructure(['image'])->assertJsonMissingPath('source');
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            $this->travel(1)->day();
            $this->upload('scan.'.$extension, UploadedFile::fake()->image('test.'.$extension)->get())->assertCreated();
        }
    }

    public function test_images_and_blank_pdfs_cannot_be_sent_for_review(): void
    {
        Http::fake();
        config(['services.groq.key' => 'fake-key']);
        $this->actingAs(User::factory()->create(['role' => 'individual']), 'member');
        foreach (['scan.png' => UploadedFile::fake()->image('scan.png')->get(), 'blank.pdf' => $this->pdf('')] as $name => $bytes) {
            $id = $this->upload($name, $bytes)->assertCreated()->json('id');
            $token = $this->postJson(self::URL."/$id/open", ['password' => 'password'])->assertOk()->json('reader_token');
            $this->postJson(self::URL."/$id/review", ['reader_token' => $token, 'mode' => 'groq', 'consent' => true])
                ->assertUnprocessable()->assertJsonValidationErrors('document');
        }
        Http::assertNothingSent();
    }

    public function test_free_photo_limit_resets_at_midnight_in_india_and_is_per_account(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(18, 29, 59));
        $member = User::factory()->create(['role' => 'corporate']);
        $this->actingAs($member, 'member');
        $this->getJson(self::URL)->assertJsonPath('limits.photosPerDay', 1)->assertJsonPath('limits.pdfMb', 5);
        $this->upload('first.png', UploadedFile::fake()->image('first.png')->get())->assertCreated();
        $image = UploadedFile::fake()->image('second.jpg')->get();
        $this->upload('second.jpg', $image)->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->upload('contract.pdf', $this->pdf())->assertCreated();
        $this->actingAs(User::factory()->create(['role' => 'individual']), 'member');
        $this->upload('another.jpg', $image)->assertCreated();
        $this->travel(1)->second();
        $this->actingAs($member, 'member');
        $this->upload('second.jpg', $image)->assertCreated();
        $this->assertDatabaseCount('documents', 4);
    }

    public function test_only_an_active_image_plan_allows_additional_photos(): void
    {
        $this->seed(SubscriptionMasterSeeder::class);
        $member = User::factory()->create(['role' => 'individual']);
        $this->actingAs($member, 'member');
        $image = UploadedFile::fake()->image('photo.jpg')->get();
        $this->upload('photo.jpg', $image)->assertCreated();
        $plans = DB::table('subscription_master')->where('billing_cycle', 'daily')->pluck('id', 'document_type');
        $subscriptions = DB::table('user_subscriptions');
        $subscriptions->insert(['user_id' => $member->id, 'subscription_master_id' => $plans['pdf'], 'starts_at' => now()->subHour(), 'expires_at' => now()->addHour()]);
        $this->upload('photo.jpg', $image)->assertUnprocessable();
        $subscriptions->update(['subscription_master_id' => $plans['image'], 'starts_at' => now()->addMinute()]);
        $this->upload('photo.jpg', $image)->assertUnprocessable();
        $subscriptions->update(['starts_at' => now()->subMinute()]);
        $this->getJson(self::URL)->assertJsonPath('limits.photosPerDay', null);
        $this->upload('photo.jpg', $image)->assertCreated();
        $subscriptions->update(['cancelled_at' => now()]);
        $this->upload('photo.jpg', $image)->assertUnprocessable();
        $subscriptions->update(['cancelled_at' => null, 'expires_at' => now()]);
        $this->upload('photo.jpg', $image)->assertUnprocessable();
        $this->assertDatabaseCount('documents', 2);
    }

    public function test_pdf_limit_accepts_exactly_five_mb_and_rejects_one_byte_more(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'individual']), 'member');
        $pdf = $this->pdf();
        $pdf = str_replace('startxref', str_repeat(' ', 5 * 1024 * 1024 - strlen($pdf)).'startxref', $pdf);
        $this->upload('full.pdf', $pdf)->assertCreated();
        $this->upload('large.pdf', $pdf.' ')->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->assertDatabaseCount('documents', 1);
    }

    public function test_firms_can_upload_word_but_not_arbitrary_zips_or_macro_documents(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'corporate']), 'member');
        $id = $this->upload('contract.docx', $this->package())->assertCreated()->json('id');
        $this->postJson(self::URL."/$id/open", ['password' => 'password'])->assertOk()->assertJsonPath('text', "Payment & terms\n")->assertJsonMissingPath('source');
        $this->upload('contract.docx', $this->package('xl/workbook.xml'))->assertUnprocessable();
        $this->upload('contract.docx', $this->package(macro: true))->assertUnprocessable();
        $this->upload('contract.zip', $this->package())->assertUnprocessable();
    }

    public function test_mismatched_unsupported_missing_and_large_files_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'corporate']), 'member');
        $this->postJson(self::URL)->assertUnprocessable()->assertJsonValidationErrors('document');
        $png = UploadedFile::fake()->image('test.png')->get();
        foreach (['scan.jpg', 'scan.doc', 'scan.pdf', 'scan.docx', 'scan.png.php', 'scan.svg', 'scan.gif', 'scan.txt', 'scan'] as $name) {
            $this->upload($name, $png)->assertUnprocessable()->assertJsonValidationErrors('document');
        }
        $this->upload('fake.pdf', 'plain text')->assertUnprocessable();
        $this->upload('fake.pdf', "%PDF-1.7\nplain text\n%%EOF")->assertUnprocessable();
        $this->upload('fake.png', substr($png, 0, 8))->assertUnprocessable();
        $this->upload('scan.png', $png.str_repeat('x', 2097152))->assertUnprocessable();
        $this->postJson(self::URL, ['document' => UploadedFile::fake()->image('test.png'), 'other' => UploadedFile::fake()->create('test.txt')])->assertUnprocessable();
    }

    private function upload(string $name, string $contents): TestResponse
    {
        $file = UploadedFile::fake()->createWithContent($name, $contents);
        $upload = new UploadedFile($file->getPathname(), $name, 'application/pdf', null, true);

        return $this->postJson(self::URL, ['document' => $upload]);
    }

    private function pdf(string $text = 'INR 12000'): string
    {
        $pdf = "%PDF-1.4\n";
        $xref = "xref\n0 6\n0000000000 65535 f \n";
        $stream = "BT /F1 10 Tf 10 100 Td ($text) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 120 200] /Resources << /Font << /F1 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> >> >> /Contents 5 0 R >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 120 200] >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
        ];
        foreach ($objects as $i => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($i + 1)." 0 obj\n$object\nendobj\n";
        }

        return $pdf.$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }

    private function package(string $part = 'word/document.xml', bool $macro = false): string
    {
        $temp = tmpfile();
        $path = stream_get_meta_data($temp)['uri'];
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString($part, '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Payment &amp; terms</w:t></w:r></w:p></w:body></w:document>');
        if ($macro) {
            $zip->addFromString('word/vbaProject.bin', 'placeholder');
        }
        $zip->close();

        return file_get_contents($path);
    }
}
