<?php

namespace App\Http\Controllers;

use App\Models\Elimination;
use App\Models\Tournament;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EliminationController extends Controller
{
    public function index(Request $request)
    {
        $search = mb_substr(trim((string) $request->get('q', '')), 0, 100);
        $tournamentId = (int) $request->get('tournament_id', 0);
        $status = (string) $request->get('status', '');

        if (! array_key_exists($status, Elimination::STATUSES)) {
            $status = '';
        }

        $eliminations = Elimination::query()
            ->with('tournament')
            ->withCount('matchdays')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)
                        ->orWhereHas('tournament', fn ($query) => $query->where('name', 'like', $like));
                });
            })
            ->when($tournamentId > 0, fn ($query) => $query->where('tournament_id', $tournamentId))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('tournament_id')
            ->orderBy('order')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('eliminations.index', [
            'eliminations' => $eliminations,
            'search' => $search,
            'tournamentId' => $tournamentId,
            'status' => $status,
            'tournaments' => Tournament::query()->orderBy('name')->get(),
            'statuses' => Elimination::STATUSES,
        ]);
    }

    public function create(Request $request)
    {
        return view('eliminations.create', [
            'elimination' => new Elimination([
                'tournament_id' => (int) $request->get('tournament_id', 0) ?: null,
                'order' => 1,
                'status' => 'scheduled',
            ]),
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request)
    {
        Elimination::query()->create($this->validatedData($request));

        return redirect()
            ->route('eliminations.index')
            ->with('status', 'Eliminatoria creada.');
    }

    public function edit(Elimination $elimination)
    {
        return view('eliminations.edit', [
            'elimination' => $elimination,
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, Elimination $elimination)
    {
        $elimination->update($this->validatedData($request, $elimination));

        return redirect()
            ->route('eliminations.index')
            ->with('status', 'Eliminatoria actualizada.');
    }

    public function destroy(Request $request, ?Elimination $elimination = null)
    {
        $ids = collect($request->input('ids', []))
            ->when($elimination?->id, fn ($ids, $id) => $ids->push($id))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return back()->with('error', 'Selecciona al menos una eliminatoria.');
        }

        $hasMatchdays = Elimination::query()
            ->whereIn('id', $ids)
            ->whereHas('matchdays')
            ->exists();

        if ($hasMatchdays) {
            return back()->with('error', 'No se pueden eliminar eliminatorias que ya tienen jornadas registradas.');
        }

        $deleted = Elimination::query()->whereIn('id', $ids)->delete();

        if ($deleted === 0) {
            return back()->with('error', 'No se eliminó ninguna eliminatoria.');
        }

        return redirect()
            ->route('eliminations.index')
            ->with('status', $deleted === 1 ? 'Eliminatoria eliminada.' : "{$deleted} eliminatorias eliminadas.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'tournaments' => Tournament::query()->orderBy('name')->get(),
            'statuses' => Elimination::STATUSES,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?Elimination $elimination = null): array
    {
        $data = $request->validate([
            'tournament_id' => ['required', 'integer', 'exists:tournaments,id'],
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('eliminations', 'name')
                    ->where(fn ($query) => $query->where('tournament_id', $request->input('tournament_id')))
                    ->ignore($elimination?->id ?? 0),
            ],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'order' => ['nullable', 'integer', 'min:1', 'max:999'],
            'status' => ['required', Rule::in(array_keys(Elimination::STATUSES))],
        ], [
            'tournament_id.required' => 'El torneo es obligatorio.',
            'tournament_id.exists' => 'El torneo no es válido.',
            'name.required' => 'El nombre de la eliminatoria es obligatorio.',
            'name.max' => 'El nombre no puede superar 100 caracteres.',
            'name.unique' => 'Ya existe una eliminatoria con ese nombre en el torneo.',
            'start_date.date' => 'La fecha de inicio no es válida.',
            'end_date.date' => 'La fecha de fin no es válida.',
            'end_date.after_or_equal' => 'La fecha de fin debe ser igual o posterior a la de inicio.',
            'order.integer' => 'El orden debe ser un número entero.',
            'order.min' => 'El orden debe ser mayor que cero.',
            'status.required' => 'El estado es obligatorio.',
            'status.in' => 'El estado no es válido.',
        ]);

        $data['order'] = $data['order'] ?? 1;

        return $data;
    }
}
