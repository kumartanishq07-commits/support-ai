<?php

use Illuminate\Support\Facades\Route;

// Static pages live in /public. `php artisan serve` sends "/" to Laravel, so serve the landing page from here.
Route::get('/', fn () => response()->file(public_path('index.html')));
Route::get('/app', fn () => response()->file(public_path('app.html')));
