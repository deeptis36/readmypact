<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class DocumentVault
{
    // Version 1 fixes Argon2id at three passes and 64 MiB. Each file gets an independent salt.
    private function key(#[SensitiveParameter] string $password, string $salt): string
    {
        return sodium_crypto_pwhash(
            SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, $password,
            $salt, 3, 64 * 1024 * 1024, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13
        );
    }

    public function seal(#[SensitiveParameter] string $plaintext, string $context): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $key = hash_hkdf('sha256', Crypt::getKey(), 32, 'readmypact/documents/v2/'.$context);
        try {
            return 'v2.'.base64_encode($nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $context, $nonce, $key));
        } finally {
            sodium_memzero($key);
        }
    }

    public function unlock(string $sealed, string $context): string
    {
        $bytes = base64_decode(substr($sealed, 3), true);
        $size = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if (str_starts_with($sealed, 'v2.') && $bytes !== false && strlen($bytes) > $size) {
            foreach (Crypt::getAllKeys() as $master) {
                $key = hash_hkdf('sha256', $master, 32, 'readmypact/documents/v2/'.$context);
                try {
                    $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                        substr($bytes, $size), $context, substr($bytes, 0, $size), $key
                    );
                    if ($plaintext !== false) {
                        return $plaintext;
                    }
                } finally {
                    sodium_memzero($key);
                }
            }
        }
        throw ValidationException::withMessages(['document' => 'The encrypted document could not be read.']);
    }

    public function unlockLegacy(string $sealed, #[SensitiveParameter] string $password, string $context): string
    {
        $bytes = base64_decode(substr($sealed, 3), true);
        $saltSize = SODIUM_CRYPTO_PWHASH_SALTBYTES;
        $nonceSize = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if (str_starts_with($sealed, 'v1.') && $bytes !== false && strlen($bytes) > $saltSize + $nonceSize) {
            $key = $this->key($password, substr($bytes, 0, $saltSize));
            try {
                $plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                    substr($bytes, $saltSize + $nonceSize), $context, substr($bytes, $saltSize, $nonceSize), $key
                );
                if ($plaintext !== false) {
                    return $plaintext;
                }
            } finally {
                sodium_memzero($key);
            }
        }

        throw ValidationException::withMessages(['legacy_password' => 'Enter the original file password once to switch this older document to account access.']);
    }
}
