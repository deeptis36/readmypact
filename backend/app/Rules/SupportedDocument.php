<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use ZipArchive;

class SupportedDocument implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $this->matchesFormat($value)) {
            $fail('Choose a PDF, Word (.doc or .docx), JPEG, PNG or WebP file with a matching extension.');
        }
    }

    private function matchesFormat(UploadedFile $file): bool
    {
        $mime = $file->getMimeType();
        $path = $file->getPathname();

        return match (strtolower($file->getClientOriginalExtension())) {
            'jpg', 'jpeg' => $mime === 'image/jpeg' && (@getimagesize($path)[2] ?? null) === IMAGETYPE_JPEG,
            'png' => $mime === 'image/png' && (@getimagesize($path)[2] ?? null) === IMAGETYPE_PNG,
            'webp' => $mime === 'image/webp' && (@getimagesize($path)[2] ?? null) === IMAGETYPE_WEBP,
            'pdf' => $mime === 'application/pdf' && $this->isPdf($file->get()),
            'doc' => in_array($mime, ['application/msword', 'application/x-ole-storage', 'application/CDFV2'], true)
                && $this->isWordBinary($file->get()),
            'docx' => in_array($mime, ['application/zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'], true)
                && $this->isWordPackage($path),
            default => false,
        };
    }

    private function isPdf(string $bytes): bool
    {
        return preg_match('/^%PDF-[12]\.\d/', $bytes) === 1
            && preg_match('/startxref\s+\d+\s+%%EOF\s*$/', substr($bytes, -1024)) === 1;
    }

    private function isWordBinary(string $bytes): bool
    {
        return str_starts_with($bytes, hex2bin('d0cf11e0a1b11ae1'))
            && str_contains($bytes, mb_convert_encoding("WordDocument\0", 'UTF-16LE', 'UTF-8'));
    }

    private function isWordPackage(string $path): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            $types = $zip->getFromName('[Content_Types].xml', 262144);
            $document = $zip->getFromName('word/document.xml', 8192);
            if (! $types || ! $document || $zip->locateName('word/vbaProject.bin', ZipArchive::FL_NOCASE) !== false) {
                return false;
            }

            $manifest = @simplexml_load_string($types, options: LIBXML_NONET);

            return $manifest !== false && $manifest->xpath('//*[local-name()="Override" and @PartName="/word/document.xml" and @ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"]')
                && preg_match('/<(?:[\w.-]+:)?document[\s>]/', $document) === 1;
        } finally {
            $zip->close();
        }
    }
}
