@php
    $tournament = $tournament ?? null;
    $selectedFormat = old('format', $tournament?->isQuadrangular() ? 'quadrangular' : ($tournament?->format ?? 'league'));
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
            @if (request()->routeIs('tournaments.create'))
            min="{{ now('America/Mexico_City')->toDateString() }}"
            @endif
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
            @if (request()->routeIs('tournaments.create'))
                min="{{ now('America/Mexico_City')->toDateString() }}"
            @endif
            value="{{ old('end_date', $tournament?->end_date?->format('Y-m-d')) }}"
            class="{{ $fieldClass }}"
        >
        @error('end_date')
            <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div data-format-fields="quadrangular" class="col-span-full hidden">
        <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
            @if (!$tournament)
                @foreach (range(0, 3) as $position)
                    <div>
                        <label for="team_{{ $position }}" class="block text-sm font-semibold">
                            Equipo {{ $position + 1 }}
                        </label>
                        <select id="team_{{ $position }}" name="team_ids[{{ $position }}]"
                                class="{{ $fieldClass }}" data-quadrangular-required disabled>
                            <option value="" disabled @selected(!old('team_ids.' . $position))>
                                Selecciona un equipo
                            </option>
                            @foreach ($teams as $team)
                                <option value="{{ $team->id }}" @selected(old('team_ids.' . $position) == $team->id)>
                                    {{ $team->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('team_ids.' . $position)
                            <span class="text-xs text-red-700">{{ $message }}</span>
                        @enderror
                    </div>
                @endforeach
                @error('team_ids')
                    <span class="text-xs text-red-700">{{ $message }}</span>
                @enderror
                <div>
                    <label for="field_id" class="block text-sm font-semibold">Sede</label>
                    <select id="field_id" name="field_id" class="{{ $fieldClass }}" data-quadrangular-required disabled>
                        <option value="">Selecciona una cancha</option>
                        @foreach ($fields as $field)
                            <option value="{{ $field->id }}" @selected(old('field_id') == $field->id)>{{ $field->name }}</option>
                        @endforeach
                    </select>
                    @error('field_id')
                        <span class="text-xs text-red-700">{{ $message }}</span>
                    @enderror
                </div>
            @endif

            @php
                $schedule = $tournament?->quadrangularSchedule;
                $hours = [
                    'semifinal_1_time' => ['Semifinal 1', '12:00'],
                    'semifinal_2_time' => ['Semifinal 2', '14:00'],
                    'final_time' => ['Final', '16:00'],
                ];
            @endphp
            @foreach ($hours as $name => [$label, $default])
                @if ($name === 'semifinal_1_time')
                    <h3 class="col-span-full text-sm font-semibold text-gray-800">
                        Jornada 1 — Semifinales
                    </h3>
                @elseif ($name === 'final_time')
                    <h3 class="col-span-full text-sm font-semibold text-gray-800">
                        Jornada 2 — Final
                    </h3>
                @endif
                <div>
                    <label for="{{ $name }}" class="block text-sm font-semibold">{{ $label }}</label>
                    <input id="{{ $name }}" name="{{ $name }}" type="time" class="{{ $fieldClass }}"
                        value="{{ old($name, substr((string) ($schedule?->{$name} ?? $default), 0, 5)) }}"
                        data-quadrangular-required disabled>
                    @error($name)
                        <span class="text-xs text-red-700">{{ $message }}</span>
                    @enderror
                </div>
            @endforeach
        </div>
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
            const startDate = document.getElementById('start_date');
            const endDate = document.getElementById('end_date');
            const quadrangularInputs = document.querySelectorAll('[data-quadrangular-required]');
            const autoTeams = {
                quadrangular: 4,
            };

            function updateFormatFields() {
                const value = formatSelect?.value ?? '';

                const isQuadrangular = value === 'quadrangular';
                quadrangularInputs.forEach((input) => {
                    input.disabled = !isQuadrangular;
                    input.required = isQuadrangular && !input.hasAttribute('data-optional-team');
                });

                startDate.required = isQuadrangular;
                endDate.required = isQuadrangular;
                endDate.readOnly = isQuadrangular;
                if (isQuadrangular) {
                    endDate.value = startDate.value;
                }

                fields.forEach((field) => {
                    const visible = (field.dataset.formatFields ?? '').split(' ').includes(value);
                    field.classList.toggle('hidden', !visible);
                });

                if (teamsCount && autoTeams[value] && !teamsCount.value) {
                    teamsCount.value = autoTeams[value];
                }
            }
            
            const semifinal1 = document.querySelector('[name="semifinal_1_time"]');
            const semifinal2 = document.querySelector('[name="semifinal_2_time"]');
            const finalTime = document.querySelector('[name="final_time"]');

            function minutesSinceMidnight(time) {
                const [hours, minutes] = time.split(':').map(Number);
                return hours * 60 + minutes;
            }

            function validateGap(earlier, later, message) {
                const tooEarly = earlier.value && later.value
                    && minutesSinceMidnight(later.value) - minutesSinceMidnight(earlier.value) < 120;

                later.setCustomValidity(tooEarly ? message : '');
            }

            function validateSchedule() {
                validateGap(semifinal1, semifinal2,
                    'La Semifinal 2 debe comenzar al menos 2 horas después de la Semifinal 1.');
                validateGap(semifinal2, finalTime,
                    'La Final debe comenzar al menos 2 horas después de la Semifinal 2.');
            }

            [semifinal1, semifinal2, finalTime].forEach((input) => {
                input.addEventListener('input', validateSchedule);
                input.addEventListener('change', () => {
                    validateSchedule();
                    if (!semifinal2.reportValidity()) return;
                    finalTime.reportValidity();
                });
            });

            validateSchedule();

            formatSelect?.addEventListener('change', updateFormatFields);
            startDate.addEventListener('change', updateFormatFields);
            updateFormatFields();
        });
    </script>
@endpush
