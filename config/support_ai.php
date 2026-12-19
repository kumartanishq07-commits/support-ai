<?php

return [
    // --- AI provider (Gemini has a free tier) ---
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        // Model names change often. Google's docs (ai.google.dev/gemini-api/docs/deprecations) recommend
        // flash-lite / flash models for new projects. If you ever get a 404, set GEMINI_CHAT_MODEL in .env.
        'chat_model' => env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite'),
        'embed_model' => env('GEMINI_EMBED_MODEL', 'gemini-embedding-001'),
        // must match the vector(N) column in the chunks migration
        'embed_dimensions' => 768,
        'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
    ],

    // --- Ingestion ---
    'chunk_size' => 900,      // characters per chunk
    'chunk_overlap' => 150,   // characters shared between neighbouring chunks
    'max_upload_kb' => 5120,

    // --- Retrieval / the "should the bot answer?" rule ---
    'top_k' => 4,
    // cosine similarity of the BEST chunk must reach this, otherwise we escalate.
    // Tune this against your own documents (0.55 - 0.75 is a normal range).
    'min_similarity' => 0.60,

    // --- Cost control ---
    'default_monthly_token_limit' => 200000,
    'chat_rate_limit_per_minute' => 20,

    'fallback_message' => "I couldn't find a reliable answer in our documentation, so I've passed this "
        .'to a human agent. They will reply here shortly.',
];
