<?php

namespace App\Services;

use App\Models\Field;
use App\Models\Game;
use App\Models\Team;
use App\Models\Tournament;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class TorneoRelampagoService
{
    public function generarPrimeraRonda(
        Tournament $tournament,
        array $teamIds,
        array $fieldIds,
        string $startTime = '09:00',
        int $matchDurationMinutes = 40
    ): void {
        $teamIds = array_values(array_unique(array_map('intval', $teamIds)));
        $fieldIds = array_values(array_unique(array_map('intval', $fieldIds)));

        if (count($teamIds) < 2) {
            throw ValidationException::withMessages([
                'team_ids' => 'Debes seleccionar al menos 2 equipos para generar un Torneo Relámpago.',
            ]);
        }

        $activeTeamsCount = Team::whereIn('id', $teamIds)->where('is_active', true)->count();
        if ($activeTeamsCount !== count($teamIds)) {
            throw ValidationException::withMessages([
                'team_ids' => 'Uno o más equipos seleccionados no existen o se encuentran inactivos.',
            ]);
        }

        if (empty($fieldIds)) {
            throw ValidationException::withMessages([
                'field_ids' => 'Debes seleccionar al menos 1 cancha para asignar los partidos automáticamente.',
            ]);
        }

        $existingFieldsCount = Field::whereIn('id', $fieldIds)->count();
        if ($existingFieldsCount !== count($fieldIds)) {
            throw ValidationException::withMessages([
                'field_ids' => 'Una o más canchas seleccionadas no son válidas.',
            ]);
        }

        if ($matchDurationMinutes < 10 or $matchDurationMinutes > 180) {
            throw ValidationException::withMessages([
                'match_duration' => 'La duración de cada partido debe estar entre 10 y 180 minutos.',
            ]);
        }

        DB::transaction(function () use ($tournament, $teamIds, $fieldIds, $startTime, $matchDurationMinutes) {
            $now = now();

            DB::table('tournament_teams')->where('tournament_id', $tournament->id)->delete();
            DB::table('tournament_teams')->insert(
                array_map(fn ($id) => [
                    'tournament_id' => $tournament->id,
                    'team_id'       => $id,
                    'points'        => 0,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ], $teamIds)
            );

            DB::table('tournament_fields')->where('tournament_id', $tournament->id)->delete();
            DB::table('tournament_fields')->insert(
                array_map(fn ($id) => [
                    'tournament_id' => $tournament->id,
                    'field_id'      => $id,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ], $fieldIds)
            );

            shuffle($teamIds);
            $totalTeams = count($teamIds);

            $lowerPowerOfTwo = (int) pow(2, floor(log($totalTeams, 2)));
            $matchesToPlay = ($totalTeams === $lowerPowerOfTwo)
                ? intdiv($totalTeams, 2)
                : ($totalTeams - $lowerPowerOfTwo);

            $teamsPlayingCount = $matchesToPlay * 2;
            $playingTeams = array_slice($teamIds, 0, $teamsPlayingCount);
            $byeTeams = array_slice($teamIds, $teamsPlayingCount);

            $baseDate = $tournament->start_date ? $tournament->start_date->format('Y-m-d') : now()->format('Y-m-d');
            $baseDateTime = Carbon::parse("{$baseDate} {$startTime}");

            $rondaNombre = $this->nombreRonda(1);
            $jornadaNombre = $this->nombreJornada(1);
            $matchdayId = $this->resolveMatchdayId($tournament, 1, $rondaNombre, $jornadaNombre, $baseDateTime);

            for ($i = 0; $i < $matchesToPlay; $i++) {
                $localId = $playingTeams[$i * 2];
                $visitorId = $playingTeams[$i * 2 + 1];
                $fieldId = $fieldIds[$i % count($fieldIds)];
                $matchDateTime = $baseDateTime->copy()->addMinutes($i * $matchDurationMinutes);

                if ($tournament->status === 'active') {
                    $conflict = Game::where('field_id', $fieldId)
                        ->where('tournament_id', '!=', $tournament->id)
                        ->whereNotIn('status', ['cancelled', 'postponed'])
                        ->whereHas('tournament', fn ($q) => $q->where('status', 'active'))
                        ->whereBetween('date_time', [
                            $matchDateTime->copy()->subMinutes($matchDurationMinutes - 1),
                            $matchDateTime->copy()->addMinutes($matchDurationMinutes - 1),
                        ])
                        ->exists();

                    if ($conflict) {
                        throw ValidationException::withMessages([
                            'start_time' => "La cancha seleccionada ya tiene un partido programado en un torneo activo cerca de las {$matchDateTime->format('H:i')} hrs del {$matchDateTime->format('d/m/Y')}. Elige otro horario o cancha.",
                        ]);
                    }
                }

                $note = "{$rondaNombre} - Llave " . ($i + 1);
                if ($i === 0 and !empty($byeTeams)) {
                    $note .= ' | BYE_IDS:' . implode(',', $byeTeams);
                }

                $game = new Game([
                    'tournament_id'   => $tournament->id,
                    'local_team_id'   => $localId,
                    'visitor_team_id' => $visitorId,
                    'field_id'        => $fieldId,
                    'date_time'       => $matchDateTime,
                    'local_goals'     => 0,
                    'visitor_goals'   => 0,
                    'matchday'        => 1,
                    'status'          => 'scheduled',
                    'notes'           => $note,
                ]);
                $game->matchday_id = $matchdayId;
                $game->save();
            }
        });
    }

    public function avanzarSiguienteRonda(Tournament $tournament, int $matchDurationMinutes = 40): string
    {
        if ($tournament->status === 'finished') {
            throw ValidationException::withMessages([
                'ronda' => 'Este torneo ya ha finalizado.',
            ]);
        }

        if ($tournament->status === 'cancelled') {
            throw ValidationException::withMessages([
                'ronda' => 'No puedes avanzar eliminatorias de un torneo cancelado.',
            ]);
        }

        $currentMatchday = (int) $tournament->games()->max('matchday');

        if ($currentMatchday === 0) {
            throw ValidationException::withMessages([
                'ronda' => 'Este torneo aún no tiene partidos generados.',
            ]);
        }

        $currentGames = $tournament->games()
            ->with('refereeCard')
            ->where('matchday', $currentMatchday)
            ->orderBy('id')
            ->get();

        $scoresByGameId = [];

        foreach ($currentGames as $game) {
            $card = $game->refereeCard;
            $localGoals = $card?->local_score ?? $game->local_goals;
            $visitorGoals = $card?->visitor_score ?? $game->visitor_goals;
            $isFinished = $game->status === 'finished' || ($card !== null && $localGoals !== null && $visitorGoals !== null);

            if (! $isFinished) {
                throw ValidationException::withMessages([
                    'ronda' => 'Debes capturar y guardar los goles de todos los partidos de la eliminatoria actual antes de avanzar.',
                ]);
            }

            if ($localGoals === null || $visitorGoals === null || (int) $localGoals === (int) $visitorGoals) {
                throw ValidationException::withMessages([
                    'ronda' => 'No puede haber empates en un Torneo Relámpago. Define el ganador en el marcador antes de avanzar.',
                ]);
            }

            $scoresByGameId[$game->id] = [
                'local'   => (int) $localGoals,
                'visitor' => (int) $visitorGoals,
            ];
        }

        $winners = [];
        $byeTeamIds = [];

        foreach ($currentGames as $game) {
            $goals = $scoresByGameId[$game->id];
            $winners[] = $goals['local'] > $goals['visitor']
                ? $game->local_team_id
                : $game->visitor_team_id;

            if ($currentMatchday === 1 and $game->notes and str_contains($game->notes, 'BYE_IDS:')) {
                $parts = explode('BYE_IDS:', $game->notes);
                $byeTeamIds = array_filter(array_map('intval', explode(',', trim($parts[1]))));
            }
        }

        $nextRoundTeams = array_values(array_merge($winners, $byeTeamIds));

        if (count($nextRoundTeams) === 1) {
            DB::transaction(function () use ($tournament, $currentMatchday) {
                $this->marcarEliminatoriaFinalizada($tournament, $currentMatchday);
                $tournament->update(['status' => 'finished']);
            });

            return '¡Torneo Relámpago finalizado! Se ha coronado al campeón.';
        }

        $fieldIds = DB::table('tournament_fields')
            ->where('tournament_id', $tournament->id)
            ->pluck('field_id')
            ->toArray();

        if (empty($fieldIds)) {
            $fieldIds = [$currentGames->first()->field_id];
        }

        $lastDateTime = $currentGames->max('date_time');
        $baseDateTime = Carbon::parse($lastDateTime)->addMinutes($matchDurationMinutes);

        $nextMatchday = $currentMatchday + 1;
        $rondaNombre = $this->nombreRonda($nextMatchday);
        $jornadaNombre = $this->nombreJornada($nextMatchday);
        $matchesCount = intdiv(count($nextRoundTeams), 2);

        DB::transaction(function () use ($tournament, $nextRoundTeams, $fieldIds, $baseDateTime, $matchDurationMinutes, $currentMatchday, $nextMatchday, $rondaNombre, $jornadaNombre, $matchesCount) {
            $this->marcarEliminatoriaFinalizada($tournament, $currentMatchday);
            $matchdayId = $this->resolveMatchdayId($tournament, $nextMatchday, $rondaNombre, $jornadaNombre, $baseDateTime);

            for ($i = 0; $i < $matchesCount; $i++) {
                $localId = $nextRoundTeams[$i * 2];
                $visitorId = $nextRoundTeams[$i * 2 + 1];
                $fieldId = $fieldIds[$i % count($fieldIds)];
                $matchDateTime = $baseDateTime->copy()->addMinutes($i * $matchDurationMinutes);

                $game = new Game([
                    'tournament_id'   => $tournament->id,
                    'local_team_id'   => $localId,
                    'visitor_team_id' => $visitorId,
                    'field_id'        => $fieldId,
                    'date_time'       => $matchDateTime,
                    'local_goals'     => 0,
                    'visitor_goals'   => 0,
                    'matchday'        => $nextMatchday,
                    'status'          => 'scheduled',
                    'notes'           => "{$rondaNombre} - Llave " . ($i + 1),
                ]);
                $game->matchday_id = $matchdayId;
                $game->save();
            }
        });

        return "Se generó automáticamente la siguiente fase ({$rondaNombre}).";
    }

    public function sincronizarEstadoJornadaRelampago(Game $game): void
    {
        $game->loadMissing(['tournament', 'refereeCard']);
        $tournament = $game->tournament;

        if (! $tournament || $tournament->format !== 'relampago') {
            return;
        }

        $roundNumber = (int) ($game->matchday ?? 1);

        $roundGames = $tournament->games()
            ->with('refereeCard')
            ->where('matchday', $roundNumber)
            ->get();

        if ($roundGames->isEmpty()) {
            return;
        }

        $allFinished = $roundGames->every(function (Game $item) {
            $card = $item->refereeCard;
            $local = $card?->local_score ?? $item->local_goals;
            $visitor = $card?->visitor_score ?? $item->visitor_goals;

            return $item->status === 'finished'
                || ($card !== null && $local !== null && $visitor !== null);
        });

        if ($allFinished) {
            $this->marcarEliminatoriaFinalizada($tournament, $roundNumber);
        }
    }

    private function resolveMatchdayId(
        Tournament $tournament,
        int $roundNumber,
        string $roundName,
        string $matchdayName,
        Carbon $matchDateTime
    ): int {
        $now = now();
        $hasEliminationsTable = Schema::hasTable('eliminations');
        $hasEliminationStatus = $hasEliminationsTable && Schema::hasColumn('eliminations', 'status');
        $hasMatchdaysTable = Schema::hasTable('matchdays');
        $hasMatchdayStatus = $hasMatchdaysTable && Schema::hasColumn('matchdays', 'status');

        $elimination = DB::table('eliminations')
            ->where('tournament_id', $tournament->id)
            ->where('order', $roundNumber)
            ->first();

        if (! $elimination && $roundNumber === 1) {
            $elimination = DB::table('eliminations')
                ->where('tournament_id', $tournament->id)
                ->where('name', 'Fase Eliminatoria')
                ->orderBy('id')
                ->first();
        }

        if ($elimination) {
            $updateData = [
                'name'       => $roundName,
                'start_date' => $matchDateTime->toDateString(),
                'end_date'   => $matchDateTime->toDateString(),
                'order'      => $roundNumber,
                'updated_at' => $now,
            ];
            if ($hasEliminationStatus) {
                $updateData['status'] = 'scheduled';
            }

            DB::table('eliminations')
                ->where('id', $elimination->id)
                ->update($updateData);

            $eliminationId = (int) $elimination->id;
        } else {
            $insertData = [
                'tournament_id' => $tournament->id,
                'name'          => $roundName,
                'start_date'    => $matchDateTime->toDateString(),
                'end_date'      => $matchDateTime->toDateString(),
                'order'         => $roundNumber,
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
            if ($hasEliminationStatus) {
                $insertData['status'] = 'scheduled';
            }

            $eliminationId = (int) DB::table('eliminations')->insertGetId($insertData);
        }

        // Mantener exactamente una jornada por eliminatoria
        $existingMatchdays = DB::table('matchdays')
            ->where('elimination_id', $eliminationId)
            ->orderBy('id')
            ->get();

        $matchdayUpdate = [
            'name'       => $matchdayName,
            'date'       => $matchDateTime->toDateString(),
            'order'      => $roundNumber,
            'updated_at' => $now,
        ];
        if ($hasMatchdayStatus) {
            $matchdayUpdate['status'] = 'scheduled';
        }

        if ($existingMatchdays->isNotEmpty()) {
            $primaryMatchday = $existingMatchdays->first();
            $matchdayId = (int) $primaryMatchday->id;

            DB::table('matchdays')
                ->where('id', $matchdayId)
                ->update($matchdayUpdate);

            $extraIds = $existingMatchdays->slice(1)->pluck('id')->all();
            if (! empty($extraIds)) {
                Game::whereIn('matchday_id', $extraIds)->update(['matchday_id' => $matchdayId]);
                DB::table('matchdays')->whereIn('id', $extraIds)->delete();
            }

            return $matchdayId;
        }

        $matchdayInsert = [
            'elimination_id' => $eliminationId,
            'name'           => $matchdayName,
            'date'           => $matchDateTime->toDateString(),
            'order'          => $roundNumber,
            'created_at'     => $now,
            'updated_at'     => $now,
        ];
        if ($hasMatchdayStatus) {
            $matchdayInsert['status'] = 'scheduled';
        }

        return (int) DB::table('matchdays')->insertGetId($matchdayInsert);
    }

    private function marcarEliminatoriaFinalizada(Tournament $tournament, int $roundNumber): void
    {
        $now = now();

        if (Schema::hasTable('eliminations') && Schema::hasColumn('eliminations', 'status')) {
            $eliminationIds = DB::table('eliminations')
                ->where('tournament_id', $tournament->id)
                ->where('order', $roundNumber)
                ->pluck('id');

            DB::table('eliminations')
                ->where('tournament_id', $tournament->id)
                ->where('order', $roundNumber)
                ->update([
                    'status'     => 'finished',
                    'updated_at' => $now,
                ]);

            if (Schema::hasTable('matchdays') && Schema::hasColumn('matchdays', 'status')) {
                $matchdayIdsFromGames = $tournament->games()
                    ->where('matchday', $roundNumber)
                    ->whereNotNull('matchday_id')
                    ->pluck('matchday_id')
                    ->unique();

                if ($eliminationIds->isNotEmpty()) {
                    DB::table('matchdays')
                        ->whereIn('elimination_id', $eliminationIds)
                        ->update([
                            'status'     => 'finished',
                            'updated_at' => $now,
                        ]);
                }

                if ($matchdayIdsFromGames->isNotEmpty()) {
                    DB::table('matchdays')
                        ->whereIn('id', $matchdayIdsFromGames)
                        ->update([
                            'status'     => 'finished',
                            'updated_at' => $now,
                        ]);
                }
            }
        }
    }

    private function nombreRonda(int $roundNumber): string
    {
        return "Eliminatoria {$roundNumber}";
    }

    private function nombreJornada(int $roundNumber): string
    {
        return "Jornada {$roundNumber}";
    }
}