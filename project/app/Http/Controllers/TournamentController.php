<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Models\League;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TournamentController extends Controller
{
    public function index()
    {
        $tournaments = Tournament::with('league')->latest()->paginate(10);
        return view('tournaments.index', compact('tournaments'));
    }

    public function create()
    {
        $leagues = League::all();
        $statuses = Tournament::STATUSES;
        $formats = Tournament::FORMATS;

        return view('tournaments.create', compact('leagues', 'statuses', 'formats'));
    }

    public function store(Request $request)
    {
        Tournament::create($this->validatedData($request));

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
        $leagues = League::all();
        $statuses = Tournament::STATUSES;
        $formats = Tournament::FORMATS;

        return view('tournaments.edit', compact('tournament', 'leagues', 'statuses', 'formats'));
    }

    public function update(Request $request, Tournament $tournament)
    {
        $tournament->update($this->validatedData($request));

        return redirect()->route('tournaments.index')
                         ->with('success', 'Torneo actualizado correctamente.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request): array
    {
        return $request->validate([
            'league_id' => ['required', 'exists:leagues,id'],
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
            'league_id.exists' => 'La liga no es válida.',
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

    public function destroy(Request $request, Tournament $tournament = null)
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