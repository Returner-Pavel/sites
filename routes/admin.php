<?php

use Illuminate\Support\Facades\Route;
use Sites\Http\Controllers\Admin\SiteController;
use Sites\Http\Controllers\Admin\LocalLimitController;
use Sites\Models\Site;

// Итоговые URL: /api/admin/extensions/sites/... (только root-админы)
Route::bind('site', fn (string $uuid) => Site::query()->where('uuid', $uuid)->firstOrFail());

Route::get('/users', [SiteController::class, 'users'])->name('users');
Route::get('/sites', [SiteController::class, 'index'])->name('index');
Route::post('/sites', [SiteController::class, 'store'])->name('store');
Route::patch('/sites/{site}', [SiteController::class, 'update'])->name('update');
Route::post('/sites/{site}/provision', [SiteController::class, 'provision'])->name('provision');
Route::post('/sites/{site}/ssl', [SiteController::class, 'ssl'])->name('ssl');
Route::post('/sites/{site}/suspend', [SiteController::class, 'suspend'])->name('suspend');
Route::delete('/sites/{site}', [SiteController::class, 'destroy'])->name('destroy');

Route::get('/servers/{serverId}/local', [LocalLimitController::class, 'show'])->whereNumber('serverId')->name('local.show');
Route::put('/servers/{serverId}/local', [LocalLimitController::class, 'update'])->whereNumber('serverId')->name('local.update');
