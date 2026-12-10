<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Models\League;
use App\Models\Team;
use App\Models\Field;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TournamentController extends Controller
{
    public function index()
    {
        $tournaments = Tournament::with(['league', 'quadrangularFinal.localTeam', 'quadrangularFinal.visitorTeam'])->latest()->paginate(10);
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

    public function store(Request $request)
    {
        $today = now('America/Mexico_City')->toDateString();
        $dateRules = ['nullable', 'date', 'after_or_equal:'.$today];

        $request->validate([
            'start_date' => $dateRules,
            'end_date' => $dateRules,
        ], [
            'start_date.after_or_equal' => 'La fecha de inicio debe ser hoy o posterior.',
            'end_date.after_or_equal' => 'La fecha de fin debe ser hoy o posterior.',
        ]);
        $data = $this->validatedData($request);

        if ($data['format'] !== 'quadrangular') {
            Tournament::create($data);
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
        $tournament->load(['league', 'games']);
        return view('tournaments.show', compact('tournament'));
    }

    public function edit(Tournament $tournament)
    {
        $leagues = League::query()->assignable($tournament->league_id)->orderBy('name')->get();
        $statuses = Tournament::STATUSES;
        $formats = Tournament::FORMATS;

        return view('tournaments.edit', compact('tournament', 'leagues', 'statuses', 'formats'));
    }

    public function update(Request $request, Tournament $tournament)
    {
        $data = $this->validatedData($request, $tournament);
        $isQuadrangular = $tournament->isQuadrangular();

        if ($isQuadrangular !== ($data['format'] === 'quadrangular')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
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
        } else {
            $tournament->update($data);
        }

        return redirect()->route('tournaments.index')
                         ->with('success', 'Torneo actualizado correctamente.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?Tournament $tournament = null): array
    {
        return $request->validate([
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
            'has_return_leg' => ['required', 'boolean'],
            'status' => ['required', Rule::in(array_keys(Tournament::STATUSES))],
        ], [
            'league_id.required' => 'La liga es obligatoria.',
            'league_id.exists' => 'La liga seleccionada no es válida o está inactiva.',
            'name.required' => 'El nombre del torneo es obligatorio.',
            'format.required' => 'El tipo de torneo es obligatorio.',
            'format.in' => 'El tipo de torneo no es válido.',
            'teams_count.integer' => 'El número de equipos debe ser un entero.',
            'teams_count.min' => 'El torneo debe tener al menos 2 equipos.',
            'groups_count.integer' => 'El número de grupos debe ser un entero.',
            'groups_count.min' => 'Debe haber al menos un grupo.',
            'qualifiers_per_group.integer' => 'Los clasificados por grupo deben ser un entero.',
            'qualifiers_per_group.min' => 'Debe clasificar al menos un equipo por grupo.',
            'rounds_count.integer' => 'El número de rondas debe ser un entero.',
            'rounds_count.min' => 'Debe haber al menos una ronda.',
            'has_return_leg.required' => 'Indica si hay partidos de ida y vuelta.',
            'has_return_leg.boolean' => 'El valor de ida y vuelta no es válido.',
            'end_date.after_or_equal' => 'La fecha de fin debe ser igual o posterior a la de inicio.',
            'status.required' => 'El estado es obligatorio.',
            'status.in' => 'El estado no es válido.',
        ]);
    }

    private function validatedSchedule(Request $request): array
    {
        $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'same:start_date'],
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
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
    }

    public function destroy(Request $request, ?Tournament $tournament = null)
    {
        // 1. Si se seleccionaron múltiples torneos con los checkboxes
        if ($request->has('ids') && is_array($request->ids)) {
            Tournament::whereIn('id', $request->ids)->delete();

            return redirect()->route('tournaments.index')
                             ->with('success', 'Torneos seleccionados eliminados correctamente.');
        }

        // 2. Si es una eliminación individual mediante inyección de modelos
        if ($tournament && $tournament->exists) {
            $tournament->delete();

            return redirect()->route('tournaments.index')
                             ->with('success', 'Torneo eliminado correctamente.');
        }

        return redirect()->route('tournaments.index')
                         ->with('error', 'No se encontró ningún torneo para eliminar.');
    }
}
