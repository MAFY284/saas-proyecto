<?php

namespace App\Http\Controllers;

use App\Models\Field;
use App\Models\Game;
use App\Models\League;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\TorneoRelampagoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TournamentController extends Controller
{
    private const MAX_TEAMS_PER_GROUP = 4;

    public function index()
    {
        $tournaments = Tournament::with(['league', 'quadrangularFinal.localTeam', 'quadrangularFinal.visitorTeam'])
            ->withCount('eliminations')
            ->whereNotIn('format', ['COPA_ORO_OFICIAL', 'COPA_PERSONALIZADA'])
            ->latest()
            ->paginate(10);

        return view('tournaments.index', compact('tournaments'));
    }

    public function create()
    {
        $leagues = League::query()->assignable()->orderBy('name')->get();
        $statuses = Tournament::STATUSES;
        $formats = Tournament::FORMATS;

        $teams = Team::query()->availableForMatch()
            ->orderBy('name')
            ->get();

        $fields = Field::where('status', 'available')
            ->orderBy('name')
            ->get();

        return view('tournaments.create', compact('leagues', 'statuses', 'teams', 'fields', 'formats'));
    }

    public function store(Request $request, TorneoRelampagoService $relampagoService)
    {
        $today = now('America/Mexico_City')->toDateString();
        $isGroupStage = $request->input('format') === 'group_stage';

        $request->validate([
            'start_date' => [$isGroupStage ? 'required' : 'nullable', 'date', 'after_or_equal:' . $today],
            'end_date' => [$isGroupStage ? 'required' : 'nullable', 'date', 'after_or_equal:' . $today, 'after_or_equal:start_date'],
        ], [
            'start_date.required' => 'La fecha de inicio es obligatoria.',
            'start_date.date' => 'La fecha de inicio no es válida.',
            'start_date.after_or_equal' => 'La fecha de inicio debe ser hoy o posterior.',
            'end_date.required' => 'La fecha de fin es obligatoria.',
            'end_date.date' => 'La fecha de fin no es válida.',
            'end_date.after_or_equal' => 'La fecha de fin debe ser hoy o posterior.',
        ]);

        $data = $this->validatedData($request);

        if ($data['format'] === 'knockout') {
            $request->validate([
                'start_date' => ['required', 'date', 'after_or_equal:' . $today],
                'end_date' => ['required', 'date', 'after_or_equal:' . $today, 'after_or_equal:start_date'],
            ], [
                'start_date.required' => 'La fecha de inicio es obligatoria para el Torneo Relámpago.',
                'start_date.date' => 'La fecha de inicio no es válida para el Torneo Relámpago.',
                'start_date.after_or_equal' => 'La fecha de inicio del Torneo Relámpago debe ser hoy o posterior.',
                'end_date.required' => 'La fecha de fin es obligatoria para el Torneo Relámpago.',
                'end_date.date' => 'La fecha de fin no es válida para el Torneo Relámpago.',
                'end_date.after_or_equal' => 'La fecha de fin del Torneo Relámpago debe ser igual o posterior a la fecha de inicio.',
            ]);

            $data['status'] = 'draft';

            $selectedTeams = array_values(array_unique(array_filter(
                array_map('intval', (array) $request->input('team_ids', [])),
                fn ($id) => $id > 0
            )));

            if (count($selectedTeams) < 2) {
                throw ValidationException::withMessages([
                    'team_ids' => 'Selecciona al menos 2 equipos participantes para el Torneo Relámpago.',
                ]);
            }

            $data['teams_count'] = count($selectedTeams);
        }

        if ($data['format'] === 'group_stage') {
            $selectedGroupTeams = array_values(array_unique(array_filter(
                array_map('intval', (array) $request->input('team_ids', [])),
                fn ($id) => $id > 0
            )));
            if (count($selectedGroupTeams) >= 2) {
                $data['teams_count'] = count($selectedGroupTeams);
            }
            if (empty($data['groups_count'])) {
                $data['groups_count'] = 2;
            }
            if (empty($data['qualifiers_per_group'])) {
                $data['qualifiers_per_group'] = 2;
            }
            $data['has_return_leg'] = false;
        }

        if ($data['format'] !== 'quadrangular') {
            DB::transaction(function () use ($data, $request, $relampagoService) {
                $tournament = Tournament::create($data);

                if ($tournament->format === 'knockout') {
                    $startTime = (string) ($request->input('game_time') ?: $request->input('start_time', '09:00'));

                    $relampagoService->generarPrimeraRonda(
                        $tournament,
                        (array) $request->input('team_ids', []),
                        (array) $request->input('field_ids', []),
                        $startTime,
                        (int) $request->input('match_duration', 40)
                    );
                } elseif ($tournament->format === 'group_stage') {
                    $this->syncGroupStageTeams($request, $tournament);
                }
            });
        } else {
            $schedule = $this->validatedSchedule($request);
            $selection = $request->validate([
                'team_ids' => ['required', 'array:0,1,2,3', 'required_array_keys:0,1,2,3'],
                'team_ids.*' => [
                    'required',
                    'integer',
                    'distinct',
                    Rule::exists('teams', 'id')->where(
                        fn ($query) => $query->whereIn('id', Team::query()->availableForMatch()->select('id'))
                    ),
                ],
                'field_id' => [
                    'required',
                    'integer',
                    Rule::exists('fields', 'id')->where('status', 'available'),
                ],
            ]);

            if ((int) $data['teams_count'] !== 4) {
                throw ValidationException::withMessages([
                    'teams_count' => 'Un torneo cuadrangular debe tener exactamente 4 equipos.',
                ]);
            }

            DB::transaction(function () use ($data, $schedule, $selection) {
                $data['teams_count'] = 4;
                $tournament = Tournament::create($data);
                $teamIds = array_replace(array_fill(0, 4, null), $selection['team_ids'] ?? []);
                $fieldId = (int) $selection['field_id'];

                $tournament->teams()->attach(array_filter($teamIds, fn ($id) => $id !== null));
                $tournament->fields()->attach($fieldId);
                $tournament->quadrangularSchedule()->create($schedule);
                $this->createQuadrangularSemifinals($tournament, $teamIds, $fieldId, $schedule);

                $date = $tournament->start_date->format('Y-m-d');
                $timestamp = now();

                $finalStageId = DB::table('eliminations')->insertGetId([
                    'tournament_id' => $tournament->id,
                    'name' => 'Final',
                    'start_date' => $date,
                    'end_date' => $date,
                    'order' => 2,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                $finalMatchdayId = DB::table('matchdays')->insertGetId([
                    'elimination_id' => $finalStageId,
                    'name' => 'Jornada de la final',
                    'date' => $date,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                $tournament->games()->create([
                    'matchday_id' => $finalMatchdayId,
                    'local_team_id' => null,
                    'visitor_team_id' => null,
                    'field_id' => $fieldId,
                    'date_time' => $date . ' ' . $schedule['final_time'] . ':00',
                    'status' => 'scheduled',
                ]);
            });
        }

        return redirect()->route('tournaments.index')
            ->with('success', 'Torneo creado con éxito.');
    }

    public function show(Tournament $tournament)
    {
        if ($tournament->isGoldCup()) {
            return redirect()
                ->route('tournaments-pro.index')
                ->with('status', 'Este torneo se administra desde el módulo Torneo Copa de Oro.');
        }

        $viewData = $this->buildShowViewData($tournament);

        return view('tournaments.show', $viewData);
    }

    public function downloadPdf(Tournament $tournament)
    {
        $viewData = $this->buildShowViewData($tournament);

        $pdf = Pdf::loadView('tournaments.pdf', $viewData)
            ->setPaper('a4', 'portrait');

        $filename = 'torneo-' . Str::slug($tournament->name ?: (string) $tournament->id) . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildShowViewData(Tournament $tournament): array
    {
        $this->syncFinishedGamesFromRefereeCards($tournament);
        $tournament->load(['league', 'games.localTeam', 'games.visitorTeam', 'games.field', 'games.refereeCard.field']);

        $rounds = $tournament->games->sortBy('id')->groupBy('matchday');

        $byeIds = [];
        foreach ($tournament->games->where('matchday', 1) as $game) {
            if ($game->notes && str_contains($game->notes, 'BYE_IDS:')) {
                $parts = explode('BYE_IDS:', $game->notes);
                $byeIds = array_filter(array_map('intval', explode(',', trim($parts[1] ?? ''))));
                break;
            }
        }
        $byeTeams = empty($byeIds) ? collect() : Team::whereIn('id', $byeIds)->get();

        $lastMatchday = $rounds->keys()->max();
        $lastGames = $lastMatchday ? $rounds->get($lastMatchday, collect()) : collect();

        $canAdvance = $tournament->status === 'active'
            && $lastGames->isNotEmpty()
            && $lastGames->every(function ($game) {
                $card = $game->refereeCard;
                $local = $card?->local_score ?? $game->local_goals;
                $visitor = $card?->visitor_score ?? $game->visitor_goals;
                $finished = $game->status === 'finished' || ($card !== null && $local !== null && $visitor !== null);

                return $finished && $local !== null && $visitor !== null && (int) $local !== (int) $visitor;
            });

        $champion = null;
        if ($tournament->status === 'finished' && $lastGames->count() === 1) {
            $finalGame = $lastGames->first();
            $card = $finalGame->refereeCard;
            $local = (int) ($card?->local_score ?? $finalGame->local_goals);
            $visitor = (int) ($card?->visitor_score ?? $finalGame->visitor_goals);
            if ($local > $visitor) {
                $champion = $finalGame->localTeam;
            } elseif ($visitor > $local) {
                $champion = $finalGame->visitorTeam;
            }
        }

        return compact('tournament', 'rounds', 'byeTeams', 'champion', 'canAdvance');
    }

    private function syncFinishedGamesFromRefereeCards(Tournament $tournament): void
    {
        $tournament->loadMissing('games.refereeCard');

        foreach ($tournament->games as $game) {
            $card = $game->refereeCard;
            if (! $card || $card->local_score === null || $card->visitor_score === null) {
                continue;
            }

            $localGoals = (int) $card->local_score;
            $visitorGoals = (int) $card->visitor_score;
            $needsUpdate = $game->status !== 'finished'
                || (int) $game->local_goals !== $localGoals
                || (int) $game->visitor_goals !== $visitorGoals;

            if ($needsUpdate) {
                $updates = [
                    'local_goals'   => $localGoals,
                    'visitor_goals' => $visitorGoals,
                    'status'        => 'finished',
                ];

                if ($card->field_id) {
                    $updates['field_id'] = $card->field_id;
                }

                $game->update($updates);
            }
        }
    }

    public function edit(Tournament $tournament)
    {
        if ($tournament->isGoldCup()) {
            return redirect()
                ->route('tournaments-pro.edit', $tournament->id)
                ->with('status', 'Este torneo se administra desde el módulo Torneo Copa de Oro.');
        }

        $leagues = League::query()->assignable($tournament->league_id)->orderBy('name')->get();
        $statuses = Tournament::STATUSES;
        $formats = Tournament::FORMATS;

        return view('tournaments.edit', compact('tournament', 'leagues', 'statuses', 'formats'));
    }

    public function update(Request $request, Tournament $tournament, TorneoRelampagoService $relampagoService)
    {
        $data = $this->validatedData($request, $tournament);
        $isQuadrangular = $tournament->isQuadrangular();

        if ($isQuadrangular !== ($data['format'] === 'quadrangular')) {
            throw ValidationException::withMessages([
                'format' => 'El formato cuadrangular se define al crear el torneo.',
            ]);
        }

        if ($isQuadrangular) {
            $schedule = $this->validatedSchedule($request);

            DB::transaction(function () use ($tournament, $data, $schedule) {
                $data['teams_count'] = 4;
                $tournament->update($data);
                $tournament->quadrangularSchedule()->updateOrCreate([], $schedule);
            });
        } elseif ($data['format'] === 'knockout') {
            $teamIds = array_values(array_unique(array_map('intval', (array) $request->input('team_ids', []))));
            $data['teams_count'] = count($teamIds);

            DB::transaction(function () use ($request, $tournament, $data, $teamIds, $relampagoService) {
                $tournament->update($data);

                $hasPlayedGames = $tournament->games()
                    ->where(function ($query) {
                        $query->where('status', 'finished')
                            ->orWhere('local_goals', '>', 0)
                            ->orWhere('visitor_goals', '>', 0);
                    })
                    ->exists();

                if ($hasPlayedGames) {
                    return;
                }

                $eliminationIds = DB::table('eliminations')
                    ->where('tournament_id', $tournament->id)
                    ->pluck('id');

                DB::table('matches')->where('tournament_id', $tournament->id)->delete();

                if ($eliminationIds->isNotEmpty()) {
                    DB::table('matchdays')->whereIn('elimination_id', $eliminationIds)->delete();
                    DB::table('eliminations')->whereIn('id', $eliminationIds)->delete();
                }

                if (count($teamIds) >= 2) {
                    $relampagoService->generarPrimeraRonda(
                        $tournament,
                        $teamIds,
                        (array) $request->input('field_ids', []),
                        (string) ($request->input('game_time') ?: '09:00'),
                        (int) ($request->input('match_duration', 40))
                    );
                }
            });
        } elseif ($data['format'] === 'group_stage') {
            $hasExistingGroupTeams = Schema::hasTable('tournament_teams')
                && DB::table('tournament_teams')->where('tournament_id', $tournament->id)->exists();

            if ($hasExistingGroupTeams && $tournament->groups_count) {
                $data['groups_count'] = (int) $tournament->groups_count;
            }

            $selectedGroupTeams = array_values(array_unique(array_filter(
                array_map('intval', (array) $request->input('team_ids', [])),
                fn ($id) => $id > 0
            )));
            if (count($selectedGroupTeams) >= 2) {
                $data['teams_count'] = count($selectedGroupTeams);
            }
            $data['has_return_leg'] = false;

            DB::transaction(function () use ($request, $tournament, $data) {
                $tournament->update($data);
                $this->syncGroupStageTeams($request, $tournament);
            });
        } else {
            $tournament->update($data);
        }

        return redirect()->route('tournaments.index')
            ->with('success', 'Torneo actualizado correctamente.');
    }

    public function activate(Tournament $tournament)
    {
        if ($tournament->status !== 'draft') {
            return back()->with('error', 'Solo se puede activar un torneo que esté en estado Borrador.');
        }

        if ($tournament->format === 'knockout') {
            $games = $tournament->games()->get();
            $durationMinutes = 40;

            foreach ($games as $game) {
                if (! $game->field_id || ! $game->date_time) {
                    continue;
                }

                $matchDateTime = Carbon::parse($game->date_time);
                $conflict = Game::where('field_id', $game->field_id)
                    ->where('tournament_id', '!=', $tournament->id)
                    ->whereNotIn('status', ['cancelled', 'postponed'])
                    ->whereHas('tournament', fn ($q) => $q->where('status', 'active'))
                    ->whereBetween('date_time', [
                        $matchDateTime->copy()->subMinutes($durationMinutes - 1),
                        $matchDateTime->copy()->addMinutes($durationMinutes - 1),
                    ])
                    ->exists();

                if ($conflict) {
                    return back()->with(
                        'error',
                        "No se puede activar el torneo porque la cancha de un partido ya está ocupada cerca de las {$matchDateTime->format('H:i')} hrs del {$matchDateTime->format('d/m/Y')} en otro torneo activo."
                    );
                }
            }
        }

        $tournament->update([
            'status' => 'active',
        ]);

        return redirect()->route('tournaments.show', $tournament)
            ->with('success', 'El torneo se ha activado correctamente.');
    }

    public function updateMatchScore(Request $request, Tournament $tournament, Game $game)
    {
        if ((int) $game->tournament_id !== (int) $tournament->id) {
            abort(404);
        }

        $validated = $request->validate([
            'local_goals' => ['required', 'integer', 'min:0', 'max:99'],
            'visitor_goals' => ['required', 'integer', 'min:0', 'max:99'],
        ], [
            'local_goals.required' => 'Ingresa los goles del equipo local.',
            'local_goals.integer' => 'Los goles del local deben ser un número entero.',
            'visitor_goals.required' => 'Ingresa los goles del equipo visitante.',
            'visitor_goals.integer' => 'Los goles del visitante deben ser un número entero.',
        ]);

        $game->update([
            'local_goals' => (int) $validated['local_goals'],
            'visitor_goals' => (int) $validated['visitor_goals'],
            'status' => 'finished',
        ]);

        return redirect()->route('tournaments.show', $tournament)
            ->with('success', 'Marcador guardado correctamente.');
    }

    public function advanceRound(Tournament $tournament, TorneoRelampagoService $relampagoService)
    {
        if ($tournament->status !== 'active') {
            return back()->with('error', 'Solo se puede avanzar de ronda cuando el torneo está Activo.');
        }

        $this->syncFinishedGamesFromRefereeCards($tournament);
        $tournament->load(['games.localTeam', 'games.visitorTeam', 'games.field', 'games.refereeCard.field']);
        $message = $relampagoService->avanzarSiguienteRonda($tournament);

        return redirect()->route('tournaments.show', $tournament)
            ->with('success', $message);
    }

    private function syncGroupStageTeams(Request $request, Tournament $tournament): void
    {
        if (! Schema::hasTable('tournament_teams')) {
            return;
        }

        $alreadyHasTeams = DB::table('tournament_teams')
            ->where('tournament_id', $tournament->id)
            ->exists();

        if ($alreadyHasTeams) {
            return;
        }

        $teamIds = collect($request->input('team_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        if ($teamIds->isEmpty()) {
            return;
        }

        $now = now();
        foreach ($teamIds as $teamId) {
            DB::table('tournament_teams')->updateOrInsert(
                [
                    'tournament_id' => $tournament->id,
                    'team_id' => $teamId,
                ],
                [
                    'group_name' => null,
                    'points' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?Tournament $tournament = null): array
    {
        $isRelampago = $request->input('format') === 'knockout';
        $isGroupStage = $request->input('format') === 'group_stage';
        $hasExistingGroupTeams = $tournament?->exists
            && Schema::hasTable('tournament_teams')
            && DB::table('tournament_teams')->where('tournament_id', $tournament->id)->exists();

        if ($hasExistingGroupTeams && $isGroupStage && ! $request->filled('groups_count') && $tournament->groups_count) {
            $request->merge(['groups_count' => (int) $tournament->groups_count]);
        }

        if ($isGroupStage && ! $request->filled('groups_count')) {
            $request->merge(['groups_count' => 2]);
        }

        if ($isGroupStage && ! $request->filled('qualifiers_per_group')) {
            $request->merge(['qualifiers_per_group' => 2]);
        }

        if ($isGroupStage && ! $request->has('has_return_leg')) {
            $request->merge(['has_return_leg' => 0]);
        }

        $allowedStatuses = $isRelampago
            ? ['draft']
            : array_keys(Tournament::STATUSES);

        $data = $request->validate([
            'league_id' => [
                'required',
                'integer',
                Rule::exists('leagues', 'id')->where(
                    fn ($query) => $query->whereIn('id', League::query()->assignable($tournament?->league_id)->select('id'))
                ),
            ],
            'name' => ['required', 'string', 'max:255'],
            'season' => ['nullable', 'string', 'max:50'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'format' => ['required', Rule::in(array_keys(Tournament::FORMATS))],
            'teams_count' => ['nullable', 'integer', 'min:2', 'max:128'],
            'groups_count' => ['nullable', 'integer', 'min:1', 'max:32'],
            'qualifiers_per_group' => ['nullable', 'integer', 'min:1', 'max:32'],
            'rounds_count' => ['nullable', 'integer', 'min:1', 'max:20'],
            'has_return_leg' => [$isGroupStage ? 'nullable' : 'required', 'boolean'],
            'status' => ['required', Rule::in($allowedStatuses)],
            'team_ids' => [Rule::requiredIf($isRelampago), 'array', 'min:2'],
            'team_ids.*' => [
                'integer',
                Rule::exists('teams', 'id')->where(
                    fn ($query) => $query->whereIn('id', Team::query()->availableForMatch()->select('id'))
                ),
            ],
            'field_ids' => [Rule::requiredIf($isRelampago), 'array', 'min:1'],
            'field_ids.*' => [
                'integer',
                Rule::exists('fields', 'id')->where(fn ($query) => $query->where('status', 'available')),
            ],
            'game_time' => ['nullable', 'date_format:H:i'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'match_duration' => ['nullable', 'integer', 'min:10', 'max:180'],
        ], [
            'league_id.required' => 'La liga es obligatoria.',
            'league_id.exists' => 'La liga seleccionada no es válida o está inactiva.',
            'name.required' => 'El nombre del torneo es obligatorio.',
            'start_date.required' => 'La fecha de inicio es obligatoria.',
            'start_date.date' => 'La fecha de inicio no es válida.',
            'end_date.required' => 'La fecha de fin es obligatoria.',
            'end_date.date' => 'La fecha de fin no es válida.',
            'end_date.after_or_equal' => 'La fecha de fin debe ser igual o posterior a la de inicio.',
            'format.required' => 'El tipo de torneo es obligatorio.',
            'format.in' => 'El tipo de torneo no es válido.',
            'teams_count.required' => 'El número de equipos es obligatorio.',
            'teams_count.integer' => 'El número de equipos debe ser un entero.',
            'teams_count.min' => 'El torneo debe tener al menos 2 equipos.',
            'teams_count.max' => 'El número de equipos no puede ser mayor a 128.',
            'groups_count.integer' => 'El número de grupos debe ser un entero.',
            'groups_count.min' => 'Debe haber al menos un grupo.',
            'qualifiers_per_group.integer' => 'Los clasificados por grupo deben ser un entero.',
            'qualifiers_per_group.min' => 'Debe clasificar al menos un equipo por grupo.',
            'rounds_count.integer' => 'El número de rondas debe ser un entero.',
            'rounds_count.min' => 'Debe haber al menos una ronda.',
            'has_return_leg.required' => 'Indica si hay partidos de ida y vuelta.',
            'has_return_leg.boolean' => 'El valor de ida y vuelta no es válido.',
            'status.required' => 'El estado es obligatorio.',
            'status.in' => $isRelampago
                ? 'Un Torneo Relámpago debe crearse en estado Borrador.'
                : 'El estado no es válido.',
            'team_ids.required' => 'Selecciona al menos 2 equipos participantes para el Torneo Relámpago.',
            'team_ids.min' => 'Selecciona al menos 2 equipos participantes para el Torneo Relámpago.',
            'team_ids.*.exists' => 'Uno de los equipos seleccionados no es válido.',
            'field_ids.required' => 'Selecciona al menos 1 cancha para el Torneo Relámpago.',
            'field_ids.min' => 'Selecciona al menos 1 cancha para el Torneo Relámpago.',
            'field_ids.*.exists' => 'Una de las canchas seleccionadas no es válida.',
            'game_time.date_format' => 'La hora de juego debe tener el formato HH:MM.',
        ]);

        if ($isGroupStage) {
            $data['has_return_leg'] = (bool) ($data['has_return_leg'] ?? false);

            $selectedIds = collect($request->input('team_ids', []))
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values();

            $teamsCount = $selectedIds->isNotEmpty()
                ? $selectedIds->count()
                : ($request->filled('teams_count') ? (int) $request->input('teams_count') : null);

            $groupsCount = $hasExistingGroupTeams && $tournament?->groups_count
                ? (int) $tournament->groups_count
                : ($request->filled('groups_count') ? (int) $request->input('groups_count') : 2);

            $qualifiers = $request->filled('qualifiers_per_group') ? (int) $request->input('qualifiers_per_group') : 2;
            $errors = [];

            if (! $hasExistingGroupTeams) {
                if ($selectedIds->isEmpty()) {
                    $errors['team_ids'] = ['En Fase de grupos debes seleccionar al menos 2 equipos participantes.'];
                } elseif ($selectedIds->count() < 2 || $selectedIds->count() % 2 !== 0) {
                    $errors['team_ids'] = ['En Fase de grupos debes seleccionar una cantidad par de equipos.'];
                }
            }

            if ($groupsCount < 2) {
                $errors['groups_count'] = ['En Fase de grupos debes indicar al menos 2 grupos.'];
            }

            if ($teamsCount && $groupsCount >= 2) {
                $maxAllowedTeams = $groupsCount * self::MAX_TEAMS_PER_GROUP;
                if ($teamsCount < $groupsCount * 2) {
                    $errors['team_ids'] = ["La cantidad de equipos ({$teamsCount}) es insuficiente para repartir en {$groupsCount} grupos."];
                } elseif ($teamsCount > $maxAllowedTeams) {
                    $errors['team_ids'] = ['En Fase de grupos se aceptan como máximo ' . self::MAX_TEAMS_PER_GROUP . " equipos por grupo (máximo {$maxAllowedTeams} equipos para {$groupsCount} grupos)."];
                } elseif ($teamsCount % $groupsCount !== 0) {
                    $errors['team_ids'] = ["La cantidad de equipos ({$teamsCount}) debe ser divisible exactamente entre {$groupsCount} grupos."];
                }
            }

            if ($qualifiers < 1) {
                $errors['qualifiers_per_group'] = ['En Fase de grupos debes indicar cuántos equipos clasifican por grupo.'];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        if (! $isGroupStage) {
            $data['groups_count'] = null;
            $data['qualifiers_per_group'] = null;
        }

        return $data;
    }

    private function validatedSchedule(Request $request): array
    {
        $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'same:start_date'],
        ], [
            'start_date.required' => 'La fecha de inicio es obligatoria para el cuadrangular.',
            'end_date.required' => 'La fecha de fin es obligatoria para el cuadrangular.',
            'end_date.same' => 'En un torneo cuadrangular, la fecha de fin debe ser el mismo día que la fecha de inicio.',
        ]);

        $schedule = $request->validate([
            'semifinal_1_time' => ['required', 'date_format:H:i'],
            'semifinal_2_time' => ['required', 'date_format:H:i'],
            'final_time' => ['required', 'date_format:H:i'],
        ]);

        $this->validateScheduleGap($schedule);

        return $schedule;
    }

    private function createQuadrangularSemifinals(
        Tournament $tournament,
        array $teamIds,
        int $fieldId,
        array $schedule
    ): void {
        $date = $tournament->start_date->format('Y-m-d');
        $timestamp = now();

        $eliminationId = DB::table('eliminations')->insertGetId([
            'tournament_id' => $tournament->id,
            'name' => 'Semifinales',
            'start_date' => $date,
            'end_date' => $date,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $matchdayId = DB::table('matchdays')->insertGetId([
            'elimination_id' => $eliminationId,
            'name' => 'Jornada de semifinales',
            'date' => $date,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        [$team1, $team2, $team3, $team4] = array_values($teamIds);

        $tournament->games()->createMany([
            [
                'matchday_id' => $matchdayId,
                'local_team_id' => $team1,
                'visitor_team_id' => $team2,
                'field_id' => $fieldId,
                'date_time' => $date . ' ' . $schedule['semifinal_1_time'] . ':00',
                'status' => 'scheduled',
            ],
            [
                'matchday_id' => $matchdayId,
                'local_team_id' => $team3,
                'visitor_team_id' => $team4,
                'field_id' => $fieldId,
                'date_time' => $date . ' ' . $schedule['semifinal_2_time'] . ':00',
                'status' => 'scheduled',
            ],
        ]);
    }

    private function validateScheduleGap(array $schedule): void
    {
        [$firstHour, $firstMinute] = explode(':', $schedule['semifinal_1_time']);
        [$secondHour, $secondMinute] = explode(':', $schedule['semifinal_2_time']);
        [$finalHour, $finalMinute] = explode(':', $schedule['final_time']);

        $firstStart = (int) $firstHour * 60 + (int) $firstMinute;
        $secondStart = (int) $secondHour * 60 + (int) $secondMinute;
        $finalStart = (int) $finalHour * 60 + (int) $finalMinute;

        $errors = [];

        if ($secondStart - $firstStart < 120) {
            $errors['semifinal_2_time'] =
                'La Semifinal 2 debe comenzar al menos 2 horas después de la Semifinal 1.';
        }

        if ($finalStart - $secondStart < 120) {
            $errors['final_time'] =
                'La Final debe comenzar al menos 2 horas después de la Semifinal 2.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function destroy(Request $request, ?Tournament $tournament = null)
    {
        $ids = [];

        if ($request->has('ids') && is_array($request->ids)) {
            $ids = array_values(array_filter(array_map('intval', $request->ids)));
        } elseif ($tournament && $tournament->exists) {
            $ids = [(int) $tournament->id];
        }

        if (empty($ids)) {
            return redirect()->route('tournaments.index')
                ->with('error', 'No se encontró ningún torneo para eliminar.');
        }

        DB::transaction(function () use ($ids) {
            $matchIds = Game::whereIn('tournament_id', $ids)->pluck('id');

            if ($matchIds->isNotEmpty() && Schema::hasTable('referee_cards')) {
                $cardIds = DB::table('referee_cards')->whereIn('match_id', $matchIds)->pluck('id');
                if ($cardIds->isNotEmpty() && Schema::hasTable('referee_card_players')) {
                    DB::table('referee_card_players')->whereIn('referee_card_id', $cardIds)->delete();
                }
                if ($cardIds->isNotEmpty()) {
                    DB::table('referee_cards')->whereIn('id', $cardIds)->delete();
                }
            }

            if ($matchIds->isNotEmpty()) {
                Game::whereIn('id', $matchIds)->delete();
            }

            if (Schema::hasTable('matchdays')) {
                $eliminationIds = Schema::hasTable('eliminations')
                    ? DB::table('eliminations')->whereIn('tournament_id', $ids)->pluck('id')
                    : collect();

                if ($eliminationIds->isNotEmpty()) {
                    DB::table('matchdays')->whereIn('elimination_id', $eliminationIds)->delete();
                }
            }

            if (Schema::hasTable('eliminations')) {
                DB::table('eliminations')->whereIn('tournament_id', $ids)->delete();
            }

            if (Schema::hasTable('tournament_teams')) {
                DB::table('tournament_teams')->whereIn('tournament_id', $ids)->delete();
            }

            if (Schema::hasTable('tournament_fields')) {
                DB::table('tournament_fields')->whereIn('tournament_id', $ids)->delete();
            }

            Tournament::whereIn('id', $ids)->delete();
        });

        return redirect()->route('tournaments.index')
            ->with('success', count($ids) > 1
                ? 'Torneos seleccionados eliminados correctamente.'
                : 'Torneo eliminado correctamente.');
    }
}