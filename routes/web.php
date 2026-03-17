<?php

use App\Http\Controllers\StoreAuditController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StoreAuditController::class, 'index'])->name('audit.index');
Route::post('/audit', [StoreAuditController::class, 'run'])->name('audit.run');
