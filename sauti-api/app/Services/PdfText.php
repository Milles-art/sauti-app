<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;

/**
 * Text from a PDF. pdftotext handles digital PDFs; when it yields almost
 * nothing (a scan), OCR is attempted as a fallback. Without an OCR binary the
 * item still saves — it simply has no searchable text, which is honest.
 */
class PdfText
{
    /** Below this, a "text" PDF is really a scan. */
    private const MIN_CHARS = 200;

    public const MAX_CHARS = 200_000;

    public function extract(string $path): ?string
    {
        $result = Process::timeout(60)->run([
            config('services.pdf.binary', 'pdftotext'),
            '-enc', 'UTF-8',
            '-q',
            $path,
            '-',
        ]);

        $text = $result->successful() ? $this->clean($result->output()) : '';
        if (mb_strlen($text) >= self::MIN_CHARS) {
            return $text;
        }

        $ocrBinary = config('services.ocr.binary');
        if (is_string($ocrBinary) && $ocrBinary !== '') {
            $ocr = Process::timeout(600)->run([
                $ocrBinary,
                '--sidecar', '-',
                '--output-type', 'none',
                '--force-ocr',
                $path,
                '-',
            ]);
            $fromImage = $ocr->successful() ? $this->clean($ocr->output()) : '';
            if (mb_strlen($fromImage) > mb_strlen($text)) {
                return $fromImage;
            }
        }

        return $text === '' ? null : $text;
    }

    private function clean(string $text): string
    {
        $cleaned = trim(preg_replace("/[ \t]+/", ' ', $text) ?? '');

        return $cleaned === '' ? '' : mb_substr($cleaned, 0, self::MAX_CHARS);
    }
}
