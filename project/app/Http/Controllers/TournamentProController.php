<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TournamentProController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('q', $request->input('search', '')));
        $status = (string) $request->input('status', 'all');

        $query = DB::table('tournaments as t')
            ->leftJoin('leagues as l', 't.league_id', '=', 'l.id')
            ->whereIn('t.format', ['COPA_ORO_OFICIAL', 'COPA_PERSONALIZADA'])
            ->select(
                't.id',
                't.league_id',
                't.name',
                't.season',
                't.start_date',
                't.end_date',
                't.format',
                't.teams_count',
                't.groups_count',
                't.rounds_count',
                't.has_return_leg',
                't.status',
                't.created_at',
                'l.name as league_name',
                DB::raw('(SELECT COUNT(*) FROM tournament_teams tt WHERE tt.tournament_id = t.id) as registered_teams_count'),
                DB::raw('(SELECT COUNT(*) FROM matches m WHERE m.tournament_id = t.id) as matches_count')
            )
            ->orderByDesc('t.id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('t.name', 'like', "%{$search}%")
                  ->orWhere('t.season', 'like', "%{$search}%")
                  ->orWhere('l.name', 'like', "%{$search}%");
            });
        }

        if ($status !== 'all' && $status !== '') {
            $query->where('t.status', $status);
        }

        $tournaments = $query->paginate(10)->withQueryString();

        $tournamentIds = $tournaments->pluck('id')->all();
        $teamsByTournament = [];
        $championsByTournament = [];

        if (! empty($tournamentIds)) {
            $rows = DB::table('tournament_teams as tt')
                ->join('teams as tm', 'tt.team_id', '=', 'tm.id')
                ->whereIn('tt.tournament_id', $tournamentIds)
                ->orderBy('tt.group_name')
                ->orderBy('tm.name')
                ->get(['tt.tournament_id', 'tt.group_name', 'tm.name', 'tm.short_name']);

            foreach ($rows as $row) {
                $groupKey = $row->group_name ?: 'Participantes';
                $teamsByTournament[$row->tournament_id][$groupKey][] = $row;
            }

            $finalMatches = DB::table('matches as m')
                ->join('matchdays as md', 'md.id', '=', 'm.matchday_id')
                ->join('eliminations as e', 'e.id', '=', 'md.elimination_id')
                ->whereIn('m.tournament_id', $tournamentIds)
                ->whereIn(DB::raw('LOWER(e.name)'), ['gran final', 'final'])
                ->where('m.status', 'finished')
                ->select(
                    'm.tournament_id',
                    'm.local_team_id',
                    'm.visitor_team_id',
                    'm.local_goals',
                    'm.visitor_goals'
                )
                ->orderByDesc('m.id')
                ->get();

            $winnerTeamIds = [];
            foreach ($finalMatches as $match) {
                if (isset($winnerTeamIds[$match->tournament_id])) {
                    continue;
                }
                if ((int) $match->local_goals === (int) $match->visitor_goals) {
                    continue;
                }
                $winnerTeamIds[$match->tournament_id] = (int) $match->local_goals > (int) $match->visitor_goals
                    ? $match->local_team_id
                    : $match->visitor_team_id;
            }

            if (! empty($winnerTeamIds)) {
                $teamsMap = DB::table('teams')
                    ->whereIn('id', array_values($winnerTeamIds))
                    ->get(['id', 'name', 'short_name'])
                    ->keyBy('id');

                foreach ($winnerTeamIds as $tId => $teamId) {
                    if (isset($teamsMap[$teamId])) {
                        $championsByTournament[$tId] = $teamsMap[$teamId];
                    }
                }
            }
        }

        return view('tournaments-pro.index', compact(
            'tournaments',
            'teamsByTournament',
            'championsByTournament',
            'search',
            'status'
        ));
    }

    public function create()
    {
        $defaultStart = now()->addDays(7)->format('Y-m-d');
        $defaultEnd = now()->addDays(35)->format('Y-m-d');

        $tournament = (object) [
            'exists'         => false,
            'id'             => null,
            'league_id'      => old('league_id'),
            'name'           => '',
            'season'         => $this->computeSeasonFromDates($defaultStart, $defaultEnd),
            'start_date'     => $defaultStart,
            'end_date'       => $defaultEnd,
            'format'         => old('format', ''),
            'teams_count'    => 16,
            'has_return_leg' => 0,
            'status'         => 'draft',
        ];

        $leagues = $this->getActiveLeagues();
        $oldLeagueId = old('league_id');
        $teams = $oldLeagueId ? $this->fetchTeamsForLeague((int) $oldLeagueId) : collect();
        $selectedTeamIds = array_map('intval', (array) old('team_ids', []));
        $hasPlayedMatches = false;

        return view('tournaments-pro.create', compact(
            'tournament',
            'leagues',
            'teams',
            'selectedTeamIds',
            'hasPlayedMatches'
        ));
    }

    public function teamsByLeague(int $leagueId)
    {
        $teams = $this->fetchTeamsForLeague($leagueId);

        return response()->json([
            'league_id' => $leagueId,
            'count'     => $teams->count(),
            'teams'     => $teams->values(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateTournament($request);

        DB::transaction(function () use ($validated) {
            $teamIds = array_values(array_unique(array_map('intval', $validated['team_ids'] ?? [])));
            $targetTeamsCount = $validated['format'] === 'COPA_ORO_OFICIAL'
                ? 16
                : (int) ($validated['teams_count'] ?: count($teamIds));

            $config = $this->computeCompetitionConfig($validated['format'], $targetTeamsCount);
            $season = $this->computeSeasonFromDates($validated['start_date'] ?? null, $validated['end_date'] ?? null);

            $tournamentId = DB::table('tournaments')->insertGetId([
                'league_id'            => $validated['league_id'],
                'name'                 => $validated['name'],
                'season'               => $season,
                'start_date'           => $validated['start_date'] ?? null,
                'end_date'             => $validated['end_date'] ?? null,
                'format'               => $validated['format'],
                'teams_count'          => $config['teams_count'],
                'groups_count'         => $config['groups_count'],
                'qualifiers_per_group' => $config['qualifiers_per_group'],
                'rounds_count'         => $config['rounds_count'],
                'has_return_leg'       => $config['has_return_leg'],
                'status'               => $validated['status'],
                'created_at'           => now(),
                'updated_at'           => now(),
            ]);

            $groupedTeams = $this->syncTournamentTeams($tournamentId, $teamIds, $config['groups_count']);

            if ($validated['status'] === 'active') {
                $this->generateFixturesAndStages(
                    $tournamentId,
                    $groupedTeams,
                    $validated['start_date'],
                    $validated['end_date'] ?? null,
                    $config['teams_count']
                );
            }
        });

        $msg = $validated['status'] === 'active'
            ? 'Torneo de Copa activado y calendario generado automáticamente en el módulo de Partidos.'
            : 'Torneo de Copa guardado como Borrador (oculto en Partidos hasta activarlo).';

        return redirect()
            ->route('tournaments-pro.index')
            ->with('success', $msg);
    }

    public function edit(int $id)
    {
        $row = DB::table('tournaments')->where('id', $id)->first();
        abort_if(! $row, 404);

        $tournament = (object) array_merge((array) $row, ['exists' => true]);
        $leagues = $this->getActiveLeagues();
        $activeLeagueId = (int) old('league_id', $row->league_id);
        $teams = $this->fetchTeamsForLeague($activeLeagueId);

        $selectedTeamIds = DB::table('tournament_teams')
            ->where('tournament_id', $id)
            ->pluck('team_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        $hasPlayedMatches = DB::table('matches')
            ->where('tournament_id', $id)
            ->where(function ($q) {
                $q->where('status', 'finished')
                  ->orWhere('local_goals', '>', 0)
                  ->orWhere('visitor_goals', '>', 0);
            })
            ->exists();

        return view('tournaments-pro.edit', compact(
            'tournament',
            'leagues',
            'teams',
            'selectedTeamIds',
            'hasPlayedMatches'
        ));
    }

    public function update(Request $request, int $id)
    {
        $existing = DB::table('tournaments')->where('id', $id)->first();
        abort_if(! $existing, 404);

        $validated = $this->validateTournament($request);

        $hasPlayedMatches = DB::table('matches')
            ->where('tournament_id', $id)
            ->where(function ($q) {
                $q->where('status', 'finished')
                  ->orWhere('local_goals', '>', 0)
                  ->orWhere('visitor_goals', '>', 0);
            })
            ->exists();

        $existingTeamIds = DB::table('tournament_teams')
            ->where('tournament_id', $id)
            ->orderBy('id')
            ->pluck('team_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        $submittedTeamIds = array_values(array_unique(array_map('intval', $validated['team_ids'] ?? [])));

        if ($hasPlayedMatches) {
            $a = $existingTeamIds;
            $b = $submittedTeamIds;
            sort($a);
            sort($b);

            if ($a !== $b || (int) $existing->league_id !== (int) $validated['league_id']) {
                throw ValidationException::withMessages([
                    'team_ids' => 'No puedes cambiar la liga ni los equipos inscritos porque este torneo ya tiene partidos disputados.',
                ]);
            }
        }

        DB::transaction(function () use ($id, $validated, $submittedTeamIds, $hasPlayedMatches) {
            $targetTeamsCount = $validated['format'] === 'COPA_ORO_OFICIAL'
                ? 16
                : (int) ($validated['teams_count'] ?: count($submittedTeamIds));

            $config = $this->computeCompetitionConfig($validated['format'], $targetTeamsCount);
            $season = $this->computeSeasonFromDates($validated['start_date'] ?? null, $validated['end_date'] ?? null);

            DB::table('tournaments')
                ->where('id', $id)
                ->update([
                    'league_id'            => $validated['league_id'],
                    'name'                 => $validated['name'],
                    'season'               => $season,
                    'start_date'           => $validated['start_date'] ?? null,
                    'end_date'             => $validated['end_date'] ?? null,
                    'format'               => $validated['format'],
                    'teams_count'          => $config['teams_count'],
                    'groups_count'         => $config['groups_count'],
                    'qualifiers_per_group' => $config['qualifiers_per_group'],
                    'rounds_count'         => $config['rounds_count'],
                    'has_return_leg'       => $config['has_return_leg'],
                    'status'               => $validated['status'],
                    'updated_at'           => now(),
                ]);

            if (! $hasPlayedMatches) {
                $groupedTeams = $this->syncTournamentTeams($id, $submittedTeamIds, $config['groups_count']);
                $existingMatchesCount = DB::table('matches')->where('tournament_id', $id)->count();

                if ($validated['status'] === 'active' && $existingMatchesCount === 0) {
                    $this->generateFixturesAndStages(
                        $id,
                        $groupedTeams,
                        $validated['start_date'],
                        $validated['end_date'] ?? null,
                        $config['teams_count']
                    );
                } elseif ($validated['status'] === 'draft' && $existingMatchesCount > 0) {
                    $this->clearUnplayedFixtures($id);
                }
            }
        });

        return redirect()
            ->route('tournaments-pro.index')
            ->with('success', 'Torneo de Copa actualizado correctamente.');
    }

    public function destroy(Request $request, ?int $id = null)
    {
        $ids = $id ? [$id] : array_filter((array) $request->input('ids', []), 'is_numeric');

        if (empty($ids)) {
            return redirect()
                ->route('tournaments-pro.index')
                ->with('error', 'Selecciona al menos un torneo de Copa.');
        }

        $hasPlayedMatches = DB::table('matches')
            ->whereIn('tournament_id', $ids)
            ->where(function ($q) {
                $q->where('status', 'finished')
                  ->orWhere('local_goals', '>', 0)
                  ->orWhere('visitor_goals', '>', 0);
            })
            ->exists();

        if ($hasPlayedMatches) {
            return redirect()
                ->route('tournaments-pro.index')
                ->with('error', 'No se puede eliminar un torneo que ya tiene partidos finalizados o con marcador.');
        }

        DB::transaction(function () use ($ids) {
            foreach ($ids as $tournamentId) {
                $this->clearUnplayedFixtures((int) $tournamentId);
            }
            DB::table('tournament_teams')->whereIn('tournament_id', $ids)->delete();
            DB::table('tournaments')->whereIn('id', $ids)->delete();
        });

        return redirect()
            ->route('tournaments-pro.index')
            ->with('success', 'Torneo(s) de Copa eliminado(s) correctamente.');
    }

    private function validateTournament(Request $request): array
    {
        $validated = $request->validate([
            'league_id' => [
                'required',
                'integer',
                Rule::exists('leagues', 'id')->where(fn ($q) => $q->whereRaw('LOWER(name) NOT LIKE ?', ['%demo%'])),
            ],
            'name'        => ['required', 'string', 'max:255'],
            'season'      => ['nullable', 'string', 'max:50'],
            'start_date'  => ['nullable', 'date'],
            'end_date'    => ['nullable', 'date', 'after_or_equal:start_date'],
            'format'      => ['required', Rule::in(['COPA_ORO_OFICIAL', 'COPA_PERSONALIZADA'])],
            'teams_count' => ['nullable', 'integer', 'min:4', 'max:128'],
            'status'      => ['required', Rule::in(['draft', 'active', 'finished'])],
            'team_ids'    => ['nullable', 'array'],
            'team_ids.*'  => ['integer', Rule::exists('teams', 'id')->where(fn ($q) => $q->where('is_active', 1))],
        ], [
            'league_id.required'      => 'Selecciona la liga o competición organizadora.',
            'league_id.exists'        => 'La liga seleccionada no está disponible.',
            'name.required'           => 'El nombre del Torneo de Copa es obligatorio.',
            'end_date.after_or_equal' => 'La fecha de cierre debe ser igual o posterior a la fecha de inicio.',
            'format.required'         => 'Selecciona una modalidad de Copa.',
            'format.in'               => 'La modalidad de Copa seleccionada no es válida.',
            'teams_count.min'         => 'El cupo mínimo para Copa Oro Personalizada es de 4 equipos.',
            'status.in'               => 'El estado del torneo no es válido.',
        ]);

        $leagueId = (int) $validated['league_id'];
        $availableInLeague = DB::table('teams')
            ->where('league_id', $leagueId)
            ->where('is_active', 1)
            ->count();

        $teamIds = array_values(array_unique(array_map('intval', $validated['team_ids'] ?? [])));
        $selectedCount = count($teamIds);

        if ($selectedCount > 0) {
            $validInLeagueCount = DB::table('teams')
                ->where('league_id', $leagueId)
                ->whereIn('id', $teamIds)
                ->count();

            if ($validInLeagueCount !== $selectedCount) {
                throw ValidationException::withMessages([
                    'team_ids' => 'Uno o más equipos seleccionados no pertenecen a la liga elegida.',
                ]);
            }
        }

        if ($validated['format'] === 'COPA_ORO_OFICIAL' && $selectedCount > 16) {
            throw ValidationException::withMessages([
                'team_ids' => "La modalidad Copa Oro Oficial admite un máximo de 16 selecciones (marcaste {$selectedCount}). Reduce la selección a 16 o cambia a Copa Oro Personalizada.",
            ]);
        }

        $customTarget = (int) ($validated['teams_count'] ?? 0);
        if ($validated['format'] === 'COPA_PERSONALIZADA') {
            if ($customTarget < 4) {
                throw ValidationException::withMessages([
                    'teams_count' => 'Define un cupo de al menos 4 equipos para la Copa Oro Personalizada.',
                ]);
            }

            if ($customTarget > $availableInLeague) {
                throw ValidationException::withMessages([
                    'teams_count' => "No cumple con el cupo disponible: esta competición solo tiene {$availableInLeague} equipos activos en la base de datos (solicitaste {$customTarget}).",
                ]);
            }

            if ($selectedCount > $customTarget) {
                throw ValidationException::withMessages([
                    'team_ids' => "Has marcado {$selectedCount} equipos, pero el cupo definido para este torneo es de {$customTarget}.",
                ]);
            }
        }

        if ($validated['status'] === 'active') {
            if (empty($validated['start_date'])) {
                throw ValidationException::withMessages([
                    'start_date' => 'Para activar el torneo debes definir una fecha de inicio para programar sus jornadas.',
                ]);
            }

            if ($validated['format'] === 'COPA_ORO_OFICIAL' && $selectedCount !== 16) {
                throw ValidationException::withMessages([
                    'team_ids' => "El formato Copa Oro exige exactamente 16 selecciones para activarse (actualmente tienes {$selectedCount}). Guárdalo como Borrador si aún faltan equipos.",
                ]);
            }

            if ($validated['format'] === 'COPA_PERSONALIZADA' && $selectedCount !== $customTarget) {
                throw ValidationException::withMessages([
                    'team_ids' => "Definiste un cupo de {$customTarget} equipos para esta Copa Oro Personalizada, pero seleccionaste {$selectedCount}. Completa los {$customTarget} equipos o ajusta el cupo.",
                ]);
            }
        }

        return $validated;
    }

    private function computeSeasonFromDates(?string $startDate, ?string $endDate): ?string
    {
        $startYear = $startDate ? Carbon::parse($startDate)->year : null;
        $endYear = $endDate ? Carbon::parse($endDate)->year : null;

        if ($startYear && $endYear) {
            return $startYear === $endYear
                ? (string) $startYear
                : "{$startYear} - {$endYear}";
        }

        if ($startYear) {
            return (string) $startYear;
        }

        if ($endYear) {
            return (string) $endYear;
        }

        return null;
    }

    private function computeCompetitionConfig(string $format, int $targetCount): array
    {
        if ($format === 'COPA_ORO_OFICIAL') {
            return [
                'teams_count'          => 16,
                'groups_count'         => 2,
                'qualifiers_per_group' => 4,
                'rounds_count'         => 7,
                'has_return_leg'       => 0,
            ];
        }

        $count = max(4, $targetCount);

        // Regla realista:
        // - 4 a 9 equipos: 2 grupos -> Top 2 por grupo (4 clasificados) -> Semis y Final (6 rondas)
        // - 10 a 19 equipos: 2 grupos -> Top 4 por grupo (8 clasificados) -> Cuartos, Semis y Final (7 rondas)
        // - 20+ equipos: 4 grupos -> Top 2 por grupo (8 clasificados) -> Cuartos, Semis y Final (7 rondas)
        if ($count < 10) {
            return [
                'teams_count'          => $count,
                'groups_count'         => 2,
                'qualifiers_per_group' => 2,
                'rounds_count'         => 6,
                'has_return_leg'       => 0,
            ];
        }

        if ($count >= 20) {
            return [
                'teams_count'          => $count,
                'groups_count'         => 4,
                'qualifiers_per_group' => 2,
                'rounds_count'         => 7,
                'has_return_leg'       => 0,
            ];
        }

        return [
            'teams_count'          => $count,
            'groups_count'         => 2,
            'qualifiers_per_group' => 4,
            'rounds_count'         => 7,
            'has_return_leg'       => 0,
        ];
    }

    private function syncTournamentTeams(int $tournamentId, array $teamIds, int $groupsCount): array
    {
        DB::table('tournament_teams')->where('tournament_id', $tournamentId)->delete();

        if (empty($teamIds)) {
            return [];
        }

        $groupNames = ['Grupo A', 'Grupo B', 'Grupo C', 'Grupo D'];
        $grouped = [];
        $rows = [];
        $now = now();

        foreach ($teamIds as $index => $teamId) {
            $groupName = null;

            if ($groupsCount > 0) {
                $cycle = intdiv($index, $groupsCount);
                $pos = $index % $groupsCount;
                $groupIdx = ($cycle % 2 === 0) ? $pos : ($groupsCount - 1 - $pos);
                $groupName = $groupNames[$groupIdx] ?? ('Grupo '.($groupIdx + 1));
            }

            $bucketKey = $groupName ?? 'GENERAL';
            $grouped[$bucketKey][] = $teamId;

            $rows[] = [
                'tournament_id' => $tournamentId,
                'team_id'       => $teamId,
                'group_name'    => $groupName,
                'points'        => 0,
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        DB::table('tournament_teams')->insert($rows);

        return $grouped;
    }

    private function generateFixturesAndStages(
        int $tournamentId,
        array $groupedTeams,
        string $startDateStr,
        ?string $endDateStr = null,
        int $teamsCount = 16
    ): void {
        $baseDate = Carbon::parse($startDateStr)->setTime(18, 0, 0);
        $finishDate = $endDateStr
            ? Carbon::parse($endDateStr)->setTime(22, 0, 0)
            : $baseDate->copy()->addDays(28);

        $defaultFieldId = (int) DB::table('fields')->orderBy('id')->value('id');

        if (! $defaultFieldId) {
            throw ValidationException::withMessages([
                'league_id' => 'No existe ninguna sede registrada en el sistema para programar los partidos.',
            ]);
        }

        $teamFields = DB::table('teams')
            ->whereNotNull('field_id')
            ->pluck('field_id', 'id')
            ->all();

        $now = now();
        $groupEndDate = $baseDate->copy()->addDays(12)->min($finishDate)->toDateString();

        $groupStageId = DB::table('eliminations')->insertGetId([
            'tournament_id' => $tournamentId,
            'name'          => 'Fase de Grupos',
            'start_date'    => $baseDate->toDateString(),
            'end_date'      => $groupEndDate,
            'order'         => 1,
            'status'        => 'scheduled',
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        $roundsPerGroup = 4;
        $matchdayIds = [];

        for ($r = 1; $r <= $roundsPerGroup; $r++) {
            $mdDate = $baseDate->copy()->addDays(($r - 1) * 4)->min($finishDate);
            $matchdayIds[$r] = DB::table('matchdays')->insertGetId([
                'elimination_id' => $groupStageId,
                'name'           => "Jornada {$r}",
                'date'           => $mdDate->toDateString(),
                'order'          => $r,
                'status'         => 'scheduled',
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }

        $matchesToInsert = [];

        foreach ($groupedTeams as $groupName => $teamsInGroup) {
            $pairingsByRound = $this->buildCircleSchedule($teamsInGroup, $roundsPerGroup);

            foreach ($pairingsByRound as $roundNum => $pairs) {
                $roundDate = $baseDate->copy()->addDays(($roundNum - 1) * 4)->min($finishDate);

                foreach ($pairs as $pairIndex => [$homeId, $awayId]) {
                    $kickoff = $roundDate->copy()->addHours(($pairIndex % 4) * 2);

                    $matchesToInsert[] = [
                        'tournament_id'   => $tournamentId,
                        'matchday_id'     => $matchdayIds[$roundNum],
                        'local_team_id'   => $homeId,
                        'visitor_team_id' => $awayId,
                        'field_id'        => (int) ($teamFields[$homeId] ?? $defaultFieldId),
                        'date_time'       => $kickoff->toDateTimeString(),
                        'local_goals'     => 0,
                        'visitor_goals'   => 0,
                        'matchday'        => $roundNum,
                        'status'          => 'scheduled',
                        'notes'           => "{$groupName} · Jornada {$roundNum}",
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ];
                }
            }
        }

        if (! empty($matchesToInsert)) {
            DB::table('matches')->insert($matchesToInsert);
        }

        $knockoutStages = $teamsCount < 10
            ? [
                ['name' => 'Semifinales', 'order' => 2, 'md_order' => 5, 'offset' => 16],
                ['name' => 'Gran Final',  'order' => 3, 'md_order' => 6, 'offset' => 20],
            ]
            : [
                ['name' => 'Cuartos de Final', 'order' => 2, 'md_order' => 5, 'offset' => 16],
                ['name' => 'Semifinales',      'order' => 3, 'md_order' => 6, 'offset' => 20],
                ['name' => 'Gran Final',       'order' => 4, 'md_order' => 7, 'offset' => 24],
            ];

        foreach ($knockoutStages as $stage) {
            $stageDate = $baseDate->copy()->addDays($stage['offset'])->min($finishDate)->toDateString();
            $elimId = DB::table('eliminations')->insertGetId([
                'tournament_id' => $tournamentId,
                'name'          => $stage['name'],
                'start_date'    => $stageDate,
                'end_date'      => $stageDate,
                'order'         => $stage['order'],
                'status'        => 'scheduled',
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);

            DB::table('matchdays')->insert([
                'elimination_id' => $elimId,
                'name'           => $stage['name'],
                'date'           => $stageDate,
                'order'          => $stage['md_order'],
                'status'         => 'scheduled',
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }
    }

    private function buildCircleSchedule(array $teamIds, int $maxRounds = 4): array
    {
        $list = array_values($teamIds);
        if (count($list) % 2 !== 0) {
            $list[] = null;
        }

        $n = count($list);
        $roundsToBuild = min($maxRounds, $n - 1);
        $schedule = [];

        $fixed = $list[0];
        $rotating = array_slice($list, 1);

        for ($round = 1; $round <= $roundsToBuild; $round++) {
            $circle = array_merge([$fixed], $rotating);
            $pairs = [];

            for ($i = 0; $i < intdiv($n, 2); $i++) {
                $teamA = $circle[$i];
                $teamB = $circle[$n - 1 - $i];

                if ($teamA === null || $teamB === null) {
                    continue;
                }

                $pairs[] = ($round % 2 === 1) ? [$teamA, $teamB] : [$teamB, $teamA];
            }

            $schedule[$round] = $pairs;

            $last = array_pop($rotating);
            array_unshift($rotating, $last);
        }

        return $schedule;
    }

    private function clearUnplayedFixtures(int $tournamentId): void
    {
        DB::table('matches')->where('tournament_id', $tournamentId)->delete();

        $eliminationIds = DB::table('eliminations')
            ->where('tournament_id', $tournamentId)
            ->pluck('id');

        if ($eliminationIds->isNotEmpty()) {
            DB::table('matchdays')->whereIn('elimination_id', $eliminationIds)->delete();
            DB::table('eliminations')->whereIn('id', $eliminationIds)->delete();
        }
    }

    private function getActiveLeagues()
    {
        $query = DB::table('leagues')
            ->whereRaw('LOWER(name) NOT LIKE ?', ['%demo%'])
            ->orderBy('name');

        if (Schema::hasColumn('leagues', 'is_active')) {
            $query->where('is_active', 1);
        }

        return $query->get(['id', 'name']);
    }

    private function fetchTeamsForLeague(int $leagueId)
    {
        if ($leagueId <= 0) {
            return collect();
        }

        return DB::table('teams')
            ->where('league_id', $leagueId)
            ->where('is_active', 1)
            ->orderBy('name')
            ->get(['id', 'name', 'short_name', 'league_id']);
    }
}