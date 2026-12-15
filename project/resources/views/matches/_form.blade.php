@csrf

@if ($game->exists)
    @method('PUT')
@endif

@php
    $quadrangularScoreReadOnly = in_array((int) ($quadrangularStage ?? 0), [1, 2], true);
    $fieldClass = 'w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem] font-sans focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600';
@endphp

<div class="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2 xl:grid-cols-3">
    <div>
        <label for="tournament_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Torneo</label>
        <select id="tournament_id" name="tournament_id" required class="{{ $fieldClass }}">
            <option value="" disabled hidden>Selecciona un torneo</option>
            @foreach ($tournaments as $tournament)
                <option value="{{ $tournament->id }}" @selected(old('tournament_id', $game->tournament_id) == $tournament->id)>
                    {{ $tournament->name }}
                </option>
            @endforeach
        </select>
        @error('tournament_id')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="local_team_name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Equipo local</label>
        <x-searchable-input
            name="local_team_name"
            :value="$game->localTeam?->name"
            :options="$teamOptions->pluck('name')->all()"
            placeholder="Escribe o selecciona un equipo"
            add-label="Agregar equipo"
            help="Si el equipo no existe, se creará activo automáticamente."
            required
        />
    </div>

    <div>
        <label for="visitor_team_name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Equipo visitante</label>
        <x-searchable-input
            name="visitor_team_name"
            :value="$game->visitorTeam?->name"
            :options="$teamOptions->pluck('name')->all()"
            placeholder="Escribe o selecciona un equipo"
            add-label="Agregar equipo"
            help="Si el equipo no existe, se creará activo automáticamente."
            required
        />
    </div>

    <div>
        <label for="field_name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Sede o zona de juego</label>
        <x-searchable-input
            name="field_name"
            :value="$game->field?->name"
            :options="$fieldOptions->pluck('name')->all()"
            placeholder="Escribe o selecciona una sede"
            add-label="Agregar sede"
            help="Si la sede no existe, se creará automáticamente."
            required
        />
    </div>

    <div>
        <label for="date_time" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Fecha y hora</label>
        <input
            id="date_time"
            name="date_time"
            type="datetime-local"
            value="{{ old('date_time', $game->date_time?->format('Y-m-d\TH:i')) }}"
            required
            class="{{ $fieldClass }}"
        >
        @error('date_time')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="matchday" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Jornada</label>
        @if (in_array((int) ($quadrangularStage ?? 0), [1, 2], true))
            <input
                id="matchday"
                type="text"
                value="{{ (int) $quadrangularStage === 1 ? '1 — Semifinales' : '2 — Final' }}"
                class="{{ $fieldClass }}"
                readonly
            >
        @elseif (!empty($goldCupStageLabel))
            <input
                id="matchday"
                type="text"
                value="{{ $goldCupStageLabel }}"
                class="{{ $fieldClass }} bg-gray-100 text-gray-700 cursor-not-allowed"
                readonly
            >
            <input type="hidden" name="matchday" value="{{ $game->matchday }}">
        @else
            <input
                id="matchday"
                name="matchday"
                type="number"
                min="1"
                value="{{ old('matchday', $game->matchday) }}"
                class="{{ $fieldClass }}"
            >
        @endif
        @error('matchday')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="local_goals" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Goles del local</label>
        <input
            id="local_goals"
            @unless ($quadrangularScoreReadOnly) name="local_goals" @endunless
            type="number"
            min="0"
            max="999"
            value="{{ $quadrangularScoreReadOnly ? (in_array($game->status, ['in_progress', 'finished'], true) ? $game->local_goals : null) : old('local_goals', $game->local_goals) }}"
            class="{{ $fieldClass }}"
            @if ($quadrangularScoreReadOnly) readonly @else data-goals-input @endif
        >
        <span class="mt-1.5 block text-xs text-gray-500">{{ $quadrangularScoreReadOnly ? 'Captura el marcador en la cédula arbitral.' : 'Déjalo vacío si el partido aún no se ha jugado.' }}</span>
        @error('local_goals')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="visitor_goals" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Goles del visitante</label>
        <input
            id="visitor_goals"
            @unless ($quadrangularScoreReadOnly) name="visitor_goals" @endunless
            type="number"
            min="0"
            max="999"
            value="{{ $quadrangularScoreReadOnly ? (in_array($game->status, ['in_progress', 'finished'], true) ? $game->visitor_goals : null) : old('visitor_goals', $game->visitor_goals) }}"
            class="{{ $fieldClass }}"
            @if ($quadrangularScoreReadOnly) readonly @else data-goals-input @endif
        >
        @error('visitor_goals')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="status" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Estado</label>
        <select id="status" name="status" required class="{{ $fieldClass }}" data-status-select>
            @foreach (\App\Models\Game::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected(old('status', $game->status ?: 'scheduled') === $value)>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        <span id="goals-status-hint" class="mt-1.5 hidden text-xs text-amber-700">
            El marcador solo se captura cuando el partido está En juego o Finalizado. Si está Programado, Pospuesto o Cancelado, no aplica.
        </span>
        @error('status')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div class="md:col-span-2 xl:col-span-3">
        <label for="notes" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Notas</label>
        <textarea
            id="notes"
            name="notes"
            rows="4"
            class="{{ $fieldClass }}"
        >{{ old('notes', $game->notes) }}</textarea>
        @error('notes')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>
</div>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const status = document.querySelector('[data-status-select]');
    const goals = [...document.querySelectorAll('[data-goals-input]')];
    const hint = document.getElementById('goals-status-hint');

    if (!status || goals.length === 0) return;

    const blockedStatuses = ['scheduled', 'postponed', 'cancelled'];

    function syncGoals() {
        const blocked = blockedStatuses.includes(status.value);

        goals.forEach((input) => {
            input.disabled = blocked;
            input.classList.toggle('bg-gray-100', blocked);
            input.classList.toggle('cursor-not-allowed', blocked);

            if (blocked) {
                input.value = '';
            }
        });

        hint?.classList.toggle('hidden', !blocked);
    }

    status.addEventListener('change', syncGoals);
    syncGoals();
});
</script>
@endpush
