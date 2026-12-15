<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentReaderTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://readmypact.local/api/v1/documents';

    private const PASSWORD = '  Current account password  ';

    public function test_documents_include_upload_times_and_are_listed_newest_first(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'individual']), 'member');
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(18, 29, 0));
        $this->postJson(self::URL, ['document' => UploadedFile::fake()->image('first.png')])
            ->assertCreated()->assertJsonPath('created_at', '2026-12-14T18:29:00+00:00');
        $this->travel(2)->minutes();
        $this->postJson(self::URL, ['document' => UploadedFile::fake()->image('second.png')])
            ->assertCreated()->assertJsonPath('created_at', '2026-12-14T18:31:00+00:00');
        $this->getJson(self::URL)->assertOk()
            ->assertJsonPath('documents.0.name', 'second.png')
            ->assertJsonPath('documents.0.created_at', '2026-12-14T18:31:00+00:00')
            ->assertJsonPath('documents.1.created_at', '2026-12-14T18:29:00+00:00');
    }

    public function test_upload_requires_no_password_and_open_uses_current_account_password(): void
    {
        $owner = User::factory()->create(['role' => 'corporate']);
        $this->actingAs($owner, 'member');
        $id = $this->postJson(self::URL, ['document' => UploadedFile::fake()->image('private.png')])->assertCreated()->json('id');
        $this->postJson(self::URL."/$id/open", ['password' => 'password'])->assertOk();
        $owner->password = self::PASSWORD;
        $owner->save();
        $this->postJson(self::URL."/$id/open", ['password' => 'password'])->assertUnprocessable();
        $this->postJson(self::URL."/$id/open", ['password' => self::PASSWORD])->assertOk();
    }

    public function test_old_file_password_is_needed_only_once_when_different_from_account_password(): void
    {
        $owner = User::factory()->create(['role' => 'individual']);
        $this->actingAs($owner, 'member');
        $id = (string) Str::uuid();
        $filename = Crypt::encryptString('old.docx');
        $salt = random_bytes(16);
        $nonce = random_bytes(24);
        $key = sodium_crypto_pwhash(32, '  old secret  ', $salt, 3, 64 * 1024 * 1024, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
        $payload = json_encode(['pages' => 1, 'text' => 'private terms']);
        $encrypted = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($payload, "$owner->id:$id:$filename", $nonce, $key);
        $v1 = 'v1.'.base64_encode($salt.$nonce.$encrypted);
        DB::table('documents')->insert(['id' => $id, 'user_id' => $owner->id, 'encrypted_name' => $filename, 'ciphertext' => $v1]);
        $url = self::URL."/$id/open";
        $this->postJson($url, ['password' => '  old secret  '])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson($url, ['password' => 'password'])->assertUnprocessable()->assertJsonValidationErrors('legacy_password');
        $this->assertDatabaseHas('documents', ['id' => $id, 'ciphertext' => $v1]);
        $this->postJson($url, ['password' => 'password', 'legacy_password' => '  old secret  '])->assertOk()->assertJsonPath('text', 'private terms');
        $this->assertStringStartsWith('v2.', DB::table('documents')->where('id', $id)->value('ciphertext'));
        $this->postJson($url, ['password' => 'password'])->assertOk();
    }

    public function test_google_member_must_verify_the_same_account_before_reading(): void
    {
        $owner = User::factory()->create(['role' => 'corporate', 'google_id' => 'google-sub', 'email' => 'member@example.com']);
        $this->actingAs($owner, 'member');
        $id = $this->postJson(self::URL, ['document' => UploadedFile::fake()->image('private.png')])->assertCreated()->json('id');
        $url = self::URL."/$id/open";
        $this->postJson($url, ['password' => 'password'])->assertUnprocessable();
        config(['services.google' => ['client_id' => 'client', 'client_secret' => 'secret', 'redirect' => 'http://localhost/callback']]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            'openidconnect.googleapis.com/*' => Http::sequence()
                ->push(['sub' => 'another', 'email' => $owner->email, 'email_verified' => true])
                ->push(['sub' => 'google-sub', 'email' => $owner->email, 'email_verified' => true]),
        ]);
        $google = config('services.frontend').'/api/v1/auth/google';
        foreach (['verification=failed', 'open='.$id] as $redirect) {
            $this->get($google.'?document='.$id)->assertRedirect();
            $state = session('google_state');
            $this->get($google.'/callback?state='.$state.'&code=x')->assertRedirect(config('services.frontend').'/upload?'.$redirect);
            if ($redirect === 'verification=failed') {
                $this->postJson($url)->assertUnprocessable();
            }
        }
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertUnprocessable();
    }

    public function test_password_attempts_are_rate_limited_per_account(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'corporate', 'password' => self::PASSWORD]), 'member');
        $id = $this->postJson(self::URL, [
            'document' => UploadedFile::fake()->image('private.png'),
        ])->assertCreated()->json('id');
        $url = self::URL."/$id/open";
        $this->postJson($url.'?password=example')->assertBadRequest();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($url, ['password' => 'incorrect'])->assertUnprocessable();
        }
        $this->postJson($url, ['password' => self::PASSWORD])->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->postJson($url, ['password' => self::PASSWORD])->assertOk();
    }

    public function test_encrypted_upload_only_opens_with_exact_password_and_owner(): void
    {
        $owner = User::factory()->create(['role' => 'individual', 'password' => self::PASSWORD]);
        $this->actingAs($owner, 'member');
        $file = UploadedFile::fake()->image('private.png');
        $input = ['document' => $file];
        $id = $this->postJson(self::URL, $input)->assertCreated()->json('id');
        $row = DB::table('documents')->where('id', $id)->first();
        $this->assertStringNotContainsString('private.png', $row->encrypted_name);
        $this->assertStringNotContainsString(self::PASSWORD, $row->ciphertext);
        $this->assertStringNotContainsString(base64_encode($file->get()), $row->ciphertext);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('documents.0.name', 'private.png')->assertJsonMissingPath('documents.0.ciphertext');
        $url = self::URL."/$id/open";
        $this->postJson($url, ['password' => trim(self::PASSWORD)])->assertUnprocessable();
        $this->postJson($url, ['password' => self::PASSWORD])->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure(['image'])->assertJsonMissingPath('source');
        $this->postJson($url)->assertUnprocessable();
        $this->actingAs(User::factory()->create(['role' => 'corporate']), 'member');
        $this->getJson(self::URL)->assertJsonCount(0, 'documents');
        $this->postJson($url, ['password' => self::PASSWORD])->assertNotFound();
        $this->actingAs($owner, 'member');
        DB::table('documents')->where('id', $id)->update(['ciphertext' => substr($row->ciphertext, 0, -8)]);
        $this->postJson($url, ['password' => self::PASSWORD])->assertUnprocessable();
    }
}
