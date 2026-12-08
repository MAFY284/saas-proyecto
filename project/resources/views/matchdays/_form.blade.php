@csrf
@if ($matchday->exists) @method('PUT') @endif

@php
    $fieldClass = 'w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem] font-sans focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600';
    $selectedEliminationId = (int) old('elimination_id', $matchday->elimination_id);
    $selectedElimination = $eliminations->firstWhere('id', $selectedEliminationId);
    $selectedTournamentId = $selectedElimination?->tournament_id;
@endphp

<div class="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2 xl:grid-cols-3">
    <div>
        <label for="tournament_filter" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Torneo</label>
        <select id="tournament_filter" class="{{ $fieldClass }}">
            <option value="">Selecciona un torneo</option>
            @foreach ($tournaments as $tournament)
                <option value="{{ $tournament->id }}" @selected((int) $selectedTournamentId === $tournament->id)>
                    {{ $tournament->name }}
                </option>
            @endforeach
        </select>
        <span class="mt-1.5 block text-xs text-gray-500">Filtra las eliminatorias disponibles.</span>
    </div>

    <div>
        <label for="elimination_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Eliminatoria</label>
        <select id="elimination_id" name="elimination_id" required class="{{ $fieldClass }}">
            <option value="" disabled hidden @selected($selectedEliminationId === 0)>Selecciona una eliminatoria</option>
            @foreach ($eliminations as $elimination)
                <option
                    value="{{ $elimination->id }}"
                    data-tournament="{{ $elimination->tournament_id }}"
                    @selected($selectedEliminationId === $elimination->id)
                >
                    {{ $elimination->tournament->name ?? 'Sin torneo' }} · {{ $elimination->name }}
                </option>
            @endforeach
        </select>
        <span id="no-eliminations" class="mt-1.5 hidden text-xs text-amber-700">Este torneo no tiene eliminatorias. Crea una primero.</span>
        @error('elimination_id')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>

    <div>
        <label for="name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Nombre de la jornada</label>
        <input id="name" name="name" type="text" value="{{ old('name', $matchday->name) }}" placeholder="Ej. Jornada 1" required class="{{ $fieldClass }}">
        <span class="mt-1.5 block text-xs text-gray-500">Debe ser único dentro de la eliminatoria.</span>
        @error('name')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>

    <div>
        <label for="date" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Fecha</label>
        <input id="date" name="date" type="date" value="{{ old('date', $matchday->date?->format('Y-m-d')) }}" required class="{{ $fieldClass }}">
        <span class="mt-1.5 block text-xs text-gray-500">Debe estar dentro de las fechas de la eliminatoria.</span>
        @error('date')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>

    <div>
        <label for="order" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Orden</label>
        <input id="order" name="order" type="number" min="1" max="999" value="{{ old('order', $matchday->order ?? 1) }}" class="{{ $fieldClass }}">
        @error('order')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>

    <div>
        <label for="status" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Estado</label>
        <select id="status" name="status" required class="{{ $fieldClass }}">
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(old('status', $matchday->status ?? 'scheduled') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('status')<span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>@enderror
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const tournament = document.getElementById('tournament_filter');
    const elimination = document.getElementById('elimination_id');
    const emptyHint = document.getElementById('no-eliminations');

    if (!tournament || !elimination) return;

    const eliminationOptions = [...elimination.options].slice(1);

    function filterEliminations(resetSelection = false) {
        const tournamentId = tournament.value;
        let visible = 0;
        let selectedVisible = false;

        eliminationOptions.forEach((option) => {
            const matches = tournamentId === '' || option.dataset.tournament === tournamentId;
            option.hidden = !matches;
            option.disabled = !matches;

            if (matches) {
                visible++;

                if (option.selected) {
                    selectedVisible = true;
                }
            }
        });

        if (resetSelection && !selectedVisible) {
            elimination.value = '';
        }

        emptyHint?.classList.toggle('hidden', tournamentId === '' || visible > 0);
    }

    tournament.addEventListener('change', () => filterEliminations(true));
    filterEliminations();
});
</script>
@endpush
