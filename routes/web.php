<?php

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\PublicSurveyController;
use App\Http\Controllers\SurveyController;
use App\Http\Controllers\SurveyParticipantController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::prefix('s')->name('surveys.public.')->group(function () {
    Route::get('{survey}', [PublicSurveyController::class, 'show'])->name('show');
    Route::post('{survey}/access', [PublicSurveyController::class, 'verifyAccess'])
        ->middleware('throttle:10,1')
        ->name('access');
    Route::post('{survey}/submit', [PublicSurveyController::class, 'submit'])
        ->name('submit');
    Route::get('{survey}/complete', [PublicSurveyController::class, 'complete'])
        ->name('complete');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::post('surveys/ai', [SurveyController::class, 'ai'])->name('surveys.ai');
    Route::get('surveys/{survey}/ai/messages', [SurveyController::class, 'aiMessages'])->name('surveys.ai.messages');
    Route::post('surveys/{survey}/ai/versions/{version}/restore', [SurveyController::class, 'restoreAiVersion'])->name('surveys.ai.versions.restore');
    Route::post('surveys/{survey}/publish', [SurveyController::class, 'publish'])
        ->name('surveys.publish');
    Route::post('surveys/{survey}/participants', [SurveyParticipantController::class, 'store'])
        ->name('surveys.participants.store');
    Route::match(['put', 'patch'], 'surveys/{survey}/participants/{participant}', [SurveyParticipantController::class, 'update'])
        ->name('surveys.participants.update');
    Route::delete('surveys/{survey}/participants/{participant}', [SurveyParticipantController::class, 'destroy'])
        ->name('surveys.participants.destroy');
    Route::post('surveys/{survey}/participants/{participant}/regenerate-code', [SurveyParticipantController::class, 'regenerateCode'])
        ->name('surveys.participants.regenerate-code');
    Route::resource('surveys', SurveyController::class);

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('admin')
        ->group(function () {
            Route::patch('users/{user}/status', [UserController::class, 'updateStatus'])
                ->name('users.status');
            Route::resource('users', UserController::class);
        });
});

require __DIR__.'/settings.php';
