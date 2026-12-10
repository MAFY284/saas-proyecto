<?php

namespace App\Http\Controllers;

use App\Models\Elimination;
use App\Models\Field;
use App\Models\Game;
use App\Models\Matchday;
use App\Models\Team;
use App\Models\Tournament;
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
            if ($game->tournament?->isQuadrangular()) {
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
        $quadrangularStage = $game->tournament?->isQuadrangular()
        ? DB::table('matchdays AS j')
            ->join('eliminations AS e', 'e.id', '=', 'j.elimination_id')
            ->where('j.id', $game->matchday_id)
            ->value('e.order')
            : null;
        return view('matches.edit', [
            'game' => $game,
            'quadrangularStage' => $quadrangularStage,
            ...$this->formOptions($game),
        ]);
    }

    public function update(Request $request, Game $game)
        {
        $data = $this->validatedData($request, $game);

        DB::transaction(function () use ($data, $game) {
            $tournament = $game->tournament()->lockForUpdate()->firstOrFail();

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

                        if (!$team || $tournament->teams()->whereKey($team->id)->exists()) {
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
                    throw \Illuminate\Validation\ValidationException::withMessages([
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
                            throw \Illuminate\Validation\ValidationException::withMessages([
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

        return $data;
    }
}
