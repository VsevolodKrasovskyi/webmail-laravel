<?php

use App\Http\Controllers\Api\DomainController;
use App\Http\Controllers\Api\MailboxController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// REST API for other applications: `Authorization: Bearer <token>`. Every zone needs a token that has it.
// Tokens are made on the server: php artisan api-token create "Name" --scope=domains
// Route names start with api.v1. so they do not clash with the panel's own domains.*, mailboxes.* and users.*.
Route::prefix('v1')->name('api.v1.')->middleware('throttle:120,1')->group(function () {
    Route::middleware('api.token:domains')->group(function () {
        Route::apiResource('domains', DomainController::class);
    });

    Route::middleware('api.token:mailboxes')->group(function () {
        Route::apiResource('mailboxes', MailboxController::class);
    });

    Route::middleware('api.token:users')->group(function () {
        Route::apiResource('users', UserController::class);
        Route::post('users/{user}/mailboxes', [UserController::class, 'attachMailbox']);
        Route::delete('users/{user}/mailboxes/{mailbox}', [UserController::class, 'detachMailbox']);
    });
});
