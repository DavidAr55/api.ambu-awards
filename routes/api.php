<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\NomineeController;
use App\Http\Controllers\VoteController;
use Illuminate\Support\Facades\Route;

Route::post('register', [AuthController::class, 'register']);
Route::post('login', [AuthController::class, 'login']);

Route::get('board', [BoardController::class, 'board']);
Route::get('results', [BoardController::class, 'results']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);

    Route::get('votes/mine', [VoteController::class, 'mine']);
    Route::post('votes', [VoteController::class, 'store']);
    Route::post('nominees', [NomineeController::class, 'nominate']);

    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::put('ceremony', [Admin\CeremonyController::class, 'update']);
        Route::apiResource('categories', Admin\CategoryController::class)->only(['store', 'update', 'destroy']);
        Route::apiResource('nominees', Admin\NomineeController::class)->only(['store', 'update', 'destroy']);
        Route::delete('votes', [VoteController::class, 'reset']);
    });
});
