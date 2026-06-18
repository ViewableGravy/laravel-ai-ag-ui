<?php

use App\Http\Controllers\AgUiChatController;
use Illuminate\Support\Facades\Route;

// AG-UI chat endpoint — handles TanStack AI RunAgentInput
Route::post('/ag-ui/chat', AgUiChatController::class);

// CORS preflight
Route::options('/ag-ui/chat', function () {
    return response()->noContent(200, [
        'Access-Control-Allow-Origin' => '*',
        'Access-Control-Allow-Methods' => 'POST, OPTIONS',
        'Access-Control-Allow-Headers' => 'Content-Type, Authorization',
    ]);
});
