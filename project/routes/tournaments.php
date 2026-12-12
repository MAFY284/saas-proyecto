<?php

use App\Http\Controllers\GroupKnockoutTournamentController;
use App\Http\Controllers\TournamentController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // 1. Ruta para eliminar varios torneos seleccionados (bulk)
    Route::delete('tournaments/bulk', [TournamentController::class, 'destroy'])
        ->name('tournaments.destroy-selected');

    // 2. Fase de grupos y eliminatorias (antes de Route::resource('tournaments') para no colisionar con tournaments/{tournament})
    Route::get('tournaments/groups-knockout', [GroupKnockoutTournamentController::class, 'index'])
        ->name('tournaments.groups-knockout');

    Route::prefix('tournaments/groups-knockout')->name('tournaments.groups-knockout.')->group(function () {
        Route::post('/teams', [GroupKnockoutTournamentController::class, 'saveTeams'])->name('teams');
        Route::post('/draw-groups', [GroupKnockoutTournamentController::class, 'drawGroups'])->name('draw-groups');
        Route::post('/generate-group-matches', [GroupKnockoutTournamentController::class, 'generateGroupMatches'])->name('generate-group-matches');
        Route::post('/matches/{game}/result', [GroupKnockoutTournamentController::class, 'saveMatchResult'])->name('matches.result');
        Route::post('/generate-knockout', [GroupKnockoutTournamentController::class, 'generateKnockout'])->name('generate-knockout');
        Route::post('/advance-round', [GroupKnockoutTournamentController::class, 'advanceRound'])->name('advance-round');
    });

    // 3. Rutas del módulo Torneo Relámpago y exportación PDF
    Route::get('tournaments/{tournament}/pdf', [TournamentController::class, 'downloadPdf'])
        ->name('tournaments.pdf');
    Route::post('tournaments/{tournament}/activate', [TournamentController::class, 'activate'])
        ->name('tournaments.activate');
    Route::post('tournaments/{tournament}/games/{game}/score', [TournamentController::class, 'updateMatchScore'])
        ->name('tournaments.games.score');
    Route::post('tournaments/{tournament}/advance-round', [TournamentController::class, 'advanceRound'])
        ->name('tournaments.advance');

    // 4. Resource completo (incluye index, create, store, show, edit, update, destroy)
    Route::resource('tournaments', TournamentController::class);
});