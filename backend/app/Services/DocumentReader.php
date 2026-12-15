<?php

namespace App\Services;

use App\Constants\DocumentLimits;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;
use XMLReader;
use ZipArchive;

class DocumentReader
{
    public function prepare(UploadedFile $file): string
    {
        $type = strtolower($file->getClientOriginalExtension());
        $bytes = $file->get();
        $pages = 1;
        $text = null;
        if ($type === 'pdf') {
            $info = $this->convert('pdfinfo', [], $bytes);
            if (! preg_match('/^Pages:\s+(\d+)\s*$/m', $info, $match) || (int) $match[1] < 1) {
                $this->unreadable();
            }
            $pages = (int) $match[1];
            $this->pdfPage($bytes, 1);
        } elseif ($type === 'docx') {
            $text = $this->wordText($file->getPathname());
        } elseif ($type === 'doc') {
            $text = $this->convert('antiword', ['-m', 'UTF-8.txt', '-w', '0'], $bytes);
        } else {
            $this->imagePreview($bytes);
        }
        if ($text !== null && (trim($text) === '' || ! mb_check_encoding($text, 'UTF-8'))) {
            $this->unreadable();
        }

        // Keep the verified source and any extracted Word text inside the same authenticated envelope.
        return json_encode(['type' => $type, 'pages' => $pages, 'text' => $text, 'source' => base64_encode($bytes)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{page:int,pages:int,text?:string,image?:string} */
    public function page(#[SensitiveParameter] string $payload, int $page): array
    {
        $document = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        abort_if($page > $document['pages'], 404);
        $result = ['page' => $page, 'pages' => $document['pages']];
        if ($document['text'] !== null) {
            return $result + ['text' => $document['text']];
        }
        $bytes = base64_decode($document['source'], true);
        $jpeg = $document['type'] === 'pdf' ? $this->pdfPage($bytes, $page) : $this->imagePreview($bytes);

        return $result + ['image' => 'data:image/jpeg;base64,'.base64_encode($jpeg)];
    }

    /** @return array{sources: array<string,string>, skipped: list<int>} */
    public function reviewText(#[SensitiveParameter] string $payload): array
    {
        $document = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        $pdf = $document['type'] === 'pdf';
        if ($pdf) {
            $text = $this->convert('pdftotext', ['-enc', 'UTF-8', '-layout', '-eol', 'unix', '-'], base64_decode($document['source'], true));
            $parts = explode("\f", $text);
        } else {
            $parts = preg_split('/\R/u', $document['text'] ?? '');
        }
        $sources = [];
        $skipped = [];
        foreach ($parts as $index => $part) {
            $part = trim(preg_replace('/\s+/u', ' ', $part));
            if ($part === '') {
                if ($pdf && $index < $document['pages']) {
                    $skipped[] = $index + 1;
                }

                continue;
            }
            $label = ($pdf ? 'Page ' : 'Text line ').($index + 1);
            $sources[$label] = $part;
        }
        if (! $sources) {
            throw ValidationException::withMessages(['document' => 'No readable text found. Use a text-based PDF or Word file. Scans and photos are not reviewed.']);
        }

        return ['sources' => $sources, 'skipped' => $skipped];
    }

    private function pdfPage(#[SensitiveParameter] string $bytes, int $page): string
    {
        $jpeg = $this->convert('pdftoppm', ['-f', (string) $page, '-l', (string) $page, '-singlefile', '-scale-to', '1800', '-jpeg', '-jpegopt', 'quality=90'], $bytes);
        if (! str_starts_with($jpeg, "\xff\xd8")) {
            $this->unreadable();
        }

        return $jpeg;
    }

    private function imagePreview(#[SensitiveParameter] string $bytes): string
    {
        $dimensions = @getimagesizefromstring($bytes);
        if (! $dimensions || DocumentLimits::IMAGE_MEGAPIXELS * 1_000_000 < $dimensions[0] * $dimensions[1]) {
            throw ValidationException::withMessages(['document' => 'Choose an image up to '.DocumentLimits::IMAGE_MEGAPIXELS.' megapixels.']);
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            $this->unreadable();
        }
        $scale = min(1, 2400 / max($dimensions[0], $dimensions[1]));
        $width = max(1, (int) round($dimensions[0] * $scale));
        $height = max(1, (int) round($dimensions[1] * $scale));
        $preview = imagecreatetruecolor($width, $height);
        imagefill($preview, 0, 0, 0xFFFFFF);
        imagecopyresampled($preview, $image, 0, 0, 0, 0, $width, $height, $dimensions[0], $dimensions[1]);
        ob_start();
        imagejpeg($preview, null, 92);

        return ob_get_clean();
    }

    private function wordText(string $path): string
    {
        $archive = new ZipArchive;
        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            $this->unreadable();
        }
        try {
            $xml = $archive->getFromName('word/document.xml', 8388609);
        } finally {
            $archive->close();
        }
        if (! $xml || strlen($xml) > 8388608 || stripos($xml, '<!DOCTYPE') !== false) {
            $this->unreadable();
        }

        $reader = new XMLReader;
        $reader->XML($xml, null, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $text = '';
        $complete = false;
        while ($reader->read()) {
            if (! in_array($reader->namespaceURI, ['http://schemas.openxmlformats.org/wordprocessingml/2006/main', 'http://purl.oclc.org/ooxml/wordprocessingml/main'], true)) {
                continue;
            }
            if ($reader->nodeType === XMLReader::ELEMENT) {
                $text .= match ($reader->localName) {
                    't' => $reader->readString(),
                    'tab' => "\t",
                    'br','cr' => "\n",
                    default => '',
                };
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                if ($reader->localName === 'p') {
                    $text .= "\n";
                }
                if ($reader->localName === 'document' && $reader->depth === 0) {
                    $complete = true;
                }
            }
        }
        $reader->close();
        if (! $complete) {
            $this->unreadable();
        }

        return $text;
    }

    /** @param list<string> $arguments */
    private function convert(string $tool, array $arguments, #[SensitiveParameter] string $bytes): string
    {
        $root = base_path('vendor/readers/usr');
        $command = ['/usr/bin/prlimit', '--cpu=8', '--as=536870912', '--core=0', '--',
            '/usr/bin/env', '-i', 'LANG=C.UTF-8', "LD_LIBRARY_PATH=$root/lib/x86_64-linux-gnu",
            "ANTIWORDHOME=$root/share/antiword", "$root/bin/$tool", ...$arguments, '-'];
        try {
            $result = Process::timeout(12)->input($bytes)->run($command);
        } catch (ProcessTimedOutException) {
            $this->unreadable();
        }
        if (! $result->successful()) {
            $this->unreadable();
        }

        return $result->output();
    }

    private function unreadable(): never
    {
        throw ValidationException::withMessages(['document' => 'This document could not be displayed. Try a readable, unprotected file or export it as a PDF.']);
    }
}
