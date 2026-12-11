<?php

use App\Http\Controllers\TournamentProController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/torneos-pro', [TournamentProController::class, 'index'])->name('tournaments-pro.index');
    Route::get('/torneos-pro/crear', [TournamentProController::class, 'create'])->name('tournaments-pro.create');
    Route::get('/torneos-pro/ligas/{leagueId}/equipos', [TournamentProController::class, 'teamsByLeague'])->name('tournaments-pro.league-teams');
    Route::post('/torneos-pro', [TournamentProController::class, 'store'])->name('tournaments-pro.store');
    Route::get('/torneos-pro/{id}/editar', [TournamentProController::class, 'edit'])->name('tournaments-pro.edit');
    Route::put('/torneos-pro/{id}', [TournamentProController::class, 'update'])->name('tournaments-pro.update');
    Route::delete('/torneos-pro/{id?}', [TournamentProController::class, 'destroy'])->name('tournaments-pro.destroy');
});