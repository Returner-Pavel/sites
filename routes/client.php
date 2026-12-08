<?php

use Illuminate\Support\Facades\Route;
use Sites\Http\Controllers\Client\FileController;
use Sites\Http\Controllers\Client\SiteController;
use Sites\Models\Site;

// Итоговые URL: /api/client/extensions/sites/...
Route::bind('site', fn (string $uuid) => Site::query()->where('uuid', $uuid)->firstOrFail());

Route::get('/sites', [SiteController::class, 'index'])->name('index');
Route::get('/sites/{site}', [SiteController::class, 'show'])->name('show');
Route::post('/sites/{site}/sftp-password', [SiteController::class, 'sftpPassword'])->name('sftp-password');
Route::post('/sites/{site}/ssl', [SiteController::class, 'ssl'])->name('ssl');

Route::get('/sites/{site}/files', [FileController::class, 'index'])->name('files.index');
Route::get('/sites/{site}/files/contents', [FileController::class, 'contents'])->name('files.contents');
Route::get('/sites/{site}/files/download', [FileController::class, 'download'])->name('files.download');
Route::post('/sites/{site}/files/write', [FileController::class, 'write'])->name('files.write');
Route::post('/sites/{site}/files/upload', [FileController::class, 'upload'])->name('files.upload');
Route::post('/sites/{site}/files/folder', [FileController::class, 'folder'])->name('files.folder');
Route::post('/sites/{site}/files/rename', [FileController::class, 'rename'])->name('files.rename');
Route::post('/sites/{site}/files/delete', [FileController::class, 'delete'])->name('files.delete');
