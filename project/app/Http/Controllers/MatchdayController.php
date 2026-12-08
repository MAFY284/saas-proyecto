<?php

namespace App\Http\Controllers;

use App\Models\Elimination;
use App\Models\Matchday;
use App\Models\Tournament;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MatchdayController extends Controller
{
    public function index(Request $request)
    {
        $search = mb_substr(trim((string) $request->get('q', '')), 0, 100);
        $tournamentId = (int) $request->get('tournament_id', 0);
        $eliminationId = (int) $request->get('elimination_id', 0);
        $status = (string) $request->get('status', '');

        if (! array_key_exists($status, Matchday::STATUSES)) {
            $status = '';
        }

        $matchdays = Matchday::query()
            ->with('elimination.tournament')
            ->withCount('games')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';

                $query->where(function ($query) use ($like) {
                    $query->where('name', 'like', $like)
                        ->orWhereHas('elimination', fn ($query) => $query->where('name', 'like', $like))
                        ->orWhereHas('elimination.tournament', fn ($query) => $query->where('name', 'like', $like));
                });
            })
            ->when($tournamentId > 0, fn ($query) => $query->whereHas(
                'elimination',
                fn ($query) => $query->where('tournament_id', $tournamentId)
            ))
            ->when($eliminationId > 0, fn ($query) => $query->where('elimination_id', $eliminationId))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('elimination_id')
            ->orderBy('order')
            ->orderBy('date')
            ->paginate(10)
            ->withQueryString();

        return view('matchdays.index', [
            'matchdays' => $matchdays,
            'search' => $search,
            'tournamentId' => $tournamentId,
            'eliminationId' => $eliminationId,
            'status' => $status,
            'tournaments' => Tournament::query()->orderBy('name')->get(),
            'eliminations' => $this->eliminationOptions(),
            'statuses' => Matchday::STATUSES,
        ]);
    }

    public function create(Request $request)
    {
        return view('matchdays.create', [
            'matchday' => new Matchday([
                'elimination_id' => (int) $request->get('elimination_id', 0) ?: null,
                'date' => now()->toDateString(),
                'order' => 1,
                'status' => 'scheduled',
            ]),
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request)
    {
        Matchday::query()->create($this->validatedData($request));

        return redirect()
            ->route('matchdays.index')
            ->with('status', 'Jornada creada.');
    }

    public function edit(Matchday $matchday)
    {
        return view('matchdays.edit', [
            'matchday' => $matchday,
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, Matchday $matchday)
    {
        $matchday->update($this->validatedData($request, $matchday));

        return redirect()
            ->route('matchdays.index')
            ->with('status', 'Jornada actualizada.');
    }

    public function destroy(Request $request, ?Matchday $matchday = null)
    {
        $ids = collect($request->input('ids', []))
            ->when($matchday?->id, fn ($ids, $id) => $ids->push($id))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return back()->with('error', 'Selecciona al menos una jornada.');
        }

        $hasGames = Matchday::query()
            ->whereIn('id', $ids)
            ->whereHas('games')
            ->exists();

        if ($hasGames) {
            return back()->with('error', 'No se pueden eliminar jornadas que ya tienen partidos registrados.');
        }

        $deleted = Matchday::query()->whereIn('id', $ids)->delete();

        if ($deleted === 0) {
            return back()->with('error', 'No se eliminó ninguna jornada.');
        }

        return redirect()
            ->route('matchdays.index')
            ->with('status', $deleted === 1 ? 'Jornada eliminada.' : "{$deleted} jornadas eliminadas.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'tournaments' => Tournament::query()->orderBy('name')->get(),
            'eliminations' => $this->eliminationOptions(),
            'statuses' => Matchday::STATUSES,
        ];
    }

    private function eliminationOptions(): Collection
    {
        return Elimination::query()
            ->with('tournament')
            ->orderBy('tournament_id')
            ->orderBy('order')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?Matchday $matchday = null): array
    {
        $data = $request->validate([
            'elimination_id' => ['required', 'integer', 'exists:eliminations,id'],
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('matchdays', 'name')
                    ->where(fn ($query) => $query->where('elimination_id', $request->input('elimination_id')))
                    ->ignore($matchday?->id ?? 0),
            ],
            'date' => ['required', 'date'],
            'order' => ['nullable', 'integer', 'min:1', 'max:999'],
            'status' => ['required', Rule::in(array_keys(Matchday::STATUSES))],
        ], [
            'elimination_id.required' => 'La eliminatoria es obligatoria.',
            'elimination_id.exists' => 'La eliminatoria no es válida.',
            'name.required' => 'El nombre de la jornada es obligatorio.',
            'name.max' => 'El nombre no puede superar 100 caracteres.',
            'name.unique' => 'Ya existe una jornada con ese nombre en la eliminatoria.',
            'date.required' => 'La fecha de la jornada es obligatoria.',
            'date.date' => 'La fecha de la jornada no es válida.',
            'order.integer' => 'El orden debe ser un número entero.',
            'order.min' => 'El orden debe ser mayor que cero.',
            'status.required' => 'El estado es obligatorio.',
            'status.in' => 'El estado no es válido.',
        ]);

        $data['order'] = $data['order'] ?? 1;

        $this->assertDateInsideElimination($data);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertDateInsideElimination(array $data): void
    {
        $elimination = Elimination::query()->find($data['elimination_id']);

        if (! $elimination) {
            return;
        }

        $date = Carbon::parse($data['date'])->startOfDay();

        if ($elimination->start_date && $date->lt($elimination->start_date)) {
            throw ValidationException::withMessages([
                'date' => 'La fecha de la jornada no puede ser anterior al inicio de la eliminatoria.',
            ]);
        }

        if ($elimination->end_date && $date->gt($elimination->end_date)) {
            throw ValidationException::withMessages([
                'date' => 'La fecha de la jornada no puede ser posterior al fin de la eliminatoria.',
            ]);
        }
    }
}
