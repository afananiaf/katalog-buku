<?php

use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\SyncController;
use Illuminate\Support\Facades\Route;

// Endpoint sinkronisasi dengan rate limiter lokal
Route::post('/books/sync', [SyncController::class, 'trigger'])
    ->middleware('throttle:10,1')
    ->name('books.sync');

Route::get('/sync-logs', [SyncController::class, 'index'])->name('sync-logs.index');
Route::get('/sync-logs/{syncLog}', [SyncController::class, 'show'])->name('sync-logs.show');

// RESTful CRUD lokal untuk tabel books (Katalog Buku)
Route::apiResource('books', BookController::class);
