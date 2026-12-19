<?php

namespace App\Services;

/**
 * Outcome of one RAG attempt. Either the bot answers ($answered = true)
 * or we hand over to a human and $reason says why.
 */
final class AnswerResult
{
    public function __construct(
        public readonly bool $answered,
        public readonly string $text = '',
        public readonly array $sources = [],
        public readonly ?float $confidence = null,
        public readonly int $tokens = 0,
        public readonly ?string $reason = null,   // low_confidence | model_declined | token_limit | ai_error
    ) {}

    public static function answer(string $text, array $sources, float $confidence, int $tokens): self
    {
        return new self(true, $text, $sources, $confidence, $tokens);
    }

    public static function escalate(string $reason, ?float $confidence = null, int $tokens = 0): self
    {
        return new self(false, '', [], $confidence, $tokens, $reason);
    }
}
