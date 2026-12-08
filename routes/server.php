<?php

use Illuminate\Support\Facades\Route;
use Sites\Http\Controllers\Server\AliasController;
use Sites\Http\Controllers\Server\DomainController;

// Итоговые URL: /api/client/servers/{server}/extensions/sites/...
Route::get('/domain', [DomainController::class, 'show'])->name('domain.show');
Route::post('/domain', [DomainController::class, 'store'])->name('domain.store');
Route::post('/domain/verify', [DomainController::class, 'verify'])->name('domain.verify');
Route::post('/domain/certificate', [DomainController::class, 'certificate'])->name('domain.certificate');
Route::post('/domain/letsencrypt', [DomainController::class, 'letsencrypt'])->name('domain.letsencrypt');
Route::post('/domain/allocation', [DomainController::class, 'allocation'])->name('domain.allocation');
Route::post('/domain/local-port', [DomainController::class, 'localPort'])->name('domain.local-port');
Route::post('/domain/mode', [DomainController::class, 'mode'])->name('domain.mode');
Route::delete('/domain', [DomainController::class, 'destroy'])->name('domain.destroy');

Route::get('/aliases', [AliasController::class, 'index'])->name('aliases.index');
Route::post('/aliases/{allocation}', [AliasController::class, 'update'])->whereNumber('allocation')->name('aliases.update');
Route::post('/aliases/{allocation}/verify', [AliasController::class, 'verify'])->whereNumber('allocation')->name('aliases.verify');
Route::get('/gate', [AliasController::class, 'gate'])->name('gate');
