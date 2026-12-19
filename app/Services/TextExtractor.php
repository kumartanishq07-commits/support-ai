<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Smalot\PdfParser\Parser;

/**
 * Turns an uploaded file into plain text. Supports .pdf, .txt and .md.
 */
class TextExtractor
{
    public function extract(string $path, ?string $mime = null): string
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            throw new RuntimeException("Uploaded file not found: {$path}");
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension === 'pdf' || $mime === 'application/pdf') {
            $pdf = (new Parser)->parseFile($disk->path($path));

            return trim($pdf->getText());
        }

        if (in_array($extension, ['txt', 'md', 'markdown'], true)) {
            return trim($disk->get($path));
        }

        throw new RuntimeException("Unsupported file type: .{$extension}");
    }
}
