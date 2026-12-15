<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\EliminationController;
use App\Http\Controllers\FieldController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MatchController;
use App\Http\Controllers\MatchdayController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\RefereeCardController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\StatisticController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', [NewsController::class, 'home'])->name('home');
Route::get('noticias/{article}', [NewsController::class, 'show'])->whereNumber('article')->name('news.show');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::redirect('/dashboard', '/');

Route::middleware(['auth', 'module.access'])->group(function () {
    Route::delete('administracion/noticias', [NewsController::class, 'destroySelected'])->name('news.destroy-selected');
    Route::resource('administracion/noticias', NewsController::class)
        ->parameters(['noticias' => 'article'])
        ->names('news')
        ->except(['show']);

    Route::post('users/process', [UserController::class, 'process'])->name('users.process');
    Route::delete('users/{user?}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::resource('users', UserController::class)->except(['show', 'destroy']);
    Route::get('access', [AccessController::class, 'index'])->name('access.index');
    Route::put('access/{participantType?}', [AccessController::class, 'update'])->name('access.update');
});

Route::middleware('auth')->group(function () {
    Route::resource('teams', TeamController::class)->except(['show']);
    Route::delete('players/bulk', [PlayerController::class, 'destroySelected'])
        ->name('players.destroy-selected');
    Route::resource('players', PlayerController::class)
        ->except(['show']);

    Route::delete('matches/{game?}', [MatchController::class, 'destroy'])->name('matches.destroy');
    Route::resource('matches', MatchController::class)
        ->parameters(['matches' => 'game'])
        ->except(['show', 'destroy']);

    Route::delete('referee-cards/{refereeCard?}', [RefereeCardController::class, 'destroy'])->name('referee-cards.destroy');
    Route::resource('referee-cards', RefereeCardController::class)
        ->parameters(['referee-cards' => 'refereeCard'])
        ->except(['show', 'destroy']);

    Route::post('/logout', [LoginController::class, 'destroy'])
        ->name('logout');

    // Administración de posiciones de jugadores
    Route::get('positions', [PositionController::class, 'index'])
        ->name('positions.index');

    Route::post('positions', [PositionController::class, 'store'])
        ->name('positions.store');

    Route::put('positions/{id}', [PositionController::class, 'update'])
        ->name('positions.update');

    Route::delete('positions/{id}', [PositionController::class, 'destroy'])
        ->name('positions.destroy');

    Route::delete('fields/destroy', [FieldController::class, 'destroy'])->name('fields.destroy');
    Route::resource('fields', FieldController::class)->except(['show', 'destroy']);

    Route::delete('eliminations/bulk', [EliminationController::class, 'destroy'])
        ->name('eliminations.destroy-selected');
    Route::resource('eliminations', EliminationController::class)->except(['show']);

    Route::delete('matchdays/bulk', [MatchdayController::class, 'destroy'])
        ->name('matchdays.destroy-selected');
    Route::resource('matchdays', MatchdayController::class)->except(['show']);

    Route::get('statistics', [StatisticController::class, 'index'])->name('statistics.index');
    Route::get('statistics/data', [StatisticController::class, 'data'])->name('statistics.data');
});

require __DIR__.'/leagues.php';
require __DIR__.'/roles.php';
require __DIR__.'/tournaments.php';
require __DIR__.'/tournaments_pro.php';

