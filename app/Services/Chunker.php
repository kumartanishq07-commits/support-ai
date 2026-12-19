<?php

namespace App\Services;

/**
 * Splits long text into overlapping pieces so each piece is small enough to embed
 * and specific enough to be a good search hit. Tries to cut at paragraph/sentence ends.
 */
class Chunker
{
    /**
     * @return string[]
     */
    public function split(string $text, ?int $size = null, ?int $overlap = null): array
    {
        $size ??= (int) config('support_ai.chunk_size');
        $overlap ??= (int) config('support_ai.chunk_overlap');

        $text = trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\r\n?/", "\n", $text)));

        if ($text === '') {
            return [];
        }

        if (mb_strlen($text) <= $size) {
            return [$text];
        }

        $chunks = [];
        $length = mb_strlen($text);
        $start = 0;

        while ($start < $length) {
            $end = min($start + $size, $length);

            if ($end < $length) {
                $window = mb_substr($text, $start, $end - $start);
                $cut = $this->lastBreak($window);

                // only accept the break if it is not too early in the window
                if ($cut !== null && $cut > $size * 0.5) {
                    $end = $start + $cut;
                }
            }

            $piece = trim(mb_substr($text, $start, $end - $start));
            if ($piece !== '') {
                $chunks[] = $piece;
            }

            if ($end >= $length) {
                break;
            }

            // step forward, keeping an overlap; always make progress
            $start = max($end - $overlap, $start + 1);
        }

        return $chunks;
    }

    private function lastBreak(string $window): ?int
    {
        foreach (["\n\n", "\n", '. ', '? ', '! '] as $needle) {
            $pos = mb_strrpos($window, $needle);
            if ($pos !== false) {
                return $pos + mb_strlen($needle);
            }
        }

        return null;
    }
}
