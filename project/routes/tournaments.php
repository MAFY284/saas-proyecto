<?php

use App\Http\Controllers\TournamentController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // 1. Ruta para eliminar varios torneos seleccionados (bulk)
    Route::delete('tournaments/bulk', [TournamentController::class, 'destroy'])
        ->name('tournaments.destroy-selected');

    // 2. Rutas del módulo Torneo Relámpago y exportación PDF
    Route::get('tournaments/{tournament}/pdf', [TournamentController::class, 'downloadPdf'])
        ->name('tournaments.pdf');
    Route::post('tournaments/{tournament}/activate', [TournamentController::class, 'activate'])
        ->name('tournaments.activate');
    Route::post('tournaments/{tournament}/games/{game}/score', [TournamentController::class, 'updateMatchScore'])
        ->name('tournaments.games.score');
    Route::post('tournaments/{tournament}/advance-round', [TournamentController::class, 'advanceRound'])
        ->name('tournaments.advance');

    // 3. Resource completo (incluye index, create, store, show, edit, update, destroy)
    Route::resource('tournaments', TournamentController::class);
});