<?php

use App\Http\Controllers\Auth\SignInLinkController;
use App\Http\Controllers\DocsController;
use App\Http\Controllers\Web\BookPageController;
use App\Http\Controllers\Web\SetBookDepthController;
use App\Http\Controllers\Web\ShelfController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', ShelfController::class)->middleware('throttle:60,1')->name('home');
Route::get('books/{id}', BookPageController::class)->whereUuid('id')->middleware('throttle:60,1')->name('books.show');
Route::put('books/{id}/depth', SetBookDepthController::class)->whereUuid('id')->middleware(['auth', 'throttle:60,1'])->name('books.depth.update');

// One-time sign-in link. Reachable by a guest and by a signed-in user (a stale
// session is a normal reason to ask for one), so no `guest` middleware.
Route::middleware('throttle:sign-in-link')
    ->where(['token' => '[A-Za-z0-9]{64}'])
    ->group(function () {
        Route::get('sign-in-link/{token}', [SignInLinkController::class, 'show'])->name('sign-in-link.show');
        Route::post('sign-in-link/{token}', [SignInLinkController::class, 'store'])->name('sign-in-link.store');
    });

// Public documentation site. Stateless (no session, CSRF, or cookies), so the
// responses are cacheable and a crawler cannot create session rows.
// The .md routes come first so they win over docs.show.
Route::withoutMiddleware([
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    ValidateCsrfToken::class,
    AddQueuedCookiesToResponse::class,
])->middleware('throttle:60,1')->group(function () {
    Route::get('docs', [DocsController::class, 'index'])->name('docs.index');
    Route::get('docs/index.md', [DocsController::class, 'rawIndex'])->name('docs.raw.index');
    Route::get('docs/{slug}.md', [DocsController::class, 'raw'])->where('slug', '[A-Za-z0-9][A-Za-z0-9\-/]*')->name('docs.raw');
    Route::get('docs/{slug}', [DocsController::class, 'show'])->where('slug', '[A-Za-z0-9][A-Za-z0-9\-/]*')->name('docs.show');
    Route::get('llms.txt', [DocsController::class, 'llms'])->name('docs.llms');
});

require __DIR__.'/settings.php';
