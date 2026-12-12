<?php

use App\Http\Controllers\Admin\InspectorController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\OAuthController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\RegulationController;
use App\Http\Controllers\ReviewController;
use App\Http\Middleware\PreventBackHistory;
use App\Models\Application;
use Illuminate\Support\Facades\Route;

Route::middleware(['guest', 'throttle:20,1'])->group(function () {
    Route::get('auth/{provider}/redirect', [OAuthController::class, 'redirect'])
        ->name('oauth.redirect')
        ->whereIn('provider', ['google', 'github']);
    Route::get('auth/{provider}/callback', [OAuthController::class, 'callback'])
        ->name('oauth.callback')
        ->whereIn('provider', ['google', 'github']);
});

/*
| Every route below needs a signed-in user ("auth" middleware). Each controller
| action then asks ApplicationPolicy whether this user may do this thing.
*/
Route::middleware(['auth', 'verified', PreventBackHistory::class])->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::get('dashboard', HomeController::class)->name('dashboard');

    // Applicant side
    Route::get('applications', [ApplicationController::class, 'index'])->name('applications.index');
    Route::get('applications/create', [ApplicationController::class, 'create'])->name('applications.create');
    Route::post('applications', [ApplicationController::class, 'store'])->middleware('throttle:10,1')->name('applications.store');
    Route::get('applications/{application}', [ApplicationController::class, 'show'])->name('applications.show');
    Route::post('applications/{application}/resubmit', [ApplicationController::class, 'resubmit'])->middleware('throttle:10,1')->name('applications.resubmit');
    Route::post('applications/{application}/withdraw', [ApplicationController::class, 'withdraw'])->middleware('throttle:10,1')->name('applications.withdraw');

    // Inspector side
    Route::get('queue', [QueueController::class, 'index'])->name('queue.index');
    Route::post('queue/claim-next', [QueueController::class, 'claimNext'])->middleware('throttle:30,1')->name('queue.claim-next');
    Route::get('review/{application}', [ReviewController::class, 'show'])->name('review.show');
    Route::post('review/{application}/claim', [ReviewController::class, 'claim'])->middleware('throttle:30,1')->name('review.claim');
    Route::post('review/{application}/decision', [ReviewController::class, 'decide'])->middleware('throttle:30,1')->name('review.decide');
    Route::post('review/{application}/check', [ReviewController::class, 'check'])->middleware('throttle:10,1')->name('review.check');

    Route::get('documents/{document}/{filename?}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('regulations', [RegulationController::class, 'index'])->name('regulations.index');

    // Audit trail
    Route::get('audit', [AuditController::class, 'index'])
        ->middleware('can:viewAudit')
        ->name('audit.index');

    // Evaluation
    Route::get('evaluation', [EvaluationController::class, 'index'])
        ->middleware('can:viewAny,'.Application::class)
        ->name('evaluation.index');
    Route::post('evaluation/runs', [EvaluationController::class, 'store'])
        ->middleware(['can:viewAny,'.Application::class, 'throttle:3,1'])
        ->name('evaluation.store');

    // Admin: inspector accounts (inspectors cannot self-register)
    Route::get('admin/inspectors', [InspectorController::class, 'index'])
        ->middleware('can:manageInspectors')
        ->name('admin.inspectors.index');
    Route::post('admin/inspectors', [InspectorController::class, 'store'])
        ->middleware(['can:manageInspectors', 'throttle:10,1'])
        ->name('admin.inspectors.store');
});

require __DIR__.'/settings.php';
