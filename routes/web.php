<?php

use App\Http\Controllers\Api\StatusReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('app');
})->name('home');

Route::prefix('api')->group(function (): void {
    Route::get('/health/supabase', [StatusReportController::class, 'healthSupabase'])
        ->middleware('throttle:10,1')
        ->name('api.health.supabase');
    Route::get('/report-data', [StatusReportController::class, 'index'])->name('api.report-data');
    Route::get('/schools', [StatusReportController::class, 'schools'])->name('api.schools.index');
    Route::post('/schools', [StatusReportController::class, 'storeSchool'])->name('api.schools.store');
    Route::put('/schools/{school}/stages/{stageKey}', [StatusReportController::class, 'updateStage'])->name('api.schools.stages.update');
});
