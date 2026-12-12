<?php

namespace App\Http\Controllers;

use App\Models\Elimination;
use App\Models\Field;
use App\Models\Game;
use App\Models\Matchday;
use App\Models\Team;
use App\Models\Tournament;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MatchController extends Controller
{
    public function index(Request $request)
    {
        $search = mb_substr(trim((string) $request->get('q', '')), 0, 100);
        $tournamentId = (int) $request->get('tournament_id', 0);
        $eliminationId = (int) $request->get('elimination_id', 0);
        $matchdayId = (int) $request->get('matchday_id', 0);
        $status = (string) $request->get('status', '');

        if (! array_key_exists($status, Game::STATUSES)) {
            $status = '';
        }

        $games = Game::query()
            ->select('matches.*')
            ->selectSub(
                DB::table('matchdays AS j')
                    ->join('eliminations AS e', 'e.id', '=', 'j.elimination_id')
                    ->whereColumn('j.id', 'matches.matchday_id')
                    ->select('e.order'),
                'elimination_order'
            )
            ->with(['tournament', 'localTeam', 'visitorTeam', 'field', 'matchdayRecord.elimination'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(function ($query) use ($like) {
                    $query->whereHas('localTeam', fn ($query) => $query->where('name', 'like', $like))
                        ->orWhereHas('visitorTeam', fn ($query) => $query->where('name', 'like', $like))
                        ->orWhereHas('tournament', fn ($query) => $query->where('name', 'like', $like))
                        ->orWhereHas('field', fn ($query) => $query->where('name', 'like', $like))
                        ->orWhereHas('matchdayRecord', fn ($query) => $query->where('name', 'like', $like))
                        ->orWhereHas('matchdayRecord.elimination', fn ($query) => $query->where('name', 'like', $like))
                        ->orWhere('date_time', 'like', $like);
                });
            })
            ->when($tournamentId > 0, fn ($query) => $query->where('tournament_id', $tournamentId))
            ->when($eliminationId > 0, fn ($query) => $query->whereHas(
                'matchdayRecord',
                fn ($query) => $query->where('elimination_id', $eliminationId)
            ))
            ->when($matchdayId > 0, fn ($query) => $query->where('matchday_id', $matchdayId))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderByDesc('date_time')
            ->orderByDesc('id')
            ->get();

        $groups = $games->groupBy(function (Game $game) {
            if ($game->tournament?->isQuadrangular() || $game->tournament?->isGoldCup()) {
                return 'tournament-'.$game->tournament_id;
            }

            return 'match-'.$game->id;
        })->values();

        $page = \Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();

        $pageGroups = $groups->forPage($page, 8);

        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $pageGroups,
            $groups->count(),
            8,
            $page,
            ['path' => $request->url()]
        );

        $paginator->withQueryString();

        $games = $pageGroups->flatMap(function ($group) {
            return $group->sortBy([
                ['elimination_order', 'asc'],
                ['matchday', 'asc'],
                ['date_time', 'asc'],
                ['id', 'asc'],
            ])->values();
        });

        return view('matches.index', [
            'games' => $games,
            'paginator' => $paginator,
            'search' => $search,
            'tournamentId' => $tournamentId,
            'eliminationId' => $eliminationId,
            'matchdayId' => $matchdayId,
            'status' => $status,
            'tournaments' => Tournament::query()->orderBy('name')->get(),
            'eliminations' => Elimination::query()
                ->with('tournament')
                ->orderBy('tournament_id')
                ->orderBy('order')
                ->orderBy('name')
                ->get(),
            'matchdays' => Matchday::query()
                ->with('elimination.tournament')
                ->orderBy('elimination_id')
                ->orderBy('order')
                ->orderBy('date')
                ->get(),
            'statuses' => Game::STATUSES,
        ]);
    }

    public function create()
    {
        return view('matches.create', [
            'game' => new Game([
                'date_time' => now()->addDay(),
                'status' => 'scheduled',
            ]),
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedData($request);

        DB::transaction(fn () => Game::query()->create($this->resolveNames($data)));

        return redirect()
            ->route('matches.index')
            ->with('status', 'Partido creado.');
    }

    public function edit(Game $game)
    {
        $game->loadMissing(['tournament', 'matchdayRecord.elimination']);

        $quadrangularStage = $game->tournament?->isQuadrangular()
            ? DB::table('matchdays AS j')
                ->join('eliminations AS e', 'e.id', '=', 'j.elimination_id')
                ->where('j.id', $game->matchday_id)
                ->value('e.order')
            : null;

        $goldCupStageLabel = null;
        if ($game->tournament?->isGoldCup() && $game->matchdayRecord) {
            $elimName = $game->matchdayRecord->elimination?->name;
            $mdName = $game->matchdayRecord->name;
            $goldCupStageLabel = $elimName && $elimName !== $mdName
                ? "{$elimName} · {$mdName}"
                : ($mdName ?: $elimName);
        }

        return view('matches.edit', [
            'game' => $game,
            'quadrangularStage' => $quadrangularStage,
            'goldCupStageLabel' => $goldCupStageLabel,
            ...$this->formOptions($game),
        ]);
    }

    public function update(Request $request, Game $game)
    {
        $data = $this->validatedData($request, $game);

        DB::transaction(function () use ($data, $game) {
            $tournament = $game->tournament()->lockForUpdate()->firstOrFail();

            if ($tournament->isGoldCup()) {
                $this->handleGoldCupMatchUpdate($tournament, $game, $data);
                return;
            }

            $semifinalMatchdayId = DB::table('matchdays')
                ->join('eliminations', 'eliminations.id', '=', 'matchdays.elimination_id')
                ->where('eliminations.tournament_id', $tournament->id)
                ->where('eliminations.name', 'Semifinales')
                ->where('matchdays.name', 'Jornada de semifinales')
                ->value('matchdays.id');

            $isSemifinal = $tournament->isQuadrangular()
                && $semifinalMatchdayId !== null
                && (int) $game->matchday_id === (int) $semifinalMatchdayId;

            $isFinal = $tournament->isQuadrangular()
                && $tournament->quadrangularFinal()
                    ->whereKey($game->getKey())
                    ->exists();

            if ($isSemifinal || $isFinal) {
                if ($isSemifinal && $game->status === 'scheduled') {
                    foreach (['local', 'visitor'] as $side) {
                        $teamColumn = $side . '_team_id';
                        $nameField = $side . '_team_name';

                        if ($game->{$teamColumn} !== null) {
                            continue;
                        }

                        $team = Team::query()
                            ->availableForMatch()
                            ->where('name', $data[$nameField])
                            ->first();

                        if (! $team || $tournament->teams()->whereKey($team->id)->exists()) {
                            throw ValidationException::withMessages([
                                $nameField => 'Selecciona un equipo disponible que aún no esté inscrito en este cuadrangular.',
                            ]);
                        }

                        $game->{$teamColumn} = $team->id;
                        $tournament->teams()->syncWithoutDetaching([$team->id]);
                    }
                }

                if (in_array($data['status'], ['in_progress', 'finished'], true)
                    && ($game->local_team_id === null || $game->visitor_team_id === null)) {
                    throw ValidationException::withMessages([
                        'status' => 'Asigna ambos equipos antes de iniciar o finalizar el partido.',
                    ]);
                }

                if ($data['status'] === 'finished'
                    && (int) $data['local_goals'] === (int) $data['visitor_goals']) {
                    throw ValidationException::withMessages([
                        'local_goals' => $isFinal
                            ? 'La final debe tener un ganador para quedar finalizada.'
                            : 'La semifinal debe tener un ganador para quedar finalizada.',
                    ]);
                }

                if ($isSemifinal) {
                    $final = $tournament->quadrangularFinal()->first();

                    if ($final && in_array($final->status, ['in_progress', 'finished'], true)) {
                        $currentWinner = $game->local_goals <=> $game->visitor_goals;
                        $submittedWinner = (int) $data['local_goals'] <=> (int) $data['visitor_goals'];

                        if ($data['status'] !== 'finished' || $submittedWinner !== $currentWinner) {
                            throw ValidationException::withMessages([
                                'local_goals' => 'La final ya comenzó o terminó. El ganador de la semifinal debe conservarse.',
                            ]);
                        }
                    }
                }

                $game->update(array_intersect_key($data, array_flip([
                    'local_goals',
                    'visitor_goals',
                    'status',
                    'notes',
                ])));

                if ($isSemifinal) {
                    $this->createQuadrangularFinal($tournament, (int) $semifinalMatchdayId);
                }

                return;
            }

            $game->update($this->resolveNames($data, $game));
        });

        return redirect()
            ->route('matches.index')
            ->with('status', 'Partido actualizado.');
    }

    /**
     * Flujo secuencial de Copa Oro:
     * - < 10 equipos: Fase de Grupos (J1..J4) -> Semifinales -> Gran Final
     * - >= 10 equipos: Fase de Grupos (J1..J4) -> Cuartos de Final -> Semifinales -> Gran Final
     */
    private function handleGoldCupMatchUpdate(Tournament $tournament, Game $game, array $data): void
    {
        $game->loadMissing('matchdayRecord.elimination');
        $elimination = $game->matchdayRecord?->elimination;
        $elimOrder = (int) ($elimination?->order ?? 1);
        $currentMatchdayNum = (int) ($game->matchday ?? 1);

        // 1. Bloquear avance fuera de orden entre jornadas o rondas
        if (in_array($data['status'], ['in_progress', 'finished'], true) && $currentMatchdayNum > 1) {
            $pendingPrevious = Game::query()
                ->where('tournament_id', $tournament->id)
                ->where('matchday', '<', $currentMatchdayNum)
                ->whereNotIn('status', ['finished', 'cancelled'])
                ->exists();

            if ($pendingPrevious) {
                throw ValidationException::withMessages([
                    'status' => 'No puedes iniciar ni finalizar este partido porque aún hay encuentros pendientes de la jornada o ronda anterior (Jornada ' . ($currentMatchdayNum - 1) . ').',
                ]);
            }
        }

        // 2. En fases eliminatorias (order >= 2), no se permiten empates al finalizar
        if ($elimOrder >= 2 && $data['status'] === 'finished' && (int) $data['local_goals'] === (int) $data['visitor_goals']) {
            throw ValidationException::withMessages([
                'local_goals' => 'En fase de eliminación directa debe haber un ganador (no puede finalizar empatado).',
            ]);
        }

        // 3. Proteger resultados si la ronda siguiente ya inició o terminó
        $nextEliminationStarted = Game::query()
            ->join('matchdays', 'matchdays.id', '=', 'matches.matchday_id')
            ->join('eliminations', 'eliminations.id', '=', 'matchdays.elimination_id')
            ->where('matches.tournament_id', $tournament->id)
            ->where('eliminations.order', '>', $elimOrder)
            ->whereIn('matches.status', ['in_progress', 'finished'])
            ->exists();

        if ($nextEliminationStarted) {
            throw ValidationException::withMessages([
                'status' => 'La siguiente ronda eliminatoria ya comenzó o terminó; no se pueden modificar resultados previos.',
            ]);
        }

        $resolved = $this->resolveNames($data, $game);

        $game->update([
            'field_id'      => $resolved['field_id'],
            'date_time'     => $resolved['date_time'],
            'local_goals'   => $resolved['local_goals'],
            'visitor_goals' => $resolved['visitor_goals'],
            'status'        => $resolved['status'],
            'notes'         => $resolved['notes'],
        ]);

        if ($game->matchday_id) {
            $this->syncMatchdayAndEliminationStatuses($tournament->id, (int) $game->matchday_id, $elimination?->id);
        }

        $maxElimOrder = (int) DB::table('eliminations')
            ->where('tournament_id', $tournament->id)
            ->max('order');

        if ($elimOrder === 1) {
            $this->recalculateGoldCupGroupPoints($tournament->id);
            $this->advanceGoldCupFromGroupStage($tournament);
        } elseif ($elimOrder < $maxElimOrder) {
            $nextElim = DB::table('eliminations')
                ->where('tournament_id', $tournament->id)
                ->where('order', $elimOrder + 1)
                ->first();

            if ($nextElim) {
                $this->advanceGoldCupKnockoutRound(
                    $tournament,
                    $elimOrder,
                    (int) $nextElim->order,
                    (string) $nextElim->name,
                    $currentMatchdayNum + 1
                );
            }
        } elseif ($elimOrder === $maxElimOrder && $resolved['status'] === 'finished') {
            $tournament->update(['status' => 'finished']);
        }
    }

    private function syncMatchdayAndEliminationStatuses(int $tournamentId, int $matchdayId, ?int $eliminationId): void
    {
        $mdGames = Game::query()->where('matchday_id', $matchdayId)->get(['status']);
        if ($mdGames->isNotEmpty()) {
            $allFinished = $mdGames->every(fn ($g) => in_array($g->status, ['finished', 'cancelled'], true));
            $anyActive = $mdGames->contains(fn ($g) => in_array($g->status, ['in_progress', 'finished'], true));

            $mdStatus = $allFinished ? 'finished' : ($anyActive ? 'in_progress' : 'scheduled');
            DB::table('matchdays')->where('id', $matchdayId)->update(['status' => $mdStatus, 'updated_at' => now()]);
        }

        if ($eliminationId) {
            $elimGames = Game::query()
                ->join('matchdays', 'matchdays.id', '=', 'matches.matchday_id')
                ->where('matchdays.elimination_id', $eliminationId)
                ->get(['matches.status']);

            if ($elimGames->isNotEmpty()) {
                $allFinished = $elimGames->every(fn ($g) => in_array($g->status, ['finished', 'cancelled'], true));
                $anyActive = $elimGames->contains(fn ($g) => in_array($g->status, ['in_progress', 'finished'], true));

                $elimStatus = $allFinished ? 'finished' : ($anyActive ? 'in_progress' : 'scheduled');
                DB::table('eliminations')->where('id', $eliminationId)->update(['status' => $elimStatus, 'updated_at' => now()]);
            }
        }
    }

    private function recalculateGoldCupGroupPoints(int $tournamentId): void
    {
        $teamIds = DB::table('tournament_teams')
            ->where('tournament_id', $tournamentId)
            ->pluck('team_id');

        $pointsMap = [];
        foreach ($teamIds as $tid) {
            $pointsMap[(int) $tid] = 0;
        }

        $groupGames = Game::query()
            ->join('matchdays', 'matchdays.id', '=', 'matches.matchday_id')
            ->join('eliminations', 'eliminations.id', '=', 'matchdays.elimination_id')
            ->where('matches.tournament_id', $tournamentId)
            ->where('eliminations.order', 1)
            ->where('matches.status', 'finished')
            ->get(['matches.local_team_id', 'matches.visitor_team_id', 'matches.local_goals', 'matches.visitor_goals']);

        foreach ($groupGames as $g) {
            $local = (int) $g->local_team_id;
            $visitor = (int) $g->visitor_team_id;
            if ($g->local_goals > $g->visitor_goals) {
                $pointsMap[$local] = ($pointsMap[$local] ?? 0) + 3;
            } elseif ($g->visitor_goals > $g->local_goals) {
                $pointsMap[$visitor] = ($pointsMap[$visitor] ?? 0) + 3;
            } else {
                $pointsMap[$local] = ($pointsMap[$local] ?? 0) + 1;
                $pointsMap[$visitor] = ($pointsMap[$visitor] ?? 0) + 1;
            }
        }

        foreach ($pointsMap as $teamId => $pts) {
            DB::table('tournament_teams')
                ->where('tournament_id', $tournamentId)
                ->where('team_id', $teamId)
                ->update(['points' => $pts, 'updated_at' => now()]);
        }
    }

    private function advanceGoldCupFromGroupStage(Tournament $tournament): void
    {
        $groupStageId = DB::table('eliminations')
            ->where('tournament_id', $tournament->id)
            ->where('order', 1)
            ->value('id');

        if (! $groupStageId) {
            return;
        }

        $pendingGroupGames = Game::query()
            ->join('matchdays', 'matchdays.id', '=', 'matches.matchday_id')
            ->where('matchdays.elimination_id', $groupStageId)
            ->whereNotIn('matches.status', ['finished', 'cancelled'])
            ->exists();

        if ($pendingGroupGames) {
            return;
        }

        $firstKnockoutMd = DB::table('matchdays')
            ->join('eliminations', 'eliminations.id', '=', 'matchdays.elimination_id')
            ->where('eliminations.tournament_id', $tournament->id)
            ->where('eliminations.order', 2)
            ->select('matchdays.id', 'matchdays.date', 'eliminations.name AS stage_name')
            ->first();

        if (! $firstKnockoutMd) {
            return;
        }

        $nextLocked = Game::query()
            ->where('matchday_id', $firstKnockoutMd->id)
            ->whereIn('status', ['in_progress', 'finished'])
            ->exists();

        if ($nextLocked) {
            return;
        }

        $finishedGames = Game::query()
            ->join('matchdays', 'matchdays.id', '=', 'matches.matchday_id')
            ->where('matchdays.elimination_id', $groupStageId)
            ->where('matches.status', 'finished')
            ->get(['matches.local_team_id', 'matches.visitor_team_id', 'matches.local_goals', 'matches.visitor_goals']);

        $stats = [];
        foreach ($finishedGames as $g) {
            foreach ([(int) $g->local_team_id, (int) $g->visitor_team_id] as $tid) {
                $stats[$tid] ??= ['pts' => 0, 'gf' => 0, 'ga' => 0];
            }
            $l = (int) $g->local_team_id;
            $v = (int) $g->visitor_team_id;
            $stats[$l]['gf'] += (int) $g->local_goals;
            $stats[$l]['ga'] += (int) $g->visitor_goals;
            $stats[$v]['gf'] += (int) $g->visitor_goals;
            $stats[$v]['ga'] += (int) $g->local_goals;

            if ($g->local_goals > $g->visitor_goals) {
                $stats[$l]['pts'] += 3;
            } elseif ($g->visitor_goals > $g->local_goals) {
                $stats[$v]['pts'] += 3;
            } else {
                $stats[$l]['pts'] += 1;
                $stats[$v]['pts'] += 1;
            }
        }

        $groupRows = DB::table('tournament_teams')
            ->where('tournament_id', $tournament->id)
            ->get(['team_id', 'group_name', 'points'])
            ->groupBy(fn ($r) => $r->group_name ?: 'Grupo A');

        $qualifiersPerGroup = max(1, (int) ($tournament->qualifiers_per_group ?: ($tournament->teams_count < 10 ? 2 : 4)));
        $qualifiedByGroup = [];

        foreach ($groupRows as $gName => $members) {
            $sorted = $members->sort(function ($a, $b) use ($stats) {
                $sa = $stats[(int) $a->team_id] ?? ['pts' => (int) $a->points, 'gf' => 0, 'ga' => 0];
                $sb = $stats[(int) $b->team_id] ?? ['pts' => (int) $b->points, 'gf' => 0, 'ga' => 0];
                if ($sa['pts'] !== $sb['pts']) {
                    return $sb['pts'] <=> $sa['pts'];
                }
                $gdA = $sa['gf'] - $sa['ga'];
                $gdB = $sb['gf'] - $sb['ga'];
                if ($gdA !== $gdB) {
                    return $gdB <=> $gdA;
                }
                return $sb['gf'] <=> $sa['gf'];
            })->values();

            $qualifiedByGroup[$gName] = $sorted->take($qualifiersPerGroup)->pluck('team_id')->map(fn ($id) => (int) $id)->all();
        }

        $groupKeys = array_keys($qualifiedByGroup);
        sort($groupKeys);

        $pairings = [];
        if (count($groupKeys) >= 4) {
            $gA = $qualifiedByGroup[$groupKeys[0]];
            $gB = $qualifiedByGroup[$groupKeys[1]];
            $gC = $qualifiedByGroup[$groupKeys[2]];
            $gD = $qualifiedByGroup[$groupKeys[3]];

            $pairings = [
                [$gA[0], $gB[1]],
                [$gC[0], $gD[1]],
                [$gB[0], $gA[1]],
                [$gD[0], $gC[1]],
            ];
        } elseif (count($groupKeys) >= 2) {
            $gA = $qualifiedByGroup[$groupKeys[0]];
            $gB = $qualifiedByGroup[$groupKeys[1]];
            $slots = min(count($gA), count($gB));

            if ($slots >= 4) {
                $pairings = [
                    [$gA[0], $gB[3]],
                    [$gB[1], $gA[2]],
                    [$gB[0], $gA[3]],
                    [$gA[1], $gB[2]],
                ];
            } else {
                for ($i = 0; $i < $slots; $i++) {
                    $pairings[] = [$gA[$i], $gB[$slots - 1 - $i]];
                }
            }
        }

        if (empty($pairings)) {
            return;
        }

        Game::query()->where('matchday_id', $firstKnockoutMd->id)->delete();

        $defaultFieldId = (int) DB::table('fields')->orderBy('id')->value('id');
        $teamFields = DB::table('teams')->whereNotNull('field_id')->pluck('field_id', 'id')->all();
        $baseDate = Carbon::parse($firstKnockoutMd->date ?: now()->toDateString())->setTime(18, 0, 0);
        $now = now();

        $rows = [];
        foreach ($pairings as $idx => [$homeId, $awayId]) {
            $rows[] = [
                'tournament_id'   => $tournament->id,
                'matchday_id'     => $firstKnockoutMd->id,
                'local_team_id'   => $homeId,
                'visitor_team_id' => $awayId,
                'field_id'        => (int) ($teamFields[$homeId] ?? $defaultFieldId),
                'date_time'       => $baseDate->copy()->addHours($idx * 2)->toDateTimeString(),
                'local_goals'     => 0,
                'visitor_goals'   => 0,
                'matchday'        => 5,
                'status'          => 'scheduled',
                'notes'           => $firstKnockoutMd->stage_name . ' · Llave ' . ($idx + 1),
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        DB::table('matches')->insert($rows);
    }

    private function advanceGoldCupKnockoutRound(
        Tournament $tournament,
        int $currentElimOrder,
        int $nextElimOrder,
        string $nextStageLabel,
        int $nextMatchdayNumber
    ): void {
        $currentGames = Game::query()
            ->join('matchdays', 'matchdays.id', '=', 'matches.matchday_id')
            ->join('eliminations', 'eliminations.id', '=', 'matchdays.elimination_id')
            ->where('matches.tournament_id', $tournament->id)
            ->where('eliminations.order', $currentElimOrder)
            ->orderBy('matches.id')
            ->get(['matches.*']);

        if ($currentGames->isEmpty() || $currentGames->contains(fn ($g) => $g->status !== 'finished')) {
            return;
        }

        $nextMatchday = DB::table('matchdays')
            ->join('eliminations', 'eliminations.id', '=', 'matchdays.elimination_id')
            ->where('eliminations.tournament_id', $tournament->id)
            ->where('eliminations.order', $nextElimOrder)
            ->select('matchdays.id', 'matchdays.date')
            ->first();

        if (! $nextMatchday) {
            return;
        }

        $nextLocked = Game::query()
            ->where('matchday_id', $nextMatchday->id)
            ->whereIn('status', ['in_progress', 'finished'])
            ->exists();

        if ($nextLocked) {
            return;
        }

        $winners = $currentGames->map(function (Game $g) {
            return $g->local_goals > $g->visitor_goals
                ? (int) $g->local_team_id
                : (int) $g->visitor_team_id;
        })->values()->all();

        if (count($winners) < 2) {
            return;
        }

        Game::query()->where('matchday_id', $nextMatchday->id)->delete();

        $defaultFieldId = (int) DB::table('fields')->orderBy('id')->value('id');
        $teamFields = DB::table('teams')->whereNotNull('field_id')->pluck('field_id', 'id')->all();
        $baseDate = Carbon::parse($nextMatchday->date ?: now()->toDateString())->setTime(19, 0, 0);
        $now = now();

        $rows = [];
        for ($i = 0; $i + 1 < count($winners); $i += 2) {
            $homeId = $winners[$i];
            $awayId = $winners[$i + 1];
            $matchNum = intdiv($i, 2) + 1;

            $rows[] = [
                'tournament_id'   => $tournament->id,
                'matchday_id'     => $nextMatchday->id,
                'local_team_id'   => $homeId,
                'visitor_team_id' => $awayId,
                'field_id'        => (int) ($teamFields[$homeId] ?? $defaultFieldId),
                'date_time'       => $baseDate->copy()->addHours(($matchNum - 1) * 2)->toDateTimeString(),
                'local_goals'     => 0,
                'visitor_goals'   => 0,
                'matchday'        => $nextMatchdayNumber,
                'status'          => 'scheduled',
                'notes'           => count($winners) === 2 ? 'Gran Final' : "{$nextStageLabel} · Llave {$matchNum}",
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        if (! empty($rows)) {
            DB::table('matches')->insert($rows);
        }
    }

    private function createQuadrangularFinal(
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

    public function destroy(Request $request, ?Game $game = null)
    {
        $ids = collect($request->input('ids', []))
            ->when($game?->id, fn ($ids, $id) => $ids->push($id))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return back()->with('error', 'Selecciona al menos un partido.');
        }

        $hasReports = Game::query()
            ->whereIn('id', $ids)
            ->whereHas('refereeCard')
            ->exists();

        if ($hasReports) {
            return back()->with('error', 'No se pueden eliminar partidos que ya tienen una cédula arbitral registrada.');
        }

        $deleted = Game::query()->whereIn('id', $ids)->delete();

        if ($deleted === 0) {
            return back()->with('error', 'No se eliminó ningún partido.');
        }

        return redirect()
            ->route('matches.index')
            ->with('status', $deleted === 1 ? 'Partido eliminado.' : "{$deleted} partidos eliminados.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(?Game $game = null): array
    {
        return [
            'tournaments' => $this->assignableTournaments($game)->orderBy('name')->get(),
            'teamOptions' => Team::query()->availableForMatch()->orderBy('name')->get(),
            'fieldOptions' => Field::query()->orderBy('name')->get(),
        ];
    }

    /**
     * @return Builder<Tournament>
     */
    private function assignableTournaments(?Game $game): Builder
    {
        return Tournament::query()->where(function (Builder $query) use ($game): void {
            $query->whereHas('league', fn (Builder $league) => $league->assignable());

            if ($game !== null) {
                $query->orWhereKey($game->tournament_id);
            }
        });
    }

    /**
     * Convierte los nombres escritos en IDs, creando el equipo o la sede si no existen.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolveNames(array $data, ?Game $game = null): array
    {
        $localTeamId = $this->resolveTeamId(
            (string) $data['local_team_name'],
            'local_team_name',
            $game?->local_team_id
        );
        $visitorTeamId = $this->resolveTeamId(
            (string) $data['visitor_team_name'],
            'visitor_team_name',
            $game?->visitor_team_id
        );

        if ($localTeamId === $visitorTeamId) {
            throw ValidationException::withMessages([
                'visitor_team_name' => 'El equipo visitante no puede ser el mismo que el local.',
            ]);
        }

        $data['local_team_id'] = $localTeamId;
        $data['visitor_team_id'] = $visitorTeamId;
        $data['field_id'] = $this->resolveFieldId((string) $data['field_name']);

        unset($data['local_team_name'], $data['visitor_team_name'], $data['field_name']);

        return $data;
    }

    private function resolveTeamId(string $name, string $field, ?int $currentTeamId = null): int
    {
        $name = trim($name);

        $team = Team::query()
            ->with('league')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($team) {
            if (! $team->is_active && $team->id !== $currentTeamId) {
                throw ValidationException::withMessages([
                    $field => "El equipo {$team->name} está inactivo.",
                ]);
            }

            if ($team->league && ! $team->league->is_active && $team->id !== $currentTeamId) {
                throw ValidationException::withMessages([
                    $field => "La liga del equipo {$team->name} está inactiva.",
                ]);
            }

            return $team->id;
        }

        $localityId = DB::table('localities')->orderBy('id')->value('id');

        if (! $localityId) {
            throw ValidationException::withMessages([
                $field => 'No hay localidades registradas para crear equipos.',
            ]);
        }

        $slug = Str::slug($name);

        return Team::query()->create([
            'locality_id' => (int) $localityId,
            'name' => $name,
            'slug' => ($slug !== '' ? $slug : 'equipo').'-'.Str::lower(Str::random(6)),
            'short_name' => Str::upper(Str::substr($name, 0, 4)),
            'is_active' => true,
        ])->id;
    }

    private function resolveFieldId(string $name): int
    {
        $name = trim($name);

        $field = Field::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->first();

        if ($field) {
            return $field->id;
        }

        $addressId = DB::table('addresses')->orderBy('id')->value('id');

        if (! $addressId) {
            throw ValidationException::withMessages([
                'field_name' => 'No hay direcciones registradas para crear sedes.',
            ]);
        }

        return Field::query()->create([
            'address_id' => (int) $addressId,
            'name' => $name,
            'address' => null,
            'surface_type' => null,
            'capacity' => null,
            'operating_hours' => null,
            'status' => 'available',
        ])->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?Game $game = null): array
    {
        $data = $request->validate([
            'tournament_id' => [
                'required',
                'integer',
                Rule::exists('tournaments', 'id')->where(
                    fn ($query) => $query->whereIn('id', $this->assignableTournaments($game)->select('id'))
                ),
            ],
            'local_team_name' => ['required', 'string', 'max:255'],
            'visitor_team_name' => ['required', 'string', 'max:255', 'different:local_team_name'],
            'field_name' => ['required', 'string', 'max:255'],
            'date_time' => ['required', 'date'],
            'local_goals' => ['nullable', 'integer', 'min:0', 'max:999'],
            'visitor_goals' => ['nullable', 'integer', 'min:0', 'max:999'],
            'matchday' => ['nullable', 'integer', 'min:1', 'max:999'],
            'status' => ['required', Rule::in(array_keys(Game::STATUSES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'tournament_id.required' => 'El torneo es obligatorio.',
            'tournament_id.exists' => 'El torneo seleccionado no es válido o pertenece a una liga inactiva.',
            'local_team_name.required' => 'El equipo local es obligatorio.',
            'local_team_name.max' => 'El nombre del equipo local no puede superar 255 caracteres.',
            'visitor_team_name.required' => 'El equipo visitante es obligatorio.',
            'visitor_team_name.max' => 'El nombre del equipo visitante no puede superar 255 caracteres.',
            'visitor_team_name.different' => 'El equipo visitante no puede ser el mismo que el local.',
            'field_name.required' => 'La sede o zona de juego es obligatoria.',
            'field_name.max' => 'El nombre de la sede no puede superar 255 caracteres.',
            'date_time.required' => 'La fecha del partido es obligatoria.',
            'date_time.date' => 'La fecha del partido no es válida.',
            'local_goals.integer' => 'Los goles del local deben ser un número entero.',
            'local_goals.min' => 'Los goles del local no pueden ser negativos.',
            'visitor_goals.integer' => 'Los goles del visitante deben ser un número entero.',
            'visitor_goals.min' => 'Los goles del visitante no pueden ser negativos.',
            'matchday.integer' => 'La jornada debe ser un número entero.',
            'matchday.min' => 'La jornada debe ser mayor que cero.',
            'status.required' => 'El estado es obligatorio.',
            'status.in' => 'El estado no es válido.',
            'notes.max' => 'Las notas no pueden superar 2000 caracteres.',
        ]);

        $data['local_goals'] = $data['local_goals'] ?? 0;
        $data['visitor_goals'] = $data['visitor_goals'] ?? 0;

        if (in_array($data['status'], ['scheduled', 'postponed', 'cancelled'], true)) {
            $data['local_goals'] = 0;
            $data['visitor_goals'] = 0;
        }

        return $data;
    }
}