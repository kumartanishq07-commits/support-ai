<?php

namespace App\Contracts;

/**
 * The ONLY thing the rest of the app knows about an AI provider.
 *
 * Why an interface? 1) you can swap Gemini for OpenAI/Claude by writing one class,
 * 2) tests bind a fake so they are fast, free and deterministic.
 */
interface AiClient
{
    /**
     * Embed a customer question (used for similarity search).
     *
     * @return float[]
     */
    public function embedQuery(string $text): array;

    /**
     * Embed many document chunks at once.
     *
     * @param  string[]  $texts
     * @return array<int, float[]>  same order as $texts
     */
    public function embedDocuments(array $texts): array;

    /**
     * Generate a text answer.
     *
     * @return array{text: string, tokens: int}
     */
    public function generate(string $system, string $prompt): array;
}
