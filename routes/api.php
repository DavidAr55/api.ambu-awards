<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\CategorySongController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VoteController;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->middleware('throttle:30,1');

Route::get('board', [BoardController::class, 'board']);
Route::get('results', [BoardController::class, 'results']);
Route::get('categories/{category}/song', [CategorySongController::class, 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);

    Route::get('votes/mine', [VoteController::class, 'mine']);
    Route::post('votes', [VoteController::class, 'store']);

    // Organizers (the admin role) manage the ballot; every signed-in user can vote.
    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::get('users', [UserController::class, 'index']);
        Route::get('voters', [Admin\VoterController::class, 'index']);
        Route::put('ceremony', [Admin\CeremonyController::class, 'update']);
        Route::apiResource('categories', Admin\CategoryController::class)->only(['store', 'update', 'destroy']);
        Route::put('categories/{category}/surprise-winner', [Admin\CategoryController::class, 'setSurpriseWinner']);
        Route::delete('categories/{category}/surprise-winner', [Admin\CategoryController::class, 'clearSurpriseWinner']);
        Route::put('categories/{category}/song', [CategorySongController::class, 'update']);
        Route::patch('categories/{category}/song', [CategorySongController::class, 'rename']);
        Route::delete('categories/{category}/song', [CategorySongController::class, 'destroy']);
        Route::apiResource('nominees', Admin\NomineeController::class)->only(['store', 'update', 'destroy']);
        Route::delete('votes', [VoteController::class, 'reset']);
    });
});
