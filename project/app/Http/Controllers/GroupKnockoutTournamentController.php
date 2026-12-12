<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Team;
use App\Models\Tournament;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GroupKnockoutTournamentController extends Controller
{
    private const GROUP_STAGE_LABEL = 'Fase de Grupos';
    private const MAX_TEAMS_PER_GROUP = 4;

    public function index(Request $request)
    {
        $tournaments = Tournament::query()->orderByDesc('id')->get();
        $selectedTournamentId = (int) $request->get('tournament_id', $tournaments->first()?->id ?? 0);
        $selectedTournament = $tournaments->firstWhere('id', $selectedTournamentId) ?? $tournaments->first();

        $teams = Team::query()->where('is_active', true)->orderBy('name')->get();
        $selectedTeamIds = [];
        $groupedTeams = collect();
        $groupMatchdayTables = collect();
        $groupStages = collect();
        $groupMatches = collect();
        $knockoutMatches = collect();
        $eliminationTree = collect();
        $champion = null;
        $bonusQualifiersTable = null;

        if ($selectedTournament) {
            $pivotRows = DB::table('tournament_teams')
                ->where('tournament_id', $selectedTournament->id)
                ->orderBy('id')
                ->get();

            $selectedTeamIds = $pivotRows->pluck('team_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            $teamGroupMap = $pivotRows
                ->whereNotNull('group_name')
                ->pluck('group_name', 'team_id')
                ->map(fn ($g) => (string) $g)
                ->all();

            $matches = Game::query()
                ->with(['localTeam', 'visitorTeam', 'refereeCard'])
                ->where('tournament_id', $selectedTournament->id)
                ->orderBy('id')
                ->get();

            $matchdayMeta = $this->loadMatchdayMetadata($selectedTournament->id);
            $fairPlayCards = $this->loadFairPlayCards($selectedTournament->id);
            $hasReturnLeg = ! empty($selectedTournament->has_return_leg);
            $configuredQualifiers = max(1, (int) ($selectedTournament->qualifiers_per_group ?? 2));

            $groupOnlyMatches = $matches->filter(
                fn ($m) => $this->resolveMatchGroupName($m, $matchdayMeta, $teamGroupMap) !== null
            )->values();

            $groupedRows = $pivotRows->filter(fn ($row) => ! empty($row->group_name));
            if ($groupedRows->isNotEmpty()) {
                $teamsById = $teams->keyBy('id');
                $standingsByGroup = collect();

                $groupedTeams = $this->sortGroupsNaturally($groupedRows->groupBy('group_name'))
                    ->map(function ($members, $groupName) use (
                        $teamsById,
                        $groupOnlyMatches,
                        $matchdayMeta,
                        $teamGroupMap,
                        $fairPlayCards,
                        $configuredQualifiers,
                        $hasReturnLeg,
                        &$groupMatchdayTables,
                        &$standingsByGroup
                    ) {
                        $groupTeamIds = $members->pluck('team_id')
                            ->map(fn ($id) => (int) $id)
                            ->unique()
                            ->values()
                            ->all();

                        $effectiveQualifiers = $this->resolveQualifiersForGroupSize(
                            count($groupTeamIds),
                            $configuredQualifiers
                        );
                        $maxRoundsForGroup = $this->resolveRoundsForGroupSize(
                            count($groupTeamIds),
                            $hasReturnLeg
                        );

                        $thisGroupMatches = $groupOnlyMatches->filter(
                            fn ($m) => $this->resolveMatchGroupName($m, $matchdayMeta, $teamGroupMap) === $groupName
                        )->values();

                        $groupMatchdayTables->put(
                            $groupName,
                            $this->computePerMatchdayTables(
                                $groupTeamIds,
                                $teamsById,
                                $thisGroupMatches,
                                $matchdayMeta,
                                $fairPlayCards,
                                $effectiveQualifiers,
                                $maxRoundsForGroup,
                                $hasReturnLeg
                            )
                        );

                        $standings = $this->computeGroupStandings(
                            $groupTeamIds,
                            $teamsById,
                            $thisGroupMatches,
                            $matchdayMeta,
                            $fairPlayCards,
                            null,
                            $effectiveQualifiers,
                            $maxRoundsForGroup,
                            $hasReturnLeg
                        );

                        $standingsByGroup->put($groupName, collect($standings)->values());

                        return collect($standings)->map(function ($row) use ($teamsById, $groupName) {
                            $team = $teamsById->get($row['team_id']);
                            if (! $team) {
                                return null;
                            }
                            $teamClone = clone $team;
                            $teamClone->setAttribute('pivot', (object) [
                                'group_name' => $groupName,
                                'played' => $row['played'],
                                'won' => $row['won'],
                                'drawn' => $row['drawn'],
                                'lost' => $row['lost'],
                                'points' => $row['points'],
                                'max_points' => $row['max_points'],
                                'goals_for' => $row['goals_for'],
                                'goals_against' => $row['goals_against'],
                                'goal_difference' => $row['goal_difference'],
                                'fair_play_points' => $row['fair_play_points'],
                                'status' => $row['status'],
                                'status_matchday' => $row['status_matchday'],
                            ]);
                            return $teamClone;
                        })->filter()->values();
                    });

                $bonusQualifiersTable = $this->buildBonusQualifiersTable($standingsByGroup);
            }

            foreach ($matches as $match) {
                $meta = $matchdayMeta[(int) $match->matchday_id] ?? null;
                $elimName = $meta['elimination_name'] ?? '';
                $roundNum = $meta['normalized_round'] ?? null;
                $matchdayName = $roundNum ? "Jornada {$roundNum}" : ($meta['matchday_name'] ?? '');
                $matchGroupName = $this->resolveMatchGroupName($match, $matchdayMeta, $teamGroupMap);

                if ($matchGroupName !== null) {
                    $match->setAttribute('round_name', $matchGroupName . ($matchdayName ? ' • ' . $matchdayName : ''));
                    $groupMatches->push($match);
                } else {
                    $stageLabel = $elimName !== ''
                        ? $this->extractStageLabel($elimName)
                        : ($matchdayName ?: 'Eliminatoria');
                    $match->setAttribute('round_name', $stageLabel);
                    $knockoutMatches->push($match);
                }
            }

            $finalMatch = $knockoutMatches->last(function ($m) use ($matchdayMeta) {
                $elimName = (string) ($matchdayMeta[(int) $m->matchday_id]['elimination_name'] ?? '');
                return $this->extractStageLabel($elimName) === 'Final' && $m->status === 'finished';
            });

            if ($finalMatch) {
                if ($finalMatch->local_goals > $finalMatch->visitor_goals) {
                    $champion = $finalMatch->localTeam;
                } elseif ($finalMatch->visitor_goals > $finalMatch->local_goals) {
                    $champion = $finalMatch->visitorTeam;
                }
            }

            $fullTree = $this->buildEliminationTree(
                $selectedTournament->id,
                $matches,
                ! is_null($champion),
                $matchdayMeta
            );

            $groupStages = $fullTree->filter(fn ($stage) => $this->isGroupStageElimination((string) $stage['name']))->values();
            $eliminationTree = $fullTree->filter(fn ($stage) => ! $this->isGroupStageElimination((string) $stage['name']))->values();
        }

        return view('tournaments.groups_knockout', [
            'tournaments' => $tournaments,
            'selectedTournament' => $selectedTournament,
            'teams' => $teams,
            'selectedTeamIds' => $selectedTeamIds,
            'groupedTeams' => $groupedTeams,
            'groupMatchdayTables' => $groupMatchdayTables,
            'groupStages' => $groupStages,
            'groupMatches' => $groupMatches,
            'knockoutMatches' => $knockoutMatches,
            'eliminationTree' => $eliminationTree,
            'champion' => $champion,
            'bonusQualifiersTable' => $bonusQualifiersTable,
        ]);
    }

    private function buildBonusQualifiersTable(Collection $standingsByGroup): ?array
    {
        if ($standingsByGroup->count() !== 3) {
            return null;
        }

        $groupSizes = $standingsByGroup->map(fn ($rows) => $rows->count())->unique()->values();
        $isTwoTeamGroups = $groupSizes->count() === 1 && (int) $groupSizes->first() === 2;

        if ($isTwoTeamGroups) {
            $candidates = collect();
            foreach ($standingsByGroup as $gKey => $rows) {
                if ($rows->count() >= 2) {
                    $row = $rows[1];
                    $row['group_name'] = $gKey;
                    $candidates->push($row);
                }
            }

            if ($candidates->isEmpty()) {
                return null;
            }

            $sorted = $candidates->sort(function ($a, $b) {
                if ($b['points'] !== $a['points']) {
                    return $b['points'] <=> $a['points'];
                }
                if ($b['goal_difference'] !== $a['goal_difference']) {
                    return $b['goal_difference'] <=> $a['goal_difference'];
                }
                if ($b['goals_for'] !== $a['goals_for']) {
                    return $b['goals_for'] <=> $a['goals_for'];
                }
                if ($a['fair_play_points'] !== $b['fair_play_points']) {
                    return $a['fair_play_points'] <=> $b['fair_play_points'];
                }
                return strcmp($a['name'], $b['name']);
            })->values();

            $hasAnyPlayed = $sorted->contains(fn ($r) => (int) ($r['played'] ?? 0) > 0);
            $allFinished = $sorted->every(fn ($r) => (int) ($r['played'] ?? 0) >= 1);

            $rowsWithStatus = $sorted->map(function ($row, $idx) use ($hasAnyPlayed, $allFinished) {
                $status = 'pending';
                if ($idx === 0 && ($allFinished || ($hasAnyPlayed && (int) $row['points'] > 0))) {
                    $status = 'qualified';
                } elseif ($allFinished && $idx > 0) {
                    $status = 'eliminated';
                }
                $row['status'] = $status;
                return $row;
            })->values();

            return [
                'title' => 'Tabla de mejores segundos lugares',
                'subtitle' => 'El mejor 2.º lugar avanza a Semifinal para completar los 4 clasificados (desempate: Pts, DG, GF, Fair Play).',
                'badge' => 'Clasifica el mejor 2.º',
                'qualifies_count' => 1,
                'rows' => $rowsWithStatus,
            ];
        }

        $thirdCandidates = collect();
        foreach ($standingsByGroup as $gKey => $rows) {
            if ($rows->count() >= 3) {
                $row = $rows[2];
                $row['group_name'] = $gKey;
                $thirdCandidates->push($row);
            }
        }

        if ($thirdCandidates->isEmpty()) {
            return null;
        }

        $sortedThirds = $thirdCandidates->sort(function ($a, $b) {
            if ($b['points'] !== $a['points']) {
                return $b['points'] <=> $a['points'];
            }
            if ($b['goal_difference'] !== $a['goal_difference']) {
                return $b['goal_difference'] <=> $a['goal_difference'];
            }
            if ($b['goals_for'] !== $a['goals_for']) {
                return $b['goals_for'] <=> $a['goals_for'];
            }
            if ($a['fair_play_points'] !== $b['fair_play_points']) {
                return $a['fair_play_points'] <=> $b['fair_play_points'];
            }
            return strcmp($a['name'], $b['name']);
        })->values();

        return [
            'title' => 'Tabla de mejores terceros lugares',
            'subtitle' => 'Los 2 mejores terceros avanzan a Cuartos de Final (desempate: Pts, DG, GF, Fair Play).',
            'badge' => 'Clasifican los 2 mejores',
            'qualifies_count' => 2,
            'rows' => $sortedThirds,
        ];
    }

    public function saveTeams(Request $request)
    {
        $request->validate([
            'tournament_id' => ['required', 'integer', 'exists:tournaments,id'],
            'team_ids' => ['nullable', 'array'],
            'team_ids.*' => ['integer', 'exists:teams,id'],
        ]);

        $tournamentId = (int) $request->input('tournament_id');
        $tournament = Tournament::query()->find($tournamentId);

        $hasExistingTeams = DB::table('tournament_teams')
            ->where('tournament_id', $tournamentId)
            ->exists();

        $hasGeneratedStructure = DB::table('eliminations')
            ->where('tournament_id', $tournamentId)
            ->exists()
            || Game::query()->where('tournament_id', $tournamentId)->exists();

        if ($hasExistingTeams || $hasGeneratedStructure) {
            return $this->redirectToSection($tournamentId, 'sec-teams', 'save-teams')
                ->withErrors([
                    'team_ids' => 'El torneo ya está guardado y los equipos participantes ya no se pueden modificar desde aquí.',
                ]);
        }

        if (! $request->has('team_ids')) {
            return $this->redirectToSection($tournamentId, 'sec-teams', 'save-teams')
                ->withErrors(['team_ids' => 'La selección de equipos se administra desde la creación o edición del torneo.']);
        }

        $teamIds = collect($request->input('team_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($teamIds->count() < 4 || $teamIds->count() % 2 !== 0) {
            return $this->redirectToSection($tournamentId, 'sec-teams', 'save-teams')
                ->withErrors(['team_ids' => 'Debes seleccionar una cantidad par de equipos (mínimo 4).']);
        }

        $configuredTeamsCount = (int) ($tournament?->teams_count ?? 0);
        if ($configuredTeamsCount >= 4 && $teamIds->count() !== $configuredTeamsCount) {
            return $this->redirectToSection($tournamentId, 'sec-teams', 'save-teams')
                ->withErrors([
                    'team_ids' => "Seleccionaste {$teamIds->count()} equipos, pero el torneo está configurado con {$configuredTeamsCount}.",
                ]);
        }

        $configuredGroupsCount = (int) ($tournament?->groups_count ?? 0);
        if ($configuredGroupsCount >= 2 && $teamIds->count() > $configuredGroupsCount * self::MAX_TEAMS_PER_GROUP) {
            $maxAllowed = $configuredGroupsCount * self::MAX_TEAMS_PER_GROUP;
            return $this->redirectToSection($tournamentId, 'sec-teams', 'save-teams')
                ->withErrors([
                    'team_ids' => 'En Fase de grupos se aceptan como máximo ' . self::MAX_TEAMS_PER_GROUP . " equipos por grupo (máximo {$maxAllowed} equipos para {$configuredGroupsCount} grupos).",
                ]);
        }

        DB::transaction(function () use ($tournamentId, $teamIds) {
            $existing = DB::table('tournament_teams')
                ->where('tournament_id', $tournamentId)
                ->get()
                ->keyBy('team_id');

            DB::table('tournament_teams')
                ->where('tournament_id', $tournamentId)
                ->whereNotIn('team_id', $teamIds->all())
                ->delete();

            $now = now();
            foreach ($teamIds as $teamId) {
                $prev = $existing->get($teamId);
                DB::table('tournament_teams')->updateOrInsert(
                    [
                        'tournament_id' => $tournamentId,
                        'team_id' => $teamId,
                    ],
                    [
                        'group_name' => $prev?->group_name,
                        'points' => (int) ($prev?->points ?? 0),
                        'created_at' => $prev?->created_at ?? $now,
                        'updated_at' => $now,
                    ]
                );
            }

            Tournament::query()->whereKey($tournamentId)->update(['teams_count' => $teamIds->count()]);
        });

        return $this->redirectToSection($tournamentId, 'sec-teams', 'save-teams')
            ->with('success', 'Equipos del torneo guardados correctamente.');
    }

    public function drawGroups(Request $request)
    {
        $request->validate([
            'tournament_id' => ['required', 'integer', 'exists:tournaments,id'],
            'group_count' => ['nullable', 'integer', 'min:2', 'max:8'],
        ]);

        $tournamentId = (int) $request->input('tournament_id');
        $tournament = Tournament::query()->find($tournamentId);

        $pivotRows = DB::table('tournament_teams')
            ->where('tournament_id', $tournamentId)
            ->get();

        $teamGroupMap = $pivotRows
            ->whereNotNull('group_name')
            ->pluck('group_name', 'team_id')
            ->map(fn ($g) => (string) $g)
            ->all();

        $matchdayMeta = $this->loadMatchdayMetadata($tournamentId);
        $hasGeneratedGroupMatches = Game::query()
            ->where('tournament_id', $tournamentId)
            ->get()
            ->contains(fn ($m) => $this->resolveMatchGroupName($m, $matchdayMeta, $teamGroupMap) !== null);

        if ($hasGeneratedGroupMatches) {
            return $this->redirectToSection($tournamentId, 'sec-draw', 'draw-groups')
                ->withErrors(['group_count' => 'Ya se generaron los partidos de grupos; no se pueden volver a sortear los grupos.']);
        }

        $teamIds = $pivotRows
            ->pluck('team_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($teamIds->count() < 4) {
            return $this->redirectToSection($tournamentId, 'sec-draw', 'draw-groups')
                ->withErrors(['group_count' => 'Se requieren al menos 4 equipos asignados al torneo para sortear grupos.']);
        }

        $configuredGroups = (int) ($tournament?->groups_count ?? 0);
        if ($request->filled('group_count')) {
            $groupCount = (int) $request->input('group_count');
        } elseif ($configuredGroups >= 2) {
            $groupCount = $configuredGroups;
        } else {
            $groupCount = (int) ceil($teamIds->count() / self::MAX_TEAMS_PER_GROUP);
            $groupCount = max(2, min(8, $groupCount));
        }

        if ($teamIds->count() < $groupCount * 2) {
            return $this->redirectToSection($tournamentId, 'sec-draw', 'draw-groups')
                ->withErrors(['group_count' => "Hay {$teamIds->count()} equipos; no alcanzan para formar {$groupCount} grupos."]);
        }

        $maxAllowedTeams = $groupCount * self::MAX_TEAMS_PER_GROUP;
        if ($teamIds->count() > $maxAllowedTeams) {
            return $this->redirectToSection($tournamentId, 'sec-draw', 'draw-groups')
                ->withErrors([
                    'group_count' => 'En Fase de grupos se aceptan como máximo ' . self::MAX_TEAMS_PER_GROUP . " equipos por grupo ({$maxAllowedTeams} equipos para {$groupCount} grupos).",
                ]);
        }

        $letters = range('A', 'Z');
        $groupNames = array_map(fn ($i) => 'Grupo ' . ($letters[$i] ?? ($i + 1)), range(0, $groupCount - 1));

        $shuffled = $teamIds->shuffle()->values();
        $buckets = array_fill(0, $groupCount, []);
        foreach ($shuffled as $idx => $teamId) {
            $buckets[$idx % $groupCount][] = (int) $teamId;
        }
        $balancedChunks = collect($buckets)->map(fn ($items) => collect($items))->values();

        DB::transaction(function () use ($tournamentId, $balancedChunks, $groupNames, $groupCount) {
            $oldElimIds = DB::table('eliminations')
                ->where('tournament_id', $tournamentId)
                ->pluck('id');

            if ($oldElimIds->isNotEmpty()) {
                $oldMatchdayIds = DB::table('matchdays')
                    ->whereIn('elimination_id', $oldElimIds)
                    ->pluck('id');

                if ($oldMatchdayIds->isNotEmpty()) {
                    Game::query()->whereIn('matchday_id', $oldMatchdayIds)->delete();
                    DB::table('matchdays')->whereIn('id', $oldMatchdayIds)->delete();
                }

                DB::table('eliminations')->whereIn('id', $oldElimIds)->delete();
            }

            DB::table('tournament_teams')
                ->where('tournament_id', $tournamentId)
                ->update([
                    'group_name' => null,
                    'points' => 0,
                    'updated_at' => now(),
                ]);

            $this->firstOrCreateElimination(
                $tournamentId,
                $this->formatEliminationName(1, self::GROUP_STAGE_LABEL),
                1
            );

            foreach ($balancedChunks as $orderIdx => $chunk) {
                $groupName = $groupNames[$orderIdx] ?? ('Grupo ' . ($orderIdx + 1));

                foreach ($chunk as $teamId) {
                    DB::table('tournament_teams')
                        ->where('tournament_id', $tournamentId)
                        ->where('team_id', (int) $teamId)
                        ->update([
                            'group_name' => $groupName,
                            'points' => 0,
                            'updated_at' => now(),
                        ]);
                }
            }

            Tournament::query()->whereKey($tournamentId)->update(['groups_count' => $groupCount]);
        });

        return $this->redirectToSection($tournamentId, 'sec-draw', 'draw-groups')
            ->with('success', "Grupos sorteados ({$groupCount} grupos) y registrados en Eliminatorias.");
    }

    public function generateGroupMatches(Request $request)
    {
        $request->validate([
            'tournament_id' => ['required', 'integer', 'exists:tournaments,id'],
        ]);

        $tournamentId = (int) $request->input('tournament_id');
        $tournament = Tournament::query()->find($tournamentId);
        $hasReturnLeg = ! empty($tournament?->has_return_leg);

        $groupedRows = DB::table('tournament_teams')
            ->where('tournament_id', $tournamentId)
            ->whereNotNull('group_name')
            ->orderBy('group_name')
            ->orderBy('id')
            ->get()
            ->groupBy('group_name');

        if ($groupedRows->isEmpty()) {
            return $this->redirectToSection($tournamentId, 'sec-draw', 'generate-group-matches')
                ->withErrors(['groups' => 'Primero debes sortear los grupos.']);
        }

        foreach ($groupedRows as $groupName => $members) {
            $uniqueCount = $members->pluck('team_id')->unique()->count();
            if ($uniqueCount < 2) {
                return $this->redirectToSection($tournamentId, 'sec-draw', 'generate-group-matches')
                    ->withErrors(['groups' => "El {$groupName} necesita al menos 2 equipos para generar partidos."]);
            }
            if ($uniqueCount > self::MAX_TEAMS_PER_GROUP) {
                return $this->redirectToSection($tournamentId, 'sec-draw', 'generate-group-matches')
                    ->withErrors([
                        'groups' => 'El ' . $groupName . ' tiene ' . $uniqueCount . ' equipos; se aceptan como máximo ' . self::MAX_TEAMS_PER_GROUP . ' equipos por grupo.',
                    ]);
            }
        }

        $fieldId = $this->resolveDefaultFieldId($tournamentId);
        if (! $fieldId) {
            return $this->redirectToSection($tournamentId, 'sec-draw', 'generate-group-matches')
                ->withErrors(['groups' => 'No hay una cancha disponible registrada para asignar a los partidos.']);
        }

        DB::transaction(function () use ($tournamentId, $groupedRows, $fieldId, $hasReturnLeg) {
            $oldGroupElimIds = DB::table('eliminations')
                ->where('tournament_id', $tournamentId)
                ->get()
                ->filter(fn ($e) => $this->isGroupStageElimination((string) $e->name))
                ->pluck('id');

            $oldGroupMatchdayIds = collect();
            if ($oldGroupElimIds->isNotEmpty()) {
                $oldGroupMatchdayIds = DB::table('matchdays')
                    ->whereIn('elimination_id', $oldGroupElimIds)
                    ->pluck('id');

                if ($oldGroupMatchdayIds->isNotEmpty()) {
                    Game::query()->whereIn('matchday_id', $oldGroupMatchdayIds)->delete();
                    DB::table('matchdays')->whereIn('id', $oldGroupMatchdayIds)->delete();
                }

                DB::table('eliminations')->whereIn('id', $oldGroupElimIds)->delete();
            }

            Game::query()
                ->where('tournament_id', $tournamentId)
                ->where(function ($q) use ($oldGroupMatchdayIds) {
                    $q->where('notes', 'like', 'Grupo %');
                    if ($oldGroupMatchdayIds->isNotEmpty()) {
                        $q->orWhereIn('matchday_id', $oldGroupMatchdayIds->all());
                    }
                })
                ->delete();

            DB::table('tournament_teams')
                ->where('tournament_id', $tournamentId)
                ->update(['points' => 0, 'updated_at' => now()]);

            $eliminationId = $this->firstOrCreateElimination(
                $tournamentId,
                $this->formatEliminationName(1, self::GROUP_STAGE_LABEL),
                1
            );

            $schedulesByGroup = [];
            $maxRounds = 0;

            foreach ($this->sortGroupsNaturally($groupedRows) as $groupName => $members) {
                $teamIds = $members->pluck('team_id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                $rounds = $this->generateScheduleForGroup($teamIds, $hasReturnLeg);

                $schedulesByGroup[$groupName] = $rounds;
                $maxRounds = max($maxRounds, $this->resolveRoundsForGroupSize(count($teamIds), $hasReturnLeg));
            }

            $matchdayIdsByRound = [];
            for ($jornadaNumber = 1; $jornadaNumber <= $maxRounds; $jornadaNumber++) {
                $matchdayName = "Jornada {$jornadaNumber}";
                $matchdayIdsByRound[$jornadaNumber] = $this->createFreshMatchday(
                    $eliminationId,
                    $matchdayName,
                    now()->addDays($jornadaNumber - 1)->toDateString(),
                    $jornadaNumber
                );
            }

            for ($jornadaNumber = 1; $jornadaNumber <= $maxRounds; $jornadaNumber++) {
                $matchdayName = "Jornada {$jornadaNumber}";
                $matchdayId = $matchdayIdsByRound[$jornadaNumber];
                $slotCounter = 0;

                foreach ($schedulesByGroup as $groupName => $roundsList) {
                    $roundPairs = $roundsList[$jornadaNumber] ?? [];
                    foreach ($roundPairs as $pair) {
                        if (! is_array($pair) || count($pair) < 2) {
                            continue;
                        }
                        [$localId, $visitorId] = [(int) $pair[0], (int) $pair[1]];
                        if ($localId <= 0 || $visitorId <= 0 || $localId === $visitorId) {
                            continue;
                        }

                        $game = new Game();
                        $game->tournament_id = $tournamentId;
                        $game->matchday_id = (int) $matchdayId;
                        $game->matchday = $jornadaNumber;
                        $game->local_team_id = $localId;
                        $game->visitor_team_id = $visitorId;
                        $game->field_id = $fieldId;
                        $game->date_time = now()->addDays($jornadaNumber - 1)->addHours(($slotCounter + 1) * 2);
                        $game->local_goals = 0;
                        $game->visitor_goals = 0;
                        $game->status = 'scheduled';
                        $game->notes = "{$groupName} · {$matchdayName}";
                        $game->save();
                        $slotCounter++;
                    }
                }
            }
        });

        return $this->redirectToSection($tournamentId, 'sec-draw', 'generate-group-matches')
            ->with('success', $hasReturnLeg
                ? 'Partidos y jornadas de fase de grupos generados en jornadas compartidas (ida y vuelta).'
                : 'Partidos y jornadas de fase de grupos generados en jornadas compartidas correctamente.');
    }

    public function saveMatchResult(Request $request, Game $game)
    {
        $validated = $request->validate([
            'local_goals' => ['required', 'integer', 'min:0', 'max:999'],
            'visitor_goals' => ['required', 'integer', 'min:0', 'max:999'],
        ]);

        $localGoals = (int) $validated['local_goals'];
        $visitorGoals = (int) $validated['visitor_goals'];

        DB::transaction(function () use ($game, $localGoals, $visitorGoals) {
            $game->update([
                'local_goals' => $localGoals,
                'visitor_goals' => $visitorGoals,
                'status' => 'finished',
            ]);

            if ($game->matchday_id) {
                $this->syncMatchdayStatus((int) $game->matchday_id);
            }

            $this->recalculateGroupPoints((int) $game->tournament_id);
        });

        $matchdayMeta = $this->loadMatchdayMetadata((int) $game->tournament_id);
        $elimName = $matchdayMeta[(int) $game->matchday_id]['elimination_name'] ?? '';
        $isGroupMatch = $this->isGroupStageElimination($elimName)
            || str_starts_with((string) $game->notes, 'Grupo ');
        $targetSection = $isGroupMatch ? 'sec-groups' : 'sec-knockout';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['message' => 'Marcador guardado correctamente.']);
        }

        return $this->redirectToSection((int) $game->tournament_id, $targetSection);
    }

    public function generateKnockout(Request $request)
    {
        $request->validate([
            'tournament_id' => ['required', 'integer', 'exists:tournaments,id'],
        ]);

        $tournamentId = (int) $request->input('tournament_id');
        $tournament = Tournament::query()->find($tournamentId);
        $hasReturnLeg = ! empty($tournament?->has_return_leg);
        $configuredQualifiers = max(1, (int) ($tournament?->qualifiers_per_group ?? 2));

        $fieldId = $this->resolveDefaultFieldId($tournamentId);

        if (! $fieldId) {
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                ->withErrors(['knockout' => 'No hay una cancha disponible registrada para asignar a las eliminatorias.']);
        }

        $pivotRows = DB::table('tournament_teams')
            ->where('tournament_id', $tournamentId)
            ->whereNotNull('group_name')
            ->get();

        if ($pivotRows->isEmpty()) {
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                ->withErrors(['knockout' => 'Primero sortea los grupos y juega los partidos de fase de grupos.']);
        }

        $teamGroupMap = $pivotRows
            ->pluck('group_name', 'team_id')
            ->map(fn ($g) => (string) $g)
            ->all();

        $matches = Game::query()->where('tournament_id', $tournamentId)->get();
        $matchdayMeta = $this->loadMatchdayMetadata($tournamentId);

        $hasExistingKnockout = $matches->contains(function ($m) use ($matchdayMeta) {
            $elim = (string) ($matchdayMeta[(int) $m->matchday_id]['elimination_name'] ?? '');
            return $elim !== '' && ! $this->isGroupStageElimination($elim);
        });

        if ($hasExistingKnockout) {
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                ->withErrors(['knockout' => 'Las eliminatorias ya fueron generadas y no se pueden volver a generar.']);
        }

        $fairPlayCards = $this->loadFairPlayCards($tournamentId);
        $teamsById = Team::query()->whereIn('id', $pivotRows->pluck('team_id'))->get()->keyBy('id');

        $groupOnlyMatches = $matches->filter(
            fn ($m) => $this->resolveMatchGroupName($m, $matchdayMeta, $teamGroupMap) !== null
        )->values();

        if ($groupOnlyMatches->isEmpty()) {
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                ->withErrors(['knockout' => 'Primero genera y juega los partidos de la fase de grupos antes de generar la eliminatoria.']);
        }

        $finishedGroupCount = $groupOnlyMatches->where('status', 'finished')->count();
        if ($finishedGroupCount === 0) {
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                ->withErrors(['knockout' => 'Aún no hay resultados registrados en la fase de grupos para definir a los clasificados.']);
        }

        if ($finishedGroupCount < $groupOnlyMatches->count()) {
            $pendingCount = $groupOnlyMatches->count() - $finishedGroupCount;
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                ->withErrors([
                    'knockout' => "Debes finalizar todos los partidos de la fase de grupos antes de generar la eliminatoria (faltan {$pendingCount} partido(s) por finalizar).",
                ]);
        }

        $standingsByGroup = $this->sortGroupsNaturally($pivotRows->groupBy('group_name'))
            ->map(function ($members, $groupName) use (
                $teamsById,
                $groupOnlyMatches,
                $matchdayMeta,
                $teamGroupMap,
                $fairPlayCards,
                $configuredQualifiers,
                $hasReturnLeg
            ) {
                $ids = $members->pluck('team_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
                $effectiveQualifiers = $this->resolveQualifiersForGroupSize(count($ids), $configuredQualifiers);
                $maxRoundsForGroup = $this->resolveRoundsForGroupSize(count($ids), $hasReturnLeg);

                $thisGroupMatches = $groupOnlyMatches->filter(
                    fn ($m) => $this->resolveMatchGroupName($m, $matchdayMeta, $teamGroupMap) === $groupName
                )->values();

                return collect($this->computeGroupStandings(
                    $ids,
                    $teamsById,
                    $thisGroupMatches,
                    $matchdayMeta,
                    $fairPlayCards,
                    null,
                    $effectiveQualifiers,
                    $maxRoundsForGroup,
                    $hasReturnLeg
                ))->values();
            });

        $groupKeys = $standingsByGroup->keys()->values();
        if (! in_array($groupKeys->count(), [2, 3, 4], true)) {
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                ->withErrors(['knockout' => 'Se necesitan 2, 3 o 4 grupos para generar las llaves eliminatorias.']);
        }

        $groupSizes = $standingsByGroup->map(fn ($rows) => $rows->count())->unique()->values();
        $isTwoTeamGroups = $groupSizes->count() === 1 && (int) $groupSizes->first() === 2;

        $qualifiersByGroup = $standingsByGroup->map(function ($standings) use ($configuredQualifiers) {
            $effectiveQualifiers = $this->resolveQualifiersForGroupSize($standings->count(), $configuredQualifiers);
            return $standings->take($effectiveQualifiers)->values();
        });

        $pairings = [];
        $stageLabel = 'Semifinal';
        $stageOrder = 20;

        if ($groupKeys->count() === 3 && $isTwoTeamGroups) {
            foreach ($groupKeys as $gKey) {
                if (($standingsByGroup[$gKey] ?? collect())->count() < 2) {
                    return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                        ->withErrors(['knockout' => "Faltan equipos en {$gKey}."]);
                }
            }

            $runnerUpCandidates = collect();
            foreach ($groupKeys as $gKey) {
                $runnerUp = $standingsByGroup[$gKey][1];
                $runnerUp['group_name'] = $gKey;
                $runnerUpCandidates->push($runnerUp);
            }

            $bestRunnerUp = $runnerUpCandidates
                ->sort(function ($a, $b) {
                    if ($b['points'] !== $a['points']) {
                        return $b['points'] <=> $a['points'];
                    }
                    if ($b['goal_difference'] !== $a['goal_difference']) {
                        return $b['goal_difference'] <=> $a['goal_difference'];
                    }
                    if ($b['goals_for'] !== $a['goals_for']) {
                        return $b['goals_for'] <=> $a['goals_for'];
                    }
                    if ($a['fair_play_points'] !== $b['fair_play_points']) {
                        return $a['fair_play_points'] <=> $b['fair_play_points'];
                    }
                    return strcmp($a['name'], $b['name']);
                })
                ->first();

            if (! $bestRunnerUp) {
                return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                    ->withErrors(['knockout' => 'No se pudo determinar el mejor segundo lugar para completar la Semifinal.']);
            }

            $firstA = (int) $standingsByGroup[$groupKeys[0]][0]['team_id'];
            $firstB = (int) $standingsByGroup[$groupKeys[1]][0]['team_id'];
            $firstC = (int) $standingsByGroup[$groupKeys[2]][0]['team_id'];
            $bestSecondId = (int) $bestRunnerUp['team_id'];

            $pairings = [
                [$firstA, $bestSecondId],
                [$firstB, $firstC],
            ];
            $stageLabel = 'Semifinal';
            $stageOrder = 20;
        } elseif ($groupKeys->count() === 3 && ! $isTwoTeamGroups) {
            foreach ($groupKeys as $gKey) {
                if (($qualifiersByGroup[$gKey] ?? collect())->count() < 2) {
                    return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                        ->withErrors(['knockout' => "Faltan equipos clasificados en {$gKey}."]);
                }
            }

            $thirdPlaceCandidates = collect();
            foreach ($standingsByGroup as $gKey => $groupStandings) {
                if ($groupStandings->count() >= 3) {
                    $thirdRow = $groupStandings[2];
                    $thirdRow['group_name'] = $gKey;
                    $thirdPlaceCandidates->push($thirdRow);
                }
            }

            $bestThirds = $thirdPlaceCandidates
                ->sort(function ($a, $b) {
                    if ($b['points'] !== $a['points']) {
                        return $b['points'] <=> $a['points'];
                    }
                    if ($b['goal_difference'] !== $a['goal_difference']) {
                        return $b['goal_difference'] <=> $a['goal_difference'];
                    }
                    if ($b['goals_for'] !== $a['goals_for']) {
                        return $b['goals_for'] <=> $a['goals_for'];
                    }
                    if ($a['fair_play_points'] !== $b['fair_play_points']) {
                        return $a['fair_play_points'] <=> $b['fair_play_points'];
                    }
                    return strcmp($a['name'], $b['name']);
                })
                ->take(2)
                ->values();

            if ($bestThirds->count() < 2) {
                return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                    ->withErrors(['knockout' => 'No hay suficientes terceros lugares para completar los 8 clasificados a Cuartos de Final.']);
            }

            $gA = $groupKeys[0];
            $gB = $groupKeys[1];
            $gC = $groupKeys[2];

            $mA = $qualifiersByGroup[$gA];
            $mB = $qualifiersByGroup[$gB];
            $mC = $qualifiersByGroup[$gC];

            $bestThird1 = (int) $bestThirds[0]['team_id'];
            $bestThird2 = (int) $bestThirds[1]['team_id'];

            $pairings = [
                [(int) $mA[0]['team_id'], $bestThird2],
                [(int) $mB[0]['team_id'], (int) $mC[1]['team_id']],
                [(int) $mC[0]['team_id'], (int) $mA[1]['team_id']],
                [(int) $mB[1]['team_id'], $bestThird1],
            ];
            $stageLabel = 'Cuartos de Final';
            $stageOrder = 10;
        } elseif ($isTwoTeamGroups) {
            foreach ($groupKeys as $gKey) {
                if (($qualifiersByGroup[$gKey] ?? collect())->count() < 1) {
                    return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                        ->withErrors(['knockout' => "Falta equipo clasificado en {$gKey}."]);
                }
            }

            if ($groupKeys->count() === 2) {
                $pairings = [
                    [
                        (int) $qualifiersByGroup[$groupKeys[0]][0]['team_id'],
                        (int) $qualifiersByGroup[$groupKeys[1]][0]['team_id'],
                    ],
                ];
                $stageLabel = 'Final';
                $stageOrder = 30;
            } else {
                $pairings = [
                    [
                        (int) $qualifiersByGroup[$groupKeys[0]][0]['team_id'],
                        (int) $qualifiersByGroup[$groupKeys[1]][0]['team_id'],
                    ],
                    [
                        (int) $qualifiersByGroup[$groupKeys[2]][0]['team_id'],
                        (int) $qualifiersByGroup[$groupKeys[3]][0]['team_id'],
                    ],
                ];
                $stageLabel = 'Semifinal';
                $stageOrder = 20;
            }
        } else {
            for ($i = 0; $i < $groupKeys->count(); $i += 2) {
                if (! isset($groupKeys[$i + 1])) {
                    break;
                }
                $g1 = $groupKeys[$i];
                $g2 = $groupKeys[$i + 1];
                $m1 = $qualifiersByGroup[$g1];
                $m2 = $qualifiersByGroup[$g2];

                if ($m1->count() < 2 || $m2->count() < 2) {
                    return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
                        ->withErrors(['knockout' => "Faltan equipos clasificados en {$g1} o {$g2}."]);
                }

                $pairings[] = [(int) $m1[0]['team_id'], (int) $m2[1]['team_id']];
                $pairings[] = [(int) $m2[0]['team_id'], (int) $m1[1]['team_id']];
            }
            $stageLabel = count($pairings) === 4 ? 'Cuartos de Final' : 'Semifinal';
            $stageOrder = $stageLabel === 'Cuartos de Final' ? 10 : 20;
        }

        DB::transaction(function () use ($tournamentId, $stageLabel, $stageOrder, $pairings, $fieldId, &$eliminationName) {
            $this->clearKnockoutMatchesForTournament($tournamentId);

            $eliminationNumber = $this->nextEliminationNumber($tournamentId);
            $eliminationName = $this->formatEliminationName($eliminationNumber, $stageLabel);

            $eliminationId = $this->firstOrCreateElimination($tournamentId, $eliminationName, $stageOrder);
            $matchdayId = $this->firstOrCreateMatchday(
                $eliminationId,
                'Jornada 1',
                now()->addDays(7)->toDateString(),
                1
            );

            foreach ($pairings as $idx => [$localId, $visitorId]) {
                $game = new Game();
                $game->tournament_id = $tournamentId;
                $game->matchday_id = (int) $matchdayId;
                $game->matchday = 1;
                $game->local_team_id = $localId;
                $game->visitor_team_id = $visitorId;
                $game->field_id = $fieldId;
                $game->date_time = now()->addDays(7)->addHours($idx * 3);
                $game->local_goals = 0;
                $game->visitor_goals = 0;
                $game->status = 'scheduled';
                $game->notes = $stageLabel;
                $game->save();
            }
        });

        return $this->redirectToSection($tournamentId, 'sec-knockout', 'generate-knockout')
            ->with('success', "Eliminatoria ({$eliminationName}) generada y vinculada a Eliminatorias y Jornadas.");
    }

    public function advanceRound(Request $request)
    {
        $request->validate([
            'tournament_id' => ['required', 'integer', 'exists:tournaments,id'],
        ]);

        $tournamentId = (int) $request->input('tournament_id');
        $fieldId = $this->resolveDefaultFieldId($tournamentId);

        if (! $fieldId) {
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'advance-round')
                ->withErrors(['knockout' => 'No hay una cancha disponible registrada para avanzar de ronda.']);
        }

        $matchdayMeta = $this->loadMatchdayMetadata($tournamentId);
        $knockoutMatches = Game::query()
            ->with(['localTeam', 'visitorTeam'])
            ->where('tournament_id', $tournamentId)
            ->orderBy('id')
            ->get()
            ->filter(function ($m) use ($matchdayMeta) {
                $elim = (string) ($matchdayMeta[(int) $m->matchday_id]['elimination_name'] ?? '');
                return $elim !== '' && ! $this->isGroupStageElimination($elim);
            })
            ->values();

        if ($knockoutMatches->isEmpty()) {
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'advance-round')
                ->withErrors(['knockout' => 'Primero debes generar la fase eliminatoria.']);
        }

        $stageRank = [
            'Cuartos de Final' => 1,
            'Semifinal' => 2,
            'Final' => 3,
        ];

        $latestStageLabel = $knockoutMatches
            ->map(fn ($m) => $this->extractStageLabel((string) ($matchdayMeta[(int) $m->matchday_id]['elimination_name'] ?? '')))
            ->filter()
            ->sortBy(fn ($label) => $stageRank[$label] ?? 99)
            ->last();

        if ($latestStageLabel === 'Final') {
            $finalMatches = $knockoutMatches->filter(function ($m) use ($matchdayMeta) {
                $elim = (string) ($matchdayMeta[(int) $m->matchday_id]['elimination_name'] ?? '');
                return $this->extractStageLabel($elim) === 'Final';
            });

            $isFinalFinished = $finalMatches->isNotEmpty()
                && $finalMatches->every(fn ($m) => $m->status === 'finished');

            if ($isFinalFinished) {
                $lastFinal = $finalMatches->last();
                $championName = null;
                if ($lastFinal->local_goals > $lastFinal->visitor_goals) {
                    $championName = $lastFinal->localTeam?->name;
                } elseif ($lastFinal->visitor_goals > $lastFinal->local_goals) {
                    $championName = $lastFinal->visitorTeam?->name;
                }

                if ($championName) {
                    return $this->redirectToSection($tournamentId, 'sec-knockout', 'advance-round')
                        ->withErrors(['knockout' => "El torneo ya finalizó; el campeón es {$championName}."]);
                }

                return $this->redirectToSection($tournamentId, 'sec-knockout', 'advance-round')
                    ->withErrors(['knockout' => 'El torneo ya finalizó; el campeón ya está definido.']);
            }

            return $this->redirectToSection($tournamentId, 'sec-knockout', 'advance-round')
                ->withErrors(['knockout' => 'La Final ya está generada; guarda su marcador para definir al campeón.']);
        }

        $currentRoundMatches = $knockoutMatches->filter(function ($m) use ($matchdayMeta, $latestStageLabel) {
            $elim = (string) ($matchdayMeta[(int) $m->matchday_id]['elimination_name'] ?? '');
            return $this->extractStageLabel($elim) === $latestStageLabel;
        })->values();

        $winners = [];
        foreach ($currentRoundMatches as $match) {
            if ($match->status !== 'finished') {
                return $this->redirectToSection($tournamentId, 'sec-knockout', 'advance-round')
                    ->withErrors(['knockout' => "Termina y guarda todos los marcadores de {$latestStageLabel} antes de avanzar."]);
            }
            if ($match->local_goals === $match->visitor_goals) {
                return $this->redirectToSection($tournamentId, 'sec-knockout', 'advance-round')
                    ->withErrors(['knockout' => 'No puede haber empates en eliminatoria; define un ganador en el marcador.']);
            }
            $winnerId = $match->local_goals > $match->visitor_goals
                ? (int) $match->local_team_id
                : (int) $match->visitor_team_id;

            if (! in_array($winnerId, $winners, true)) {
                $winners[] = $winnerId;
            }
        }

        if (count($winners) < 2) {
            return $this->redirectToSection($tournamentId, 'sec-knockout', 'advance-round')
                ->withErrors(['knockout' => 'No hay suficientes ganadores para armar la siguiente ronda.']);
        }

        $nextStageLabel = $latestStageLabel === 'Cuartos de Final' ? 'Semifinal' : 'Final';
        $nextOrder = $nextStageLabel === 'Final' ? 30 : 20;
        $nextEliminationNumber = $this->nextEliminationNumber($tournamentId);
        $nextEliminationName = $this->formatEliminationName($nextEliminationNumber, $nextStageLabel);

        DB::transaction(function () use ($tournamentId, $nextEliminationName, $nextStageLabel, $nextOrder, $winners, $fieldId) {
            $eliminationId = $this->firstOrCreateElimination($tournamentId, $nextEliminationName, $nextOrder);
            $matchdayId = $this->firstOrCreateMatchday(
                $eliminationId,
                'Jornada 1',
                now()->addDays(14)->toDateString(),
                1
            );

            for ($i = 0; $i + 1 < count($winners); $i += 2) {
                $localId = $winners[$i];
                $visitorId = $winners[$i + 1];

                $exists = Game::query()
                    ->where('tournament_id', $tournamentId)
                    ->where('matchday_id', (int) $matchdayId)
                    ->where('local_team_id', $localId)
                    ->where('visitor_team_id', $visitorId)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $game = new Game();
                $game->tournament_id = $tournamentId;
                $game->matchday_id = (int) $matchdayId;
                $game->matchday = 1;
                $game->local_team_id = $localId;
                $game->visitor_team_id = $visitorId;
                $game->field_id = $fieldId;
                $game->date_time = now()->addDays(14)->addHours(($i / 2) * 3);
                $game->local_goals = 0;
                $game->visitor_goals = 0;
                $game->status = 'scheduled';
                $game->notes = $nextStageLabel;
                $game->save();
            }
        });

        return $this->redirectToSection($tournamentId, 'sec-knockout', 'advance-round')
            ->with('success', "Ronda avanzada a {$nextEliminationName}.");
    }

    private function sortGroupsNaturally(Collection $grouped): Collection
    {
        return $grouped->sortKeysUsing(fn ($a, $b) => strnatcasecmp((string) $a, (string) $b));
    }

    private function resolveQualifiersForGroupSize(int $groupSize, int $configuredQualifiers): int
    {
        if ($groupSize <= 2) {
            return 1;
        }

        return max(1, min($groupSize - 1, $configuredQualifiers));
    }

    private function resolveRoundsForGroupSize(int $groupSize, bool $hasReturnLeg = false): int
    {
        if ($groupSize <= 2) {
            $singleLegRounds = 1;
        } elseif ($groupSize === 3) {
            $singleLegRounds = 2;
        } else {
            $singleLegRounds = 3;
        }

        return $hasReturnLeg ? $singleLegRounds * 2 : $singleLegRounds;
    }

    private function generateScheduleForGroup(array $teamIds, bool $hasReturnLeg = false): array
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $teamIds)));
        $count = count($uniqueIds);

        if ($count < 2) {
            return [];
        }

        if ($count === 2) {
            [$e0, $e1] = [$uniqueIds[0], $uniqueIds[1]];
            $rounds = [
                1 => [[$e0, $e1]],
            ];
            if ($hasReturnLeg) {
                $rounds[2] = [[$e1, $e0]];
            }
            return $rounds;
        }

        if ($count === 3) {
            [$e0, $e1, $e2] = [$uniqueIds[0], $uniqueIds[1], $uniqueIds[2]];
            $rounds = [
                1 => [[$e0, $e1]],
                2 => [[$e1, $e2]],
            ];
            if ($hasReturnLeg) {
                $rounds[3] = [[$e2, $e0]];
                $rounds[4] = [[$e1, $e0]];
            }
            return $rounds;
        }

        if ($count === 4) {
            return $this->generateFixedFourTeamSchedule($uniqueIds, $hasReturnLeg);
        }

        return $this->generateRoundRobinSchedule($uniqueIds, $hasReturnLeg);
    }

    private function nextEliminationNumber(int $tournamentId): int
    {
        $existingNames = DB::table('eliminations')
            ->where('tournament_id', $tournamentId)
            ->pluck('name');

        $maxNumber = 0;
        foreach ($existingNames as $name) {
            if (preg_match('/^Eliminatoria\s+(\d+)/i', trim((string) $name), $matches)) {
                $maxNumber = max($maxNumber, (int) $matches[1]);
            }
        }

        if ($maxNumber > 0) {
            return $maxNumber + 1;
        }

        return $existingNames->count() + 1;
    }

    private function formatEliminationName(int $number, string $stageLabel): string
    {
        return "Eliminatoria {$number} ({$stageLabel})";
    }

    private function extractStageLabel(string $elimName): string
    {
        $trimmed = trim($elimName);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/\(([^)]+)\)\s*$/u', $trimmed, $m)) {
            return trim($m[1]);
        }

        return $trimmed;
    }

    private function isGroupStageElimination(string $elimName): bool
    {
        $label = $this->extractStageLabel($elimName);
        return str_starts_with($label, 'Grupo ')
            || strcasecmp($label, self::GROUP_STAGE_LABEL) === 0
            || strcasecmp($elimName, self::GROUP_STAGE_LABEL) === 0;
    }

    private function resolveMatchGroupName(Game $match, array $matchdayMeta, array $teamGroupMap = []): ?string
    {
        $notes = (string) ($match->notes ?? '');
        if (preg_match('/^(Grupo [A-Z0-9]+)\b/i', $notes, $m)) {
            return 'Grupo ' . strtoupper(substr($m[1], 6));
        }

        $localGroup = $teamGroupMap[(int) $match->local_team_id] ?? null;
        $visitorGroup = $teamGroupMap[(int) $match->visitor_team_id] ?? null;

        if ($localGroup && $localGroup === $visitorGroup) {
            $elimName = (string) ($matchdayMeta[(int) $match->matchday_id]['elimination_name'] ?? '');
            if ($this->isGroupStageElimination($elimName) || $elimName === '') {
                return $localGroup;
            }
        }

        $elimName = (string) ($matchdayMeta[(int) $match->matchday_id]['elimination_name'] ?? '');
        $stageLabel = $this->extractStageLabel($elimName);
        if (str_starts_with($stageLabel, 'Grupo ')) {
            return $stageLabel;
        }

        return null;
    }

    private function syncMatchdayStatus(int $matchdayId): void
    {
        if (! Schema::hasTable('matchdays')) {
            return;
        }

        $matchdayGames = Game::query()->where('matchday_id', $matchdayId)->get();
        if ($matchdayGames->isEmpty()) {
            return;
        }

        $allFinished = $matchdayGames->every(fn ($g) => $g->status === 'finished');
        $anyFinished = $matchdayGames->contains(fn ($g) => $g->status === 'finished');

        $status = $allFinished ? 'finished' : ($anyFinished ? 'in_progress' : 'scheduled');

        DB::table('matchdays')
            ->where('id', $matchdayId)
            ->update([
                'status' => $status,
                'updated_at' => now(),
            ]);

        $eliminationId = DB::table('matchdays')->where('id', $matchdayId)->value('elimination_id');
        if ($eliminationId && Schema::hasTable('eliminations')) {
            $allElimMatchdays = DB::table('matchdays')->where('elimination_id', $eliminationId)->pluck('status');
            if ($allElimMatchdays->isNotEmpty()) {
                $elimStatus = $allElimMatchdays->every(fn ($s) => $s === 'finished')
                    ? 'finished'
                    : ($allElimMatchdays->contains(fn ($s) => $s === 'finished' || $s === 'in_progress') ? 'in_progress' : 'scheduled');

                DB::table('eliminations')
                    ->where('id', $eliminationId)
                    ->update([
                        'status' => $elimStatus,
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    private function clearKnockoutMatchesForTournament(int $tournamentId): void
    {
        $allElims = DB::table('eliminations')
            ->where('tournament_id', $tournamentId)
            ->get();

        $groupElimIds = $allElims
            ->filter(fn ($e) => $this->isGroupStageElimination((string) $e->name))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $groupMatchdayIds = ! empty($groupElimIds)
            ? DB::table('matchdays')
                ->whereIn('elimination_id', $groupElimIds)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $query = Game::query()->where('tournament_id', $tournamentId);

        if (! empty($groupMatchdayIds)) {
            $query->where(function ($q) use ($groupMatchdayIds) {
                $q->whereNull('matchday_id')
                    ->orWhereNotIn('matchday_id', $groupMatchdayIds);
            });
        } else {
            $query->whereNull('matchday_id');
        }

        $query->delete();

        $knockoutElimIds = $allElims
            ->reject(fn ($e) => $this->isGroupStageElimination((string) $e->name))
            ->pluck('id');

        if ($knockoutElimIds->isNotEmpty()) {
            DB::table('matchdays')->whereIn('elimination_id', $knockoutElimIds)->delete();
            DB::table('eliminations')->whereIn('id', $knockoutElimIds)->delete();
        }
    }

    private function generateFixedFourTeamSchedule(array $teamIds, bool $hasReturnLeg = false): array
    {
        $t = array_values($teamIds);
        if (count($t) < 4) {
            return [];
        }

        [$e0, $e1, $e2, $e3] = [$t[0], $t[1], $t[2], $t[3]];

        $rounds = [
            1 => [
                [$e0, $e3],
                [$e1, $e2],
            ],
            2 => [
                [$e0, $e2],
                [$e3, $e1],
            ],
            3 => [
                [$e0, $e1],
                [$e2, $e3],
            ],
        ];

        if ($hasReturnLeg) {
            $rounds[4] = [
                [$e3, $e0],
                [$e2, $e1],
            ];
            $rounds[5] = [
                [$e2, $e0],
                [$e1, $e3],
            ];
            $rounds[6] = [
                [$e1, $e0],
                [$e3, $e2],
            ];
        }

        return $rounds;
    }

    private function generateRoundRobinSchedule(array $teamIds, bool $hasReturnLeg = false): array
    {
        $list = array_values($teamIds);
        $count = count($list);
        if ($count < 2) {
            return [];
        }

        if ($count % 2 !== 0) {
            $list[] = null;
            $count++;
        }

        $roundsCount = $count - 1;
        $half = $count / 2;
        $arr = $list;
        $rounds = [];

        for ($r = 0; $r < $roundsCount; $r++) {
            $roundNumber = $r + 1;
            $rounds[$roundNumber] = [];

            for ($i = 0; $i < $half; $i++) {
                $t1 = $arr[$i];
                $t2 = $arr[$count - 1 - $i];
                if ($t1 && $t2) {
                    $rounds[$roundNumber][] = [$t1, $t2];
                    if ($hasReturnLeg) {
                        $rounds[$roundNumber + $roundsCount][] = [$t2, $t1];
                    }
                }
            }

            $arr = [$arr[0], $arr[$count - 1], ...array_slice($arr, 1, -1)];
        }

        ksort($rounds);

        return $rounds;
    }

    private function resolveRoundNumber(Game $match, array $matchdayMeta, int $maxRound = 6): int
    {
        $meta = $matchdayMeta[(int) $match->matchday_id] ?? null;
        if ($meta && isset($meta['normalized_round']) && (int) $meta['normalized_round'] > 0) {
            return min($maxRound, (int) $meta['normalized_round']);
        }

        $order = (int) ($meta['matchday_order'] ?? 0);
        if ($order >= 1 && $order <= $maxRound) {
            return $order;
        }

        $name = (string) ($meta['matchday_name'] ?? '');
        if (preg_match('/(\d+)/', $name, $m)) {
            $num = (int) $m[1];
            if ($num >= 1 && $num <= $maxRound) {
                return $num;
            }
        }

        return 1;
    }

    private function computePerMatchdayTables(
        array $teamIds,
        Collection $teamsById,
        Collection $groupMatches,
        array $matchdayMeta,
        array $fairPlayCards,
        int $qualifiersPerGroup = 2,
        int $maxRounds = 3,
        bool $hasReturnLeg = false
    ): array {
        $tables = [];

        for ($round = 1; $round <= $maxRounds; $round++) {
            $roundMatches = $groupMatches->filter(
                fn ($m) => $this->resolveRoundNumber($m, $matchdayMeta, $maxRounds) === $round
            )->values();

            $cumulativeUpToRound = $groupMatches->filter(
                fn ($m) => $this->resolveRoundNumber($m, $matchdayMeta, $maxRounds) <= $round
            )->values();

            $evaluatedStandings = $this->computeGroupStandings(
                $teamIds,
                $teamsById,
                $cumulativeUpToRound,
                $matchdayMeta,
                $fairPlayCards,
                $round,
                $qualifiersPerGroup,
                $maxRounds,
                $hasReturnLeg
            );
            $statusMap = collect($evaluatedStandings)->keyBy('team_id');

            $roundStats = [];
            foreach ($teamIds as $id) {
                $eval = $statusMap->get($id);
                $roundStats[$id] = [
                    'team_id' => $id,
                    'name' => $teamsById->get($id)?->name ?? "Equipo {$id}",
                    'played' => 0,
                    'goals_for' => 0,
                    'goals_against' => 0,
                    'goal_difference' => 0,
                    'points' => 0,
                    'cumulative_points' => $eval['points'] ?? 0,
                    'status' => $eval['status'] ?? 'active',
                    'status_matchday' => $eval['status_matchday'] ?? null,
                ];
            }

            foreach ($roundMatches as $m) {
                if ($m->status !== 'finished') {
                    continue;
                }
                $l = (int) $m->local_team_id;
                $v = (int) $m->visitor_team_id;
                if (! isset($roundStats[$l]) || ! isset($roundStats[$v])) {
                    continue;
                }

                $roundStats[$l]['played']++;
                $roundStats[$v]['played']++;
                $roundStats[$l]['goals_for'] += (int) $m->local_goals;
                $roundStats[$l]['goals_against'] += (int) $m->visitor_goals;
                $roundStats[$v]['goals_for'] += (int) $m->visitor_goals;
                $roundStats[$v]['goals_against'] += (int) $m->local_goals;

                if ($m->local_goals > $m->visitor_goals) {
                    $roundStats[$l]['points'] += 3;
                } elseif ($m->visitor_goals > $m->local_goals) {
                    $roundStats[$v]['points'] += 3;
                } else {
                    $roundStats[$l]['points'] += 1;
                    $roundStats[$v]['points'] += 1;
                }
            }

            foreach ($roundStats as $id => $r) {
                $roundStats[$id]['goal_difference'] = $r['goals_for'] - $r['goals_against'];
            }

            $rows = array_values($roundStats);
            usort($rows, function ($a, $b) {
                if ($b['points'] !== $a['points']) {
                    return $b['points'] <=> $a['points'];
                }
                if ($b['goal_difference'] !== $a['goal_difference']) {
                    return $b['goal_difference'] <=> $a['goal_difference'];
                }
                if ($b['goals_for'] !== $a['goals_for']) {
                    return $b['goals_for'] <=> $a['goals_for'];
                }
                return strcmp($a['name'], $b['name']);
            });

            $tables[$round] = [
                'round' => $round,
                'label' => "Jornada {$round}",
                'finished_matches' => $roundMatches->where('status', 'finished')->count(),
                'total_matches' => $roundMatches->count(),
                'rows' => $rows,
            ];
        }

        return $tables;
    }

    private function computeGroupStandings(
        array $teamIds,
        Collection $teamsById,
        Collection $groupMatches,
        array $matchdayMeta,
        array $fairPlayCards,
        ?int $forcedMatchday = null,
        int $qualifiersPerGroup = 2,
        int $maxRounds = 3,
        bool $hasReturnLeg = false
    ): array {
        $legsMultiplier = $hasReturnLeg ? 2 : 1;
        $totalMatchesPerTeam = max(0, count($teamIds) - 1) * $legsMultiplier;
        $rows = [];

        foreach ($teamIds as $id) {
            $rows[$id] = [
                'team_id' => $id,
                'name' => $teamsById->get($id)?->name ?? "Equipo {$id}",
                'played' => 0,
                'won' => 0,
                'drawn' => 0,
                'lost' => 0,
                'goals_for' => 0,
                'goals_against' => 0,
                'goal_difference' => 0,
                'points' => 0,
                'max_points' => $totalMatchesPerTeam * 3,
                'fair_play_points' => $fairPlayCards[$id] ?? 0,
                'status' => 'active',
                'status_matchday' => null,
            ];
        }

        $finishedMatches = $groupMatches->filter(fn ($m) => $m->status === 'finished')->values();

        foreach ($finishedMatches as $m) {
            $l = (int) $m->local_team_id;
            $v = (int) $m->visitor_team_id;
            if (! isset($rows[$l]) || ! isset($rows[$v])) {
                continue;
            }

            $rows[$l]['played']++;
            $rows[$v]['played']++;
            $rows[$l]['goals_for'] += (int) $m->local_goals;
            $rows[$l]['goals_against'] += (int) $m->visitor_goals;
            $rows[$v]['goals_for'] += (int) $m->visitor_goals;
            $rows[$v]['goals_against'] += (int) $m->local_goals;

            if ($m->local_goals > $m->visitor_goals) {
                $rows[$l]['won']++;
                $rows[$l]['points'] += 3;
                $rows[$v]['lost']++;
            } elseif ($m->visitor_goals > $m->local_goals) {
                $rows[$v]['won']++;
                $rows[$v]['points'] += 3;
                $rows[$l]['lost']++;
            } else {
                $rows[$l]['drawn']++;
                $rows[$v]['drawn']++;
                $rows[$l]['points'] += 1;
                $rows[$v]['points'] += 1;
            }
        }

        foreach ($rows as $id => $r) {
            $rows[$id]['goal_difference'] = $r['goals_for'] - $r['goals_against'];
            $remaining = max(0, $totalMatchesPerTeam - $r['played']);
            $rows[$id]['max_points'] = $r['points'] + ($remaining * 3);
        }

        $sorted = array_values($rows);
        usort($sorted, function ($a, $b) use ($finishedMatches) {
            if ($b['points'] !== $a['points']) {
                return $b['points'] <=> $a['points'];
            }
            if ($b['goal_difference'] !== $a['goal_difference']) {
                return $b['goal_difference'] <=> $a['goal_difference'];
            }
            if ($b['goals_for'] !== $a['goals_for']) {
                return $b['goals_for'] <=> $a['goals_for'];
            }
            $h2h = $this->headToHeadCompare($a['team_id'], $b['team_id'], $finishedMatches);
            if ($h2h !== 0) {
                return $h2h;
            }
            if ($a['fair_play_points'] !== $b['fair_play_points']) {
                return $a['fair_play_points'] <=> $b['fair_play_points'];
            }
            return strcmp($a['name'], $b['name']);
        });

        $lastFinishedOrder = $forcedMatchday ?? ($finishedMatches
            ->map(fn ($m) => $this->resolveRoundNumber($m, $matchdayMeta, $maxRounds))
            ->max() ?: null);

        if (count($sorted) > $qualifiersPerGroup && $lastFinishedOrder !== null && $finishedMatches->isNotEmpty()) {
            $cutoffQualifiedPoints = $sorted[$qualifiersPerGroup - 1]['points'];
            $firstNonQualifiedMaxPoints = $sorted[$qualifiersPerGroup]['max_points'];

            foreach ($sorted as $idx => &$teamRow) {
                if ($teamRow['points'] > $firstNonQualifiedMaxPoints || ($idx < $qualifiersPerGroup && $teamRow['played'] === $totalMatchesPerTeam)) {
                    $teamRow['status'] = 'qualified';
                    $teamRow['status_matchday'] = $lastFinishedOrder;
                } elseif ($teamRow['max_points'] < $cutoffQualifiedPoints || ($idx >= $qualifiersPerGroup && $teamRow['played'] === $totalMatchesPerTeam)) {
                    $teamRow['status'] = 'eliminated';
                    $teamRow['status_matchday'] = $lastFinishedOrder;
                }
            }
            unset($teamRow);
        }

        return $sorted;
    }

    private function headToHeadCompare(int $teamA, int $teamB, Collection $finishedMatches): int
    {
        $ptsA = 0;
        $ptsB = 0;

        foreach ($finishedMatches as $m) {
            $l = (int) $m->local_team_id;
            $v = (int) $m->visitor_team_id;
            if (! (($l === $teamA && $v === $teamB) || ($l === $teamB && $v === $teamA))) {
                continue;
            }

            if ($m->local_goals > $m->visitor_goals) {
                if ($l === $teamA) {
                    $ptsA += 3;
                } else {
                    $ptsB += 3;
                }
            } elseif ($m->visitor_goals > $m->local_goals) {
                if ($v === $teamA) {
                    $ptsA += 3;
                } else {
                    $ptsB += 3;
                }
            } else {
                $ptsA += 1;
                $ptsB += 1;
            }
        }

        return $ptsB <=> $ptsA;
    }

    private function loadFairPlayCards(int $tournamentId): array
    {
        $gamesTable = Schema::hasTable('games')
            ? 'games'
            : (Schema::hasTable('matches') ? 'matches' : null);

        if (
            ! $gamesTable
            || ! Schema::hasTable('referee_cards')
            || ! Schema::hasTable('referee_card_players')
            || ! Schema::hasTable('team_players')
            || ! Schema::hasColumns('referee_card_players', ['yellow_cards', 'red_cards'])
        ) {
            return [];
        }

        $rows = DB::table('referee_card_players')
            ->join('referee_cards', 'referee_card_players.referee_card_id', '=', 'referee_cards.id')
            ->join($gamesTable, 'referee_cards.match_id', '=', "{$gamesTable}.id")
            ->join('team_players', 'referee_card_players.player_id', '=', 'team_players.player_id')
            ->where("{$gamesTable}.tournament_id", $tournamentId)
            ->selectRaw('team_players.team_id, SUM(COALESCE(referee_card_players.yellow_cards, 0) + (COALESCE(referee_card_players.red_cards, 0) * 3)) as card_score')
            ->groupBy('team_players.team_id')
            ->get();

        $scores = [];
        foreach ($rows as $row) {
            $scores[(int) $row->team_id] = (int) $row->card_score;
        }

        return $scores;
    }

    public function recalculateGroupPoints(int $tournamentId): void
    {
        $pivotRows = DB::table('tournament_teams')
            ->where('tournament_id', $tournamentId)
            ->get();

        if ($pivotRows->isEmpty()) {
            return;
        }

        $pointsByTeam = [];
        foreach ($pivotRows as $row) {
            $pointsByTeam[(int) $row->team_id] = 0;
        }

        $teamGroupMap = $pivotRows
            ->whereNotNull('group_name')
            ->pluck('group_name', 'team_id')
            ->map(fn ($g) => (string) $g)
            ->all();

        $matchdayMeta = $this->loadMatchdayMetadata($tournamentId);
        $finishedGroupMatches = Game::query()
            ->where('tournament_id', $tournamentId)
            ->where('status', 'finished')
            ->get()
            ->filter(fn ($match) => $this->resolveMatchGroupName($match, $matchdayMeta, $teamGroupMap) !== null);

        foreach ($finishedGroupMatches as $match) {
            $localId = (int) $match->local_team_id;
            $visitorId = (int) $match->visitor_team_id;
            if (! isset($pointsByTeam[$localId]) || ! isset($pointsByTeam[$visitorId])) {
                continue;
            }

            if ($match->local_goals > $match->visitor_goals) {
                $pointsByTeam[$localId] += 3;
            } elseif ($match->visitor_goals > $match->local_goals) {
                $pointsByTeam[$visitorId] += 3;
            } else {
                $pointsByTeam[$localId] += 1;
                $pointsByTeam[$visitorId] += 1;
            }
        }

        foreach ($pointsByTeam as $teamId => $pts) {
            DB::table('tournament_teams')
                ->where('tournament_id', $tournamentId)
                ->where('team_id', $teamId)
                ->update([
                    'points' => $pts,
                    'updated_at' => now(),
                ]);
        }
    }

    private function loadMatchdayMetadata(int $tournamentId): array
    {
        if (! Schema::hasTable('eliminations') || ! Schema::hasTable('matchdays')) {
            return [];
        }

        $rows = DB::table('matchdays')
            ->join('eliminations', 'matchdays.elimination_id', '=', 'eliminations.id')
            ->where('eliminations.tournament_id', $tournamentId)
            ->orderBy('eliminations.order')
            ->orderBy('eliminations.id')
            ->orderBy('matchdays.order')
            ->orderBy('matchdays.id')
            ->select([
                'eliminations.id as elimination_id',
                'eliminations.name as elimination_name',
                'eliminations.order as elimination_order',
                'matchdays.id as matchday_id',
                'matchdays.name as matchday_name',
                'matchdays.date as matchday_date',
                'matchdays.order as matchday_order',
            ])
            ->get();

        $roundCounterByElim = [];
        $meta = [];

        foreach ($rows as $row) {
            $elimId = (int) $row->elimination_id;
            $elimName = (string) $row->elimination_name;
            $roundCounterByElim[$elimId] = ($roundCounterByElim[$elimId] ?? 0) + 1;
            $seqRound = $roundCounterByElim[$elimId];

            $isGroup = $this->isGroupStageElimination($elimName);
            $normalizedRound = $isGroup
                ? min(6, max(1, (int) ($row->matchday_order ?: $seqRound)))
                : $seqRound;

            $meta[(int) $row->matchday_id] = [
                'elimination_id' => $elimId,
                'elimination_name' => $elimName,
                'elimination_order' => (int) $row->elimination_order,
                'matchday_id' => (int) $row->matchday_id,
                'matchday_name' => $isGroup
                    ? "Jornada {$normalizedRound}"
                    : (string) $row->matchday_name,
                'matchday_date' => (string) $row->matchday_date,
                'matchday_order' => (int) $row->matchday_order,
                'normalized_round' => $normalizedRound,
            ];
        }

        return $meta;
    }

    private function buildEliminationTree(
        int $tournamentId,
        Collection $matches,
        bool $hasChampion,
        array $matchdayMeta = []
    ): Collection {
        if (! Schema::hasTable('eliminations') || ! Schema::hasTable('matchdays')) {
            return collect();
        }

        $eliminations = DB::table('eliminations')
            ->where('tournament_id', $tournamentId)
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        $matchdaysByElim = DB::table('matchdays')
            ->join('eliminations', 'matchdays.elimination_id', '=', 'eliminations.id')
            ->where('eliminations.tournament_id', $tournamentId)
            ->orderBy('matchdays.order')
            ->orderBy('matchdays.id')
            ->select([
                'matchdays.id',
                'matchdays.elimination_id',
                'matchdays.name',
                'matchdays.date',
                'matchdays.order',
                'matchdays.status',
            ])
            ->get()
            ->groupBy('elimination_id');

        $matchesByMatchday = $matches->groupBy('matchday_id');
        $stageNumber = 1;

        return $eliminations->map(function ($elim) use ($matchdaysByElim, $matchesByMatchday, $hasChampion, &$stageNumber, $matchdayMeta) {
            $elimId = (int) $elim->id;
            $elimName = (string) $elim->name;
            $currentStage = $stageNumber++;
            $isGroup = $this->isGroupStageElimination($elimName);

            $days = ($matchdaysByElim->get($elimId) ?? collect())
                ->values()
                ->map(function ($day, $idx) use ($matchesByMatchday, $hasChampion, $matchdayMeta, $isGroup) {
                    $dayMatches = ($matchesByMatchday->get((int) $day->id) ?? collect())->map(function ($m) use ($hasChampion) {
                        $m->setAttribute('is_locked', $m->status === 'finished' || $hasChampion);
                        return $m;
                    })->values();

                    $metaRound = $matchdayMeta[(int) $day->id]['normalized_round'] ?? ($idx + 1);
                    $dayName = $isGroup ? "Jornada {$metaRound}" : (string) $day->name;

                    return [
                        'id' => (int) $day->id,
                        'name' => $dayName,
                        'date' => (string) $day->date,
                        'status' => (string) $day->status,
                        'matches' => $dayMatches,
                    ];
                })->values();

            $totalMatches = $days->sum(fn ($d) => $d['matches']->count());

            return [
                'id' => $elimId,
                'stage_number' => $currentStage,
                'name' => $elimName,
                'title' => $elimName,
                'status' => (string) $elim->status,
                'matchdays' => $days,
                'total_matches' => $totalMatches,
            ];
        })->values();
    }

    private function firstOrCreateElimination(int $tournamentId, string $name, int $order): int
    {
        $existing = DB::table('eliminations')
            ->where('tournament_id', $tournamentId)
            ->where('name', $name)
            ->value('id');

        if ($existing) {
            return (int) $existing;
        }

        $now = now();
        return (int) DB::table('eliminations')->insertGetId([
            'tournament_id' => $tournamentId,
            'name' => $name,
            'start_date' => $now->toDateString(),
            'end_date' => null,
            'order' => $order,
            'status' => 'scheduled',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function createFreshMatchday(int $eliminationId, string $name, string $date, int $order): int
    {
        $now = now();

        return (int) DB::table('matchdays')->insertGetId([
            'elimination_id' => $eliminationId,
            'name' => $name,
            'date' => $date,
            'order' => $order,
            'status' => 'scheduled',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function firstOrCreateMatchday(int $eliminationId, string $name, string $date, int $order): int
    {
        $existing = DB::table('matchdays')
            ->where('elimination_id', $eliminationId)
            ->where('name', $name)
            ->value('id');

        if ($existing) {
            DB::table('matchdays')
                ->where('id', (int) $existing)
                ->update([
                    'order' => $order,
                    'updated_at' => now(),
                ]);

            return (int) $existing;
        }

        return $this->createFreshMatchday($eliminationId, $name, $date, $order);
    }

    private function resolveDefaultFieldId(int $tournamentId): ?int
    {
        if (Schema::hasTable('tournament_fields')) {
            $assigned = DB::table('tournament_fields')
                ->where('tournament_id', $tournamentId)
                ->orderBy('id')
                ->value('field_id');

            if ($assigned) {
                return (int) $assigned;
            }
        }

        $fallback = DB::table('fields')->orderBy('id')->value('id');
        return $fallback ? (int) $fallback : null;
    }

    private function redirectToSection(int $tournamentId, string $sectionId, ?string $actionKey = null)
    {
        $redirect = redirect()
            ->route('tournaments.groups-knockout', ['tournament_id' => $tournamentId])
            ->with('gk_target_section', $sectionId);

        if ($actionKey !== null) {
            $redirect->with('gk_last_action', $actionKey);
        }

        return $redirect;
    }
}