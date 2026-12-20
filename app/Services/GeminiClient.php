<?php

namespace App\Services;

use App\Contracts\AiClient;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * AiClient implementation for Google Gemini (REST API, no SDK needed).
 * Docs: https://ai.google.dev/api
 */
class GeminiClient implements AiClient
{
    public function embedQuery(string $text): array
    {
        return $this->embedDocuments([$text], 'RETRIEVAL_QUERY')[0];
    }

    public function embedDocuments(array $texts, string $taskType = 'RETRIEVAL_DOCUMENT'): array
    {
        if ($texts === []) {
            return [];
        }

        $model = config('support_ai.gemini.embed_model');
        $dimensions = config('support_ai.gemini.embed_dimensions');

        $embeddings = [];

        // the batch endpoint accepts up to 100 items per call
        foreach (array_chunk($texts, 50) as $batch) {
            $response = $this->http()->post("models/{$model}:batchEmbedContents", [
                'requests' => array_map(fn (string $text) => [
                    'model' => "models/{$model}",
                    'content' => ['parts' => [['text' => $text]]],
                    'taskType' => $taskType,
                    'outputDimensionality' => $dimensions,
                ], $batch),
            ])->throw();

            foreach ($response->json('embeddings', []) as $item) {
                $embeddings[] = $this->normalize($item['values']);
            }
        }

        if (count($embeddings) !== count($texts)) {
            throw new RuntimeException('Embedding API returned an unexpected number of vectors.');
        }

        return $embeddings;
    }

    public function generate(string $system, string $prompt): array
    {
        $model = config('support_ai.gemini.chat_model');

        $response = $this->http()->post("models/{$model}:generateContent", [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            // Newer Gemini models spend part of this budget on hidden "thinking" tokens before they write
            // the answer, so a small limit cuts replies off mid-sentence. Keep it generous.
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 2048],
        ])->throw();

        // A reply can be split into several parts, and "thought" parts are not meant for the customer.
        $text = collect($response->json('candidates.0.content.parts', []))
            ->reject(fn ($part) => ! empty($part['thought']))
            ->pluck('text')
            ->implode('');

        return [
            'text' => trim($text),
            'tokens' => (int) $response->json('usageMetadata.totalTokenCount', 0),
        ];
    }

    private function http(): PendingRequest
    {
        $key = config('support_ai.gemini.api_key');

        if (! $key) {
            throw new RuntimeException('GEMINI_API_KEY is not set.');
        }

        return Http::baseUrl(config('support_ai.gemini.base_url').'/')
            ->withHeaders(['x-goog-api-key' => $key])
            ->timeout(30)
            ->retry(2, 500, throw: false);
    }

    /**
     * Reduced-dimension Gemini embeddings are not unit length; normalise so cosine
     * similarity behaves consistently.
     *
     * @param  float[]  $vector
     * @return float[]
     */
    private function normalize(array $vector): array
    {
        $norm = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vector)));

        return $norm > 0 ? array_map(fn ($v) => $v / $norm, $vector) : $vector;
    }
}
