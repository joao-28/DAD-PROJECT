<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BoardThemeController;
use App\Http\Controllers\BugReportController;
use App\Http\Controllers\CardFaceController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\InternalGameController;
use App\Http\Controllers\LadderController;
use App\Http\Controllers\PlatformSettingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RatingHistoryController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\TournamentController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::get('metadata', fn () => [
    'name' => 'DAD Checkers API',
    'version' => '0.1.0',
]);

Route::post('register', [AuthController::class, 'register'])->middleware('throttle:login');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::get('settings', [PlatformSettingController::class, 'show']);
Route::get('ladder', [LadderController::class, 'index']);
Route::get('rating-history', [RatingHistoryController::class, 'index']);
Route::get('tournaments', [TournamentController::class, 'index']);
Route::get('tournaments/{tournament}', [TournamentController::class, 'show']);
Route::get('games/{game}', [GameController::class, 'show']);
Route::get('shop', [ShopController::class, 'index']);
Route::post('bug-reports', [BugReportController::class, 'store'])->middleware('throttle:10,1');

Route::middleware(['auth:sanctum', 'not.banned'])->group(function () {
    Route::get('users/me', [ProfileController::class, 'show']);
    Route::patch('users/me', [ProfileController::class, 'update']);
    Route::post('logout', [AuthController::class, 'logout']);

    Route::get('games/{game}/history', [GameController::class, 'show']);
    Route::prefix('files')->group(function () {
        Route::post('userphoto', [FileController::class, 'uploadUserPhoto']);
        Route::post('cardfaces', [FileController::class, 'uploadCardFaces']);
        Route::delete('file', [FileController::class, 'destroy']);
    });

    Route::apiResource('board-themes', BoardThemeController::class);
    Route::apiResource('card-faces', CardFaceController::class);

    Route::get('games', [GameController::class, 'index']);
    Route::get('stats', [GameController::class, 'stats']);
    Route::get('ladder/me', [LadderController::class, 'me']);
    Route::post('games', [GameController::class, 'store']);
    Route::get('games/{game}/moves', [GameController::class, 'moves']);
    Route::post('games/{game}/moves', [GameController::class, 'storeMove']);
    Route::post('games/{game}/actions', [GameController::class, 'action']);

    Route::get('wallet', [WalletController::class, 'show']);
    Route::get('wallet/transactions', [WalletController::class, 'transactions']);
    Route::post('wallet/deposit', [WalletController::class, 'deposit']);
    Route::post('wallet/withdraw', [WalletController::class, 'withdraw']);

    Route::post('shop/{shopItem}/purchase', [ShopController::class, 'purchase']);

    Route::get('admin/statistics', [AdminController::class, 'statistics']);
    Route::get('admin/transactions', [AdminController::class, 'transactions']);

    Route::get('admin/bug-reports', [BugReportController::class, 'index']);
    Route::patch('admin/bug-reports/{bugReport}', [BugReportController::class, 'update']);

    Route::get('admin/withdrawals', [WalletController::class, 'pendingWithdrawals']);
    Route::post('admin/withdrawals/{transaction}/approve', [WalletController::class, 'approveWithdrawal']);
    Route::post('admin/withdrawals/{transaction}/reject', [WalletController::class, 'rejectWithdrawal']);

    Route::match(['put', 'patch'], 'settings', [PlatformSettingController::class, 'update']);

    Route::post('tournaments', [TournamentController::class, 'store']);
    Route::match(['put', 'patch'], 'tournaments/{tournament}', [TournamentController::class, 'update']);
    Route::delete('tournaments/{tournament}', [TournamentController::class, 'destroy']);
    Route::post('tournaments/{tournament}/register', [TournamentController::class, 'register']);
    Route::delete('tournaments/{tournament}/register', [TournamentController::class, 'unregister']);
    Route::post('tournaments/{tournament}/start', [TournamentController::class, 'start']);
    Route::post('tournaments/{tournament}/cancel', [TournamentController::class, 'cancel']);
    Route::post('tournaments/{tournament}/pair', [TournamentController::class, 'pair']);

    Route::apiResource('users', UserController::class);
    Route::patch('users/{user}/photo-url', [UserController::class, 'patchPhotoURL']);
    Route::post('users/{user}/ban', [UserController::class, 'ban']);
    Route::post('users/{user}/unban', [UserController::class, 'unban']);
});

Route::middleware('internal')->group(function () {
    Route::post('internal/games', [InternalGameController::class, 'store']);
    Route::post('internal/games/{game}/moves', [InternalGameController::class, 'storeMove']);
    Route::post('internal/games/{game}/finish', [InternalGameController::class, 'finish']);
    Route::post('internal/games/{game}/abort', [InternalGameController::class, 'abort']);
    Route::get('internal/games/{game}', [InternalGameController::class, 'show']);
});
