<?php

use Digitalku\Modules\ImportExport\Http\Controllers\TransferController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'import-export::index')->middleware('can:import-export.imports.create')->name('index');
Route::get('import/{importer}', [TransferController::class, 'wizard'])->middleware('can:import-export.imports.create')->name('import');
Route::get('import/{importer}/template', [TransferController::class, 'template'])->middleware('can:import-export.imports.create')->name('template');
Route::get('imports/{import}', [TransferController::class, 'show'])->whereNumber('import')->name('imports.show');
Route::get('imports/{import}/failed', [TransferController::class, 'failed'])->whereNumber('import')->name('imports.failed');
Route::get('exports/{export}/download', [TransferController::class, 'download'])->whereNumber('export')->middleware('signed')->name('exports.download');
