<?php

namespace Tests\Support;

use App\Contracts\AiClient;

/**
 * Deterministic stand-in for Gemini: no network, no cost, same result every run.
 *
 * "Embeddings" are keyword detectors: one dimension per topic word, plus a tiny constant
 * bias dimension so a vector is never all zeros. Text about refunds therefore has a cosine
 * similarity of ~1 with a question about refunds and ~0 with a question about gift cards.
 */
class FakeAiClient implements AiClient
{
    public const TOPICS = ['refund', 'shipping', 'password', 'hours'];

    public static string $answer = 'You can return items within 30 days.';

    public static int $tokens = 25;

    public static bool $throw = false;

    public static int $generateCalls = 0;

    public static function reset(): void
    {
        self::$answer = 'You can return items within 30 days.';
        self::$tokens = 25;
        self::$throw = false;
        self::$generateCalls = 0;
    }

    public function embedQuery(string $text): array
    {
        return $this->vector($text);
    }

    public function embedDocuments(array $texts): array
    {
        return array_map(fn (string $text) => $this->vector($text), $texts);
    }

    public function generate(string $system, string $prompt): array
    {
        self::$generateCalls++;

        if (self::$throw) {
            throw new \RuntimeException('simulated provider outage');
        }

        return ['text' => self::$answer, 'tokens' => self::$tokens];
    }

    /** @return float[] */
    private function vector(string $text): array
    {
        $text = strtolower($text);
        $vector = [];

        foreach (self::TOPICS as $topic) {
            $vector[] = str_contains($text, $topic) ? 1.0 : 0.0;
        }

        $vector[] = 0.05;                                   // bias: never a zero vector

        // pad to the real column size so the same tests also pass on PostgreSQL + pgvector
        $size = (int) config('support_ai.gemini.embed_dimensions', 768);

        return array_pad($vector, $size, 0.0);
    }
}
