<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\WidgetChatController;
use Illuminate\Support\Facades\Route;

// ---- Company sign-up / login (public) ----
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

// ---- Staff API (token login; tenant is taken from the user) ----
Route::middleware(['auth:sanctum', 'tenant.user'])->group(function () {
    Route::get('me', [AuthController::class, 'me']);

    Route::get('documents', [DocumentController::class, 'index']);
    Route::post('documents', [DocumentController::class, 'store']);
    Route::delete('documents/{id}', [DocumentController::class, 'destroy']);

    Route::get('tickets', [TicketController::class, 'index']);
    Route::get('tickets/{id}', [TicketController::class, 'show']);
    Route::post('tickets/{id}/reply', [TicketController::class, 'reply']);
    Route::patch('tickets/{id}', [TicketController::class, 'update']);
});

// ---- Public widget API (tenant is taken from the widget key) ----
Route::prefix('widget')->middleware(['widget.tenant', 'throttle:widget-chat'])->group(function () {
    Route::post('chat', [WidgetChatController::class, 'store']);
    Route::get('messages', [WidgetChatController::class, 'messages']);
});
