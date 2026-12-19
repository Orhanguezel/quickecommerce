<?php

use App\Http\Controllers\Api\AssistantMcp\ConnectionsController;
use App\Http\Controllers\Api\AssistantMcp\McpController;
use App\Http\Controllers\Api\AssistantMcp\OAuthController;
use App\Http\Middleware\AssistantMcpEnabled;
use Illuminate\Support\Facades\Route;

Route::middleware(['api', AssistantMcpEnabled::class])->group(function () {
    foreach (['', '/api/mcp'] as $suffix) {
        Route::get('/.well-known/oauth-protected-resource'.$suffix, [OAuthController::class, 'resource']);
        Route::get('/.well-known/oauth-authorization-server'.$suffix, [OAuthController::class, 'server']);
    }

    Route::match(['GET', 'POST', 'DELETE'], '/api/mcp', McpController::class)->middleware('throttle:120,1');

    Route::prefix('api/mcp/oauth')->group(function () {
        Route::get('authorize', [OAuthController::class, 'authorize'])->middleware('throttle:30,1');
        Route::post('register', [OAuthController::class, 'register'])->middleware('throttle:20,60');
        Route::post('token', [OAuthController::class, 'token'])->middleware('throttle:60,1');
    });

    Route::prefix('api/v1/admin/assistant-mcp')->middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
        Route::get('requests/{flow}', [OAuthController::class, 'pending'])->where('flow', '[A-Za-z0-9_-]{43}');
        Route::post('requests/{flow}', [OAuthController::class, 'decision'])->where('flow', '[A-Za-z0-9_-]{43}');
        Route::get('guide', [ConnectionsController::class, 'guide']);
        Route::get('connections', [ConnectionsController::class, 'index']);
        Route::get('connections/{connection}/test', [ConnectionsController::class, 'test'])->whereUuid('connection');
        Route::get('connections/{connection}/scopes', [ConnectionsController::class, 'scopes'])->whereUuid('connection');
        Route::patch('connections/{connection}/scopes', [ConnectionsController::class, 'updateScopes'])->whereUuid('connection');
        Route::delete('connections/{connection}', [ConnectionsController::class, 'revoke'])->whereUuid('connection');
    });

    foreach (['/dokumantasyon/chatgpt-mcp-baglantisi', '/tr/dokumantasyon/chatgpt-mcp-baglantisi'] as $legacyGuide) {
        Route::get($legacyGuide, fn () => redirect()->away(
            config('assistant_mcp.panel').'/tr/admin/system-management/asistan/dokumantasyon',
            302, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'],
        ));
    }
});
