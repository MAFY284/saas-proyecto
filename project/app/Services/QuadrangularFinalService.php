<?php

namespace App\Services;

use App\Models\Game;
use Illuminate\Support\Facades\DB;

class QuadrangularFinalService
{
    public function createQuadrangularFinal(
        \App\Models\Tournament $tournament,
        int $semifinalMatchdayId
    ): void {
        $semifinals = $tournament->games()
            ->where('matchday_id', $semifinalMatchdayId)
            ->orderBy('id')
            ->get();

        if ($semifinals->count() !== 2) {
            return;
        }

        $schedule = $tournament->quadrangularSchedule()->firstOrFail();
        $date = $tournament->start_date->format('Y-m-d');
        $timestamp = now();

        $finalElimination = DB::table('eliminations')
            ->where('tournament_id', $tournament->id)
            ->where('name', 'Final');

        $eliminationId = $finalElimination->value('id');

        if ($eliminationId === null) {
            $eliminationId = DB::table('eliminations')->insertGetId([
                'tournament_id' => $tournament->id,
                'name' => 'Final',
                'start_date' => $date,
                'end_date' => $date,
                'order' => 2,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        $matchdayId = DB::table('matchdays')
            ->where('elimination_id', $eliminationId)
            ->where('name', 'Jornada de la final')
            ->value('id');

        if ($matchdayId === null) {
            $matchdayId = DB::table('matchdays')->insertGetId([
                'elimination_id' => $eliminationId,
                'name' => 'Jornada de la final',
                'date' => $date,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        $winners = $semifinals->map(function (Game $game) {
            if ($game->status !== 'finished'
                || $game->local_team_id === null
                || $game->visitor_team_id === null
                || $game->local_goals === $game->visitor_goals) {
                return null;
            }

            return $game->local_goals > $game->visitor_goals
                ? $game->local_team_id
                : $game->visitor_team_id;
        });

        $final = $tournament->games()->firstOrCreate(
            ['matchday_id' => $matchdayId],
            [
                'local_team_id' => $winners[0],
                'visitor_team_id' => $winners[1],
                'field_id' => $semifinals[0]->field_id,
                'date_time' => $date . ' ' . substr((string) $schedule->final_time, 0, 5) . ':00',
                'status' => 'scheduled',
            ]
        );

        if ($final->status === 'scheduled') {
            $final->update([
                'local_team_id' => $winners[0],
                'visitor_team_id' => $winners[1],
            ]);
        }
    }
}
