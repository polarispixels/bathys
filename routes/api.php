<?php

use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DepthLevelController;
use Illuminate\Support\Facades\Route;

/*
 * The JSON:API endpoints (contracts/openapi.yaml). bootstrap/app.php loads this
 * file inside the `web` middleware group with the `api` prefix and `api.` name
 * prefix, because the API signs in with the session cookie. Every route needs
 * `auth` and the `api` rate limit (AppServiceProvider), and `whereUuid` answers a malformed id with 404 before a controller runs.
 */
Route::middleware(['auth', 'throttle:api'])->group(function () {
    Route::get('books', [BookController::class, 'index'])->name('books.index');
    Route::post('books', [BookController::class, 'store'])->name('books.store');
    Route::get('books/{id}', [BookController::class, 'show'])->whereUuid('id')->name('books.show');
    Route::patch('books/{id}', [BookController::class, 'update'])->whereUuid('id')->name('books.update');
    Route::delete('books/{id}', [BookController::class, 'destroy'])->whereUuid('id')->name('books.destroy');

    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::patch('categories/{id}', [CategoryController::class, 'update'])->whereUuid('id')->name('categories.update');
    Route::delete('categories/{id}', [CategoryController::class, 'destroy'])->whereUuid('id')->name('categories.destroy');

    Route::get('depth-levels', DepthLevelController::class)->name('depth-levels.index');
});
