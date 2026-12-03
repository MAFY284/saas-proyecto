@php
    $tournament = $tournament ?? null;
    $selectedFormat = old('format', $tournament?->format ?? 'league');
    $isLegacyFormat = $tournament?->exists && ! array_key_exists($selectedFormat, $formats);
    $fieldClass = 'w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem] font-sans focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600';
@endphp

@csrf

@if ($tournament?->exists)
    @method('PUT')
@endif

<div class="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2 xl:grid-cols-3">
    <div>
        <label for="league_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Liga asociada</label>
        <select id="league_id" name="league_id" required class="{{ $fieldClass }}">
            <option value="" disabled hidden @selected(! old('league_id', $tournament?->league_id))>Selecciona una liga</option>
            @foreach ($leagues as $league)
                <option value="{{ $league->id }}" @selected(old('league_id', $tournament?->league_id) == $league->id)>
                    {{ $league->name }}
                </option>
            @endforeach
        </select>
        @error('league_id')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Nombre del torneo</label>
        <input
            id="name"
            name="name"
            type="text"
            value="{{ old('name', $tournament?->name) }}"
            required
            class="{{ $fieldClass }}"
        >
        @error('name')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="season" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Temporada</label>
        <input
            id="season"
            name="season"
            type="text"
            placeholder="Ej. 2026-I"
            value="{{ old('season', $tournament?->season) }}"
            class="{{ $fieldClass }}"
        >
        @error('season')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="format" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Tipo de torneo</label>
        <select id="format" name="format" required class="{{ $fieldClass }}">
            @if ($isLegacyFormat)
                <option value="" disabled selected>
                    {{ $tournament->formatLabel() }} (tipo anterior, selecciona uno nuevo)
                </option>
            @endif
            @foreach ($formats as $value => $label)
                <option value="{{ $value }}" @selected($selectedFormat === $value)>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        <span class="mt-1.5 block text-xs text-gray-500">El tipo define qué campos de estructura se muestran.</span>
        @error('format')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="teams_count" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Número de equipos</label>
        <input
            id="teams_count"
            name="teams_count"
            type="number"
            min="2"
            max="128"
            value="{{ old('teams_count', $tournament?->teams_count) }}"
            placeholder="Ej. 16"
            class="{{ $fieldClass }}"
        >
        @error('teams_count')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div data-format-fields="group_stage" class="hidden">
        <label for="groups_count" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Número de grupos</label>
        <input
            id="groups_count"
            name="groups_count"
            type="number"
            min="1"
            max="32"
            value="{{ old('groups_count', $tournament?->groups_count) }}"
            placeholder="Ej. 4"
            class="{{ $fieldClass }}"
        >
        @error('groups_count')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div data-format-fields="group_stage" class="hidden">
        <label for="qualifiers_per_group" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Clasificados por grupo</label>
        <input
            id="qualifiers_per_group"
            name="qualifiers_per_group"
            type="number"
            min="1"
            max="32"
            value="{{ old('qualifiers_per_group', $tournament?->qualifiers_per_group) }}"
            placeholder="Ej. 2"
            class="{{ $fieldClass }}"
        >
        <span class="mt-1.5 block text-xs text-gray-500">Cuántos equipos avanzan de cada grupo.</span>
        @error('qualifiers_per_group')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div data-format-fields="knockout cup" class="hidden">
        <label for="rounds_count" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Número de rondas</label>
        <input
            id="rounds_count"
            name="rounds_count"
            type="number"
            min="1"
            max="20"
            value="{{ old('rounds_count', $tournament?->rounds_count) }}"
            placeholder="Ej. 5"
            class="{{ $fieldClass }}"
        >
        @error('rounds_count')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div data-format-fields="league knockout cup group_stage quadrangular" class="hidden">
        <input type="hidden" name="has_return_leg" value="0">
        <label class="inline-flex items-center gap-2 pt-7 text-[0.9rem] font-semibold text-gray-700">
            <input
                id="has_return_leg"
                name="has_return_leg"
                type="checkbox"
                value="1"
                class="rounded border-gray-300"
                @checked((string) old('has_return_leg', $tournament?->has_return_leg ?? false) === '1')
            >
            Partidos de ida y vuelta
        </label>
        @error('has_return_leg')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="start_date" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Fecha de inicio</label>
        <input
            id="start_date"
            name="start_date"
            type="date"
            value="{{ old('start_date', $tournament?->start_date?->format('Y-m-d')) }}"
            class="{{ $fieldClass }}"
        >
        @error('start_date')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="end_date" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Fecha de fin</label>
        <input
            id="end_date"
            name="end_date"
            type="date"
            value="{{ old('end_date', $tournament?->end_date?->format('Y-m-d')) }}"
            class="{{ $fieldClass }}"
        >
        @error('end_date')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div>
        <label for="status" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Estado</label>
        <select id="status" name="status" required class="{{ $fieldClass }}">
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(old('status', $tournament?->status ?? 'draft') === $value)>
                    {{ $label }}
                </option>
            @endforeach
        </select>
        @error('status')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const formatSelect = document.getElementById('format');
            const fields = [...document.querySelectorAll('[data-format-fields]')];
            const teamsCount = document.getElementById('teams_count');
            const autoTeams = {
                quadrangular: 4,
            };

            function updateFormatFields() {
                const value = formatSelect?.value ?? '';

                fields.forEach((field) => {
                    const visible = (field.dataset.formatFields ?? '').split(' ').includes(value);
                    field.classList.toggle('hidden', !visible);
                });

                if (teamsCount && autoTeams[value] && !teamsCount.value) {
                    teamsCount.value = autoTeams[value];
                }
            }

            formatSelect?.addEventListener('change', updateFormatFields);
            updateFormatFields();
        });
    </script>
@endpush
