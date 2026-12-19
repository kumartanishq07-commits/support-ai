<?php

/*
 | Minimal broadcasting config so the app works before Reverb is installed.
 | "log" writes broadcast events to storage/logs/laravel.log; "null" discards them (used in tests).
 | In Phase 5b you will run `php artisan install:broadcasting` (it will offer to replace this file)
 | and switch BROADCAST_CONNECTION to "reverb".
 */
return [
    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [
        'log' => ['driver' => 'log'],
        'null' => ['driver' => 'null'],
    ],
];
