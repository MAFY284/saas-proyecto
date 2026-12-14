@php
    $tournament = $tournament ?? null;
    $teams = $teams ?? \App\Models\Team::where('is_active', true)->with(['league', 'field'])->orderBy('name')->get();
    $fields = $fields ?? \App\Models\Field::orderBy('name')->get();

    $assignedGroupTeamIds = $tournament?->exists && \Illuminate\Support\Facades\Schema::hasTable('tournament_teams')
        ? \Illuminate\Support\Facades\DB::table('tournament_teams')
            ->where('tournament_id', $tournament->id)
            ->orderBy('id')
            ->pluck('team_id')
            ->map(fn ($id) => (int) $id)
            ->all()
        : [];

    $hasSavedGroupTeams = ! empty($assignedGroupTeamIds);
    $groupTeamsLocked = (bool) ($tournament?->exists && $hasSavedGroupTeams);

    $selectedGroupTeamIds = $hasSavedGroupTeams
        ? $assignedGroupTeamIds
        : collect(old('team_ids', []))
            ->map(fn ($id) => (int) $id)
            ->all();

    $selectedTeams = collect(old('team_ids', $tournament?->exists ? \Illuminate\Support\Facades\DB::table('tournament_teams')->where('tournament_id', $tournament->id)->pluck('team_id')->all() : []))->map(fn ($id) => (int) $id)->all();
    $selectedFields = collect(old('field_ids', $tournament?->exists ? \Illuminate\Support\Facades\DB::table('tournament_fields')->where('tournament_id', $tournament->id)->pluck('field_id')->all() : []))->map(fn ($id) => (int) $id)->all();
    $selectedFormat = old('format', $tournament?->isQuadrangular() ? 'quadrangular' : ($tournament?->format ?? 'league'));
    $isLegacyFormat = $tournament?->exists && ! array_key_exists($selectedFormat, $formats);
    $lockedStatuses = ['active', 'finished'];
    $isLocked = in_array($tournament?->status ?? null, $lockedStatuses, true);
    $currentStatus = $tournament?->exists ? ($tournament->status ?? 'draft') : 'draft';
    $fieldClass = 'w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem] font-sans focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500';

    $selectedGroupsCount = $groupTeamsLocked && $tournament?->groups_count
        ? (int) $tournament->groups_count
        : (int) old('groups_count', $tournament?->groups_count ?? 2);
@endphp

@csrf

@if ($tournament?->exists)
    @method('PUT')
@endif

{{-- Valores por defecto únicamente cuando se selecciona Fase de grupos --}}
<input
    id="gs_hidden_return_leg"
    type="hidden"
    name="has_return_leg"
    value="0"
    @disabled($selectedFormat !== 'group_stage')
>
<input
    id="gs_hidden_qualifiers"
    type="hidden"
    name="qualifiers_per_group"
    value="{{ old('qualifiers_per_group', $tournament?->qualifiers_per_group ?? 2) ?: 2 }}"
    @disabled($selectedFormat !== 'group_stage')
>

@if ($isLocked)
    <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-2.5 text-sm font-medium text-amber-800">
        @if (($tournament?->status ?? null) === 'finished')
            Este torneo está finalizado y no se permite editarlo.
        @else
            Este torneo está activo y no se permite editarlo.
        @endif
    </div>
@endif

<div id="client-form-error" class="mb-4 hidden rounded-lg border border-red-300 bg-red-50 px-3.5 py-2.5 text-sm font-medium text-red-700"></div>

<fieldset @disabled($isLocked) class="min-w-0 border-0 p-0">
    <div class="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2 xl:grid-cols-3">
        <div>
            <label for="league_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Liga asociada</label>
            <select id="league_id" name="league_id" required @disabled($isLocked) class="{{ $fieldClass }}">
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
                maxlength="150"
                value="{{ old('name', $tournament?->name) }}"
                required
                @disabled($isLocked)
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
                maxlength="50"
                placeholder="Ej. 2026-I"
                value="{{ old('season', $tournament?->season) }}"
                @disabled($isLocked)
                class="{{ $fieldClass }}"
            >
            @error('season')
                <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div>
            <label for="format" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Tipo de torneo</label>
            <select id="format" name="format" required @disabled($isLocked) class="{{ $fieldClass }}">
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

        <div id="teams-count-field">
            <label for="teams_count" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Número de equipos</label>
            <input
                id="teams_count"
                name="teams_count"
                type="number"
                min="2"
                max="128"
                value="{{ old('teams_count', $tournament?->teams_count) }}"
                placeholder="Ej. 16"
                @disabled($isLocked || $selectedFormat === 'group_stage')
                class="{{ $fieldClass }}"
            >
            @error('teams_count')
                <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div id="return-leg-field" data-format-fields="league knockout cup quadrangular" class="hidden">
            <input id="has_return_leg_fallback" type="hidden" name="has_return_leg" value="0" @disabled($selectedFormat === 'group_stage')>
            <label class="inline-flex items-center gap-2 pt-7 text-[0.9rem] font-semibold text-gray-700">
                <input
                    id="has_return_leg"
                    name="has_return_leg"
                    type="checkbox"
                    value="1"
                    class="rounded border-gray-300"
                    @disabled($isLocked || $selectedFormat === 'group_stage')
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
                required
                value="{{ old('start_date', $tournament?->start_date?->format('Y-m-d')) }}"
                @disabled($isLocked)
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
                required
                value="{{ old('end_date', $tournament?->end_date?->format('Y-m-d')) }}"
                @disabled($isLocked)
                class="{{ $fieldClass }}"
            >
            @error('end_date')
                <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        {{-- Espaciador tras fechas para que el Estado de Fase de grupos caiga en la primera columna debajo de Tipo de torneo --}}
        <div data-format-fields="group_stage" class="hidden xl:block"></div>

        {{-- Estado exclusivo para Fase de grupos en su posición original --}}
        <div data-format-fields="group_stage" class="hidden">
            <label for="status_group_stage" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Estado</label>
            <select id="status_group_stage" name="status" required disabled class="{{ $fieldClass }}">
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(old('status', $currentStatus) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('status')
                <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div id="qualifiers-per-group-field" class="hidden">
            <label for="qualifiers_per_group" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Clasificados por grupo</label>
            <input
                id="qualifiers_per_group"
                name="qualifiers_per_group"
                type="number"
                min="1"
                max="32"
                value="{{ old('qualifiers_per_group', $tournament?->qualifiers_per_group ?? 2) }}"
                placeholder="Ej. 2"
                @disabled($isLocked)
                class="{{ $fieldClass }}"
            >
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
                @disabled($isLocked)
                class="{{ $fieldClass }}"
            >
            @error('rounds_count')
                <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div data-format-fields="knockout" class="hidden">
            <label for="game_time" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Hora de juego</label>
            <input
                id="game_time"
                name="game_time"
                type="time"
                value="{{ old('game_time', $tournament?->game_time ? substr((string) $tournament->game_time, 0, 5) : '12:00') }}"
                @disabled($isLocked)
                class="{{ $fieldClass }}"
            >
            @error('game_time')
                <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        @if (! $tournament)
            @foreach (range(0, 3) as $position)
                <div data-format-fields="quadrangular" class="hidden">
                    <label for="team_{{ $position }}" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">
                        Equipo {{ $position + 1 }}
                    </label>
                    <select id="team_{{ $position }}" name="team_ids[{{ $position }}]"
                            class="{{ $fieldClass }}" data-quadrangular-required disabled>
                        <option value="" disabled @selected(! old('team_ids.' . $position))>
                            Selecciona un equipo
                        </option>
                        @foreach ($teams as $team)
                            <option value="{{ $team->id }}" @selected(old('team_ids.' . $position) == $team->id)>
                                {{ $team->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('team_ids.' . $position)
                        <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
                    @enderror
                </div>
            @endforeach

            <div data-format-fields="quadrangular" class="hidden">
                <label for="field_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Sede</label>
                <select id="field_id" name="field_id" class="{{ $fieldClass }}" data-quadrangular-required disabled>
                    <option value="">Selecciona una cancha</option>
                    @foreach ($fields as $field)
                        <option value="{{ $field->id }}" @selected(old('field_id') == $field->id)>{{ $field->name }}</option>
                    @endforeach
                </select>
                @error('field_id')
                    <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
                @enderror
                @error('team_ids')
                    <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
                @enderror
            </div>
        @endif

        @php
            $schedule = ($selectedFormat === 'quadrangular' && \Illuminate\Support\Facades\Schema::hasTable('quadrangular_schedules'))
                ? $tournament?->quadrangularSchedule
                : null;
        @endphp

        <div data-format-fields="quadrangular" class="col-span-full hidden pt-1">
            <h3 class="text-sm font-semibold text-gray-800">Jornada 1 — Semifinales</h3>
        </div>

        <div data-format-fields="quadrangular" class="hidden">
            <label for="semifinal_1_time" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Semifinal 1</label>
            <input id="semifinal_1_time" name="semifinal_1_time" type="time" class="{{ $fieldClass }}"
                value="{{ old('semifinal_1_time', substr((string) ($schedule?->semifinal_1_time ?? '12:00'), 0, 5)) }}"
                data-quadrangular-required disabled>
            @error('semifinal_1_time')
                <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div data-format-fields="quadrangular" class="hidden">
            <label for="semifinal_2_time" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Semifinal 2</label>
            <input id="semifinal_2_time" name="semifinal_2_time" type="time" class="{{ $fieldClass }}"
                value="{{ old('semifinal_2_time', substr((string) ($schedule?->semifinal_2_time ?? '14:00'), 0, 5)) }}"
                data-quadrangular-required disabled>
            @error('semifinal_2_time')
                <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div data-format-fields="quadrangular" class="col-span-full hidden pt-1">
            <h3 class="text-sm font-semibold text-gray-800">Jornada 2 — Final</h3>
        </div>

        <div data-format-fields="quadrangular" class="hidden">
            <label for="final_time" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Final</label>
            <input id="final_time" name="final_time" type="time" class="{{ $fieldClass }}"
                value="{{ old('final_time', substr((string) ($schedule?->final_time ?? '16:00'), 0, 5)) }}"
                data-quadrangular-required disabled>
            @error('final_time')
                <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div id="league-teams-and-fields-section" data-format-fields="knockout" class="col-span-full hidden">
            <div class="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2">
                <div id="league-teams-box" class="hidden">
                    <label class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Equipos participantes</label>
                    <div class="w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem]">
                        <div id="relampago-teams-list" class="space-y-2">
                            @foreach ($teams as $team)
                                @php
                                    $teamField = $team->field ?? $fields->firstWhere('id', $team->field_id);
                                    $teamLeagueName = $team->league?->name ?? 'Sin liga';
                                    $teamFieldName = $teamField?->name ?? 'Sin sede';
                                @endphp
                                <label
                                    data-team-option
                                    data-league-id="{{ $team->league_id ?? '' }}"
                                    data-field-id="{{ $team->field_id ?? '' }}"
                                    class="hidden items-center justify-between gap-2 text-[0.9rem] font-semibold text-gray-700"
                                >
                                    <span class="inline-flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            name="team_ids[]"
                                            value="{{ $team->id }}"
                                            class="rounded border-gray-300"
                                            @disabled($isLocked)
                                            @checked(in_array((int) $team->id, $selectedTeams, true))
                                        >
                                        <span>{{ $team->name }}</span>
                                    </span>
                                    <span class="text-xs font-normal text-gray-500">
                                        {{ $teamLeagueName }} · {{ $teamFieldName }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        <span id="relampago-no-teams" class="block text-xs text-gray-500">
                            Selecciona una liga para ver sus equipos.
                        </span>
                    </div>
                    @error('team_ids')
                        <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
                    @enderror
                </div>

                <div id="league-team-fields-box" class="hidden">
                    <label class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Sedes de equipos</label>
                    <div class="w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem]">
                        <div id="team-fields-list" class="space-y-2">
                            @foreach ($fields as $field)
                                <label
                                    data-field-option
                                    data-field-id="{{ $field->id }}"
                                    class="hidden items-center gap-2 text-[0.9rem] font-semibold text-gray-700"
                                >
                                    <input
                                        type="checkbox"
                                        name="field_ids[]"
                                        value="{{ $field->id }}"
                                        class="rounded border-gray-300"
                                        @disabled($isLocked)
                                        @checked(in_array((int) $field->id, $selectedFields, true))
                                    >
                                    <span>{{ $field->name }}</span>
                                </label>
                            @endforeach
                        </div>
                        <span id="no-team-fields" class="block text-xs text-gray-500">
                            Selecciona una liga o equipo con sede asignada.
                        </span>
                    </div>
                    @error('field_ids')
                        <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
                    @enderror
                </div>
            </div>
        </div>

        {{-- Estado original para Liga, Relámpago, Copa y Cuadrangular --}}
        <div id="default-status-container" class="col-span-full">
            <div class="max-w-md">
                <label for="status" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Estado</label>
                <select id="status" name="status" required class="{{ $fieldClass }}">
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $currentStatus) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('status')
                    <span class="mt-1.5 block text-xs text-red-700">{{ $message }}</span>
                @enderror
            </div>
        </div>
    </div>

    <div id="group-stage-panel" class="{{ $selectedFormat === 'group_stage' ? '' : 'hidden' }} mt-8 space-y-6 border-t border-gray-200 pt-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-base font-bold text-gray-900">Fase de grupos</h3>
            @if ($tournament?->exists && \Illuminate\Support\Facades\Route::has('tournaments.groups-knockout'))
                <a
                    href="{{ route('tournaments.groups-knockout', ['tournament_id' => $tournament->id]) }}"
                    class="text-sm font-semibold text-blue-600 hover:underline"
                >
                    Ver tablero completo
                </a>
            @endif
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-bold uppercase tracking-wide text-gray-700">Equipos participantes</span>
                    @if ($groupTeamsLocked)
                        <span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600">Bloqueado</span>
                    @endif
                </div>

                @if (! $groupTeamsLocked && ! $isLocked)
                    <button
                        type="button"
                        id="btn-gs-toggle-all"
                        class="rounded-md border border-gray-300 bg-white px-2.5 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-50"
                    >
                        Seleccionar todos
                    </button>
                @endif
            </div>

            <p id="gs-select-league-hint" class="py-2 text-xs text-gray-500">
                Selecciona una Liga asociada para mostrar los equipos disponibles.
            </p>

            <p id="gs-league-empty" class="hidden py-2 text-xs text-gray-500">
                No hay equipos activos registrados en esta liga.
            </p>

            <div id="gs-teams-grid" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach ($teams as $team)
                    @php
                        $isCheckedGs = in_array((int) $team->id, $selectedGroupTeamIds, true);
                        $teamMatchesLeague = ! empty(old('league_id', $tournament?->league_id))
                            && (empty($team->league_id) || (string) $team->league_id === (string) old('league_id', $tournament?->league_id));
                        $shouldShowGs = $groupTeamsLocked ? $isCheckedGs : $teamMatchesLeague;
                    @endphp
                    <label
                        data-gs-team-item
                        data-team-league="{{ $team->league_id ?? '' }}"
                        data-team-locked-selected="{{ ($groupTeamsLocked && $isCheckedGs) ? '1' : '0' }}"
                        class="{{ $shouldShowGs ? 'flex' : 'hidden' }} items-center gap-2.5 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-800 {{ ($groupTeamsLocked || $isLocked) ? 'cursor-not-allowed bg-gray-50 opacity-80' : 'cursor-pointer' }}"
                    >
                        <input
                            type="checkbox"
                            @if (! $groupTeamsLocked && ! $isLocked) name="team_ids[]" @endif
                            value="{{ $team->id }}"
                            data-gs-team-checkbox
                            @checked($isCheckedGs)
                            @disabled($groupTeamsLocked || $isLocked)
                            class="rounded border-gray-300"
                        >
                        <span>{{ $team->name }}</span>
                    </label>
                @endforeach
            </div>

            @error('team_ids')
                <span class="mt-2 block text-xs font-semibold text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <label for="groups_count" class="mb-1.5 block text-xs font-bold uppercase tracking-wide text-gray-700">
                Grupos
            </label>
            <select
                id="groups_count"
                name="groups_count"
                @disabled($groupTeamsLocked || $isLocked)
                class="w-48 rounded-lg border border-gray-300 px-3 py-2 text-sm {{ ($groupTeamsLocked || $isLocked) ? 'cursor-not-allowed bg-gray-100 text-gray-600' : 'bg-white text-gray-800' }}"
            >
                @foreach ([2, 3, 4] as $count)
                    <option value="{{ $count }}" @selected($selectedGroupsCount === $count)>
                        {{ $count }} grupos
                    </option>
                @endforeach
            </select>
            @if ($groupTeamsLocked || $isLocked)
                <input type="hidden" name="groups_count" value="{{ $selectedGroupsCount }}">
            @endif
            @error('groups_count')
                <span class="mt-1.5 block text-xs font-semibold text-red-700">{{ $message }}</span>
            @enderror
        </div>
    </div>
</fieldset>

<script>
    (() => {
        const initTournamentLeagueFilter = () => {
            const isLocked = @json($isLocked);
            const isGroupTeamsLocked = @json($groupTeamsLocked);
            const form = document.getElementById('tournament-form') || document.querySelector('form');
            const formatSelect = document.getElementById('format');
            const leagueSelect = document.getElementById('league_id');
            const errorBox = document.getElementById('client-form-error');
            const fields = [...document.querySelectorAll('[data-format-fields]')];
            const relampagoTeamsBox = document.getElementById('league-teams-box');
            const relampagoFieldsBox = document.getElementById('league-team-fields-box');
            const teamOptions = [...document.querySelectorAll('[data-team-option]')];
            const fieldOptions = [...document.querySelectorAll('[data-field-option]')];
            const noTeamsMsg = document.getElementById('relampago-no-teams');
            const noTeamFieldsMsg = document.getElementById('no-team-fields');
            const teamsCountBox = document.getElementById('teams-count-field');
            const teamsCount = document.getElementById('teams_count');
            const roundsInput = document.getElementById('rounds_count');
            const defaultStatusContainer = document.getElementById('default-status-container');
            const statusSelect = document.getElementById('status');
            const groupStageStatusSelect = document.getElementById('status_group_stage');
            const gameTimeInput = document.getElementById('game_time');
            const returnLegField = document.getElementById('return-leg-field');
            const returnLegFallback = document.getElementById('has_return_leg_fallback');
            const returnLegInput = document.getElementById('has_return_leg');
            const qualifiersField = document.getElementById('qualifiers-per-group-field');
            const qualifiersInput = document.getElementById('qualifiers_per_group');
            const gsHiddenReturnLeg = document.getElementById('gs_hidden_return_leg');
            const gsHiddenQualifiers = document.getElementById('gs_hidden_qualifiers');
            const startDate = document.getElementById('start_date');
            const endDate = document.getElementById('end_date');
            const quadrangularInputs = document.querySelectorAll('[data-quadrangular-required]');
            const gsPanel = document.getElementById('group-stage-panel');
            const gsHintMsg = document.getElementById('gs-select-league-hint');
            const gsEmptyMsg = document.getElementById('gs-league-empty');
            const gsToggleAllBtn = document.getElementById('btn-gs-toggle-all');
            const groupsCountSelect = document.getElementById('groups_count');
            const teamSelectorFormats = ['knockout'];
            const maxTeamsPerGroup = 4;
            const autoTeams = {
                quadrangular: 4,
            };

            function hideError() {
                if (errorBox) {
                    errorBox.textContent = '';
                    errorBox.classList.add('hidden');
                }
            }

            function showError(message) {
                if (errorBox) {
                    errorBox.textContent = message;
                    errorBox.classList.remove('hidden');
                    errorBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                } else {
                    alert(message);
                }
            }

            function getGsVisibleCheckboxes() {
                return [...document.querySelectorAll('[data-gs-team-item]')]
                    .filter((item) => !item.classList.contains('hidden'))
                    .map((item) => item.querySelector('[data-gs-team-checkbox]'))
                    .filter(Boolean);
            }

            function syncGsToggleAllLabel() {
                if (!gsToggleAllBtn) return;
                const boxes = getGsVisibleCheckboxes();
                if (!boxes.length || isGroupTeamsLocked || isLocked) {
                    gsToggleAllBtn.textContent = 'Seleccionar todos';
                    gsToggleAllBtn.disabled = true;
                    gsToggleAllBtn.classList.add('opacity-50', 'cursor-not-allowed');
                    return;
                }
                gsToggleAllBtn.disabled = false;
                gsToggleAllBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                const allChecked = boxes.every((cb) => cb.checked);
                gsToggleAllBtn.textContent = allChecked ? 'Deseleccionar todos' : 'Seleccionar todos';
            }

            function syncGroupStageTeamsByLeague(clearPrevious = false) {
                if (isGroupTeamsLocked) {
                    if (gsHintMsg) gsHintMsg.classList.add('hidden');
                    if (gsEmptyMsg) gsEmptyMsg.classList.add('hidden');
                    syncGsToggleAllLabel();
                    return;
                }

                const leagueId = String(leagueSelect?.value || '').trim();
                const hasLeague = leagueId !== '';
                let visibleCount = 0;

                document.querySelectorAll('[data-gs-team-item]').forEach((item) => {
                    const teamLeague = String(item.dataset.teamLeague ?? '').trim();
                    const matchesLeague = hasLeague && (teamLeague === '' || teamLeague === leagueId);

                    item.classList.toggle('hidden', !matchesLeague);
                    item.classList.toggle('flex', matchesLeague);

                    const cb = item.querySelector('[data-gs-team-checkbox]');
                    if (cb) {
                        cb.disabled = isLocked || !matchesLeague;
                        if (!matchesLeague || clearPrevious) {
                            cb.checked = false;
                        }
                    }

                    if (matchesLeague) {
                        visibleCount++;
                    }
                });

                if (gsHintMsg) {
                    gsHintMsg.classList.toggle('hidden', hasLeague);
                }

                if (gsEmptyMsg) {
                    gsEmptyMsg.classList.toggle('hidden', !hasLeague || visibleCount > 0);
                }

                syncGsToggleAllLabel();
            }

            function syncTeamFields() {
                const currentFormat = formatSelect?.value ?? '';
                const selectedLeague = String(leagueSelect?.value ?? '').trim();
                const usesTeamSelector = teamSelectorFormats.includes(currentFormat) && selectedLeague !== '';
                const activeFieldIds = new Set();

                if (usesTeamSelector) {
                    teamOptions.forEach((option) => {
                        const isVisible = !option.classList.contains('hidden');
                        const checkbox = option.querySelector('input[type="checkbox"]');
                        const fieldId = String(option.dataset.fieldId ?? '').trim();

                        if (isVisible && fieldId !== '') {
                            activeFieldIds.add(fieldId);
                        }

                        if (checkbox && checkbox.checked && fieldId !== '') {
                            activeFieldIds.add(fieldId);
                        }
                    });
                }

                let shownFields = 0;

                fieldOptions.forEach((fieldOpt) => {
                    const fid = String(fieldOpt.dataset.fieldId ?? '').trim();
                    const show = usesTeamSelector && activeFieldIds.has(fid);
                    const fieldCb = fieldOpt.querySelector('input[type="checkbox"]');

                    fieldOpt.classList.toggle('hidden', !show);
                    fieldOpt.classList.toggle('flex', show);

                    if (fieldCb) {
                        fieldCb.disabled = isLocked || !show;
                        if (!show) {
                            fieldCb.checked = false;
                        }
                    }

                    if (show) {
                        shownFields += 1;
                    }
                });

                if (noTeamFieldsMsg) {
                    noTeamFieldsMsg.classList.toggle('hidden', shownFields > 0);
                }
            }

            function filterTeamsByLeague() {
                const currentFormat = formatSelect?.value ?? '';
                const selectedLeague = String(leagueSelect?.value ?? '').trim();
                const isRelampagoWithLeague = teamSelectorFormats.includes(currentFormat) && selectedLeague !== '';
                let visibleCount = 0;

                relampagoTeamsBox?.classList.toggle('hidden', !isRelampagoWithLeague);
                relampagoFieldsBox?.classList.toggle('hidden', !isRelampagoWithLeague);

                teamOptions.forEach((option) => {
                    const teamLeague = String(option.dataset.leagueId ?? '').trim();
                    const teamField = String(option.dataset.fieldId ?? '').trim();
                    const matches = isRelampagoWithLeague && teamLeague === selectedLeague && teamField !== '';
                    const checkbox = option.querySelector('input[type="checkbox"]');

                    option.classList.toggle('hidden', !matches);
                    option.classList.toggle('flex', matches);

                    if (checkbox) {
                        checkbox.disabled = isLocked || !matches;
                        if (!matches) {
                            checkbox.checked = false;
                        }
                    }

                    if (matches) {
                        visibleCount += 1;
                    }
                });

                if (noTeamsMsg) {
                    if (!selectedLeague) {
                        noTeamsMsg.textContent = 'Selecciona una liga para ver sus equipos.';
                        noTeamsMsg.classList.remove('hidden');
                    } else if (visibleCount === 0) {
                        noTeamsMsg.textContent = 'No hay equipos activos con liga y sede asignada para la liga seleccionada.';
                        noTeamsMsg.classList.remove('hidden');
                    } else {
                        noTeamsMsg.classList.add('hidden');
                    }
                }

                syncTeamFields();
            }

            function updateFormatFields() {
                const value = formatSelect?.value ?? '';
                const isQuadrangular = value === 'quadrangular';
                const isRelampago = value === 'knockout';
                const isGroupStage = value === 'group_stage';
                const showRounds = ['knockout', 'cup'].includes(value);

                if (defaultStatusContainer) {
                    defaultStatusContainer.classList.toggle('hidden', isGroupStage);
                }

                if (statusSelect) {
                    statusSelect.disabled = isLocked || isGroupStage;
                    [...statusSelect.options].forEach((option) => {
                        option.disabled = isRelampago && option.value !== 'draft';
                    });

                    if (isRelampago) {
                        statusSelect.value = 'draft';
                    }
                }

                if (groupStageStatusSelect) {
                    groupStageStatusSelect.disabled = isLocked || !isGroupStage;
                    if (isGroupStage && statusSelect) {
                        groupStageStatusSelect.value = statusSelect.value;
                    }
                }

                quadrangularInputs.forEach((input) => {
                    input.disabled = isLocked || !isQuadrangular;
                    input.required = isQuadrangular && !input.hasAttribute('data-optional-team');
                });

                if (roundsInput) {
                    roundsInput.disabled = isLocked || !showRounds;
                    if (!showRounds) {
                        roundsInput.value = '';
                    }
                }

                if (gameTimeInput) {
                    gameTimeInput.disabled = isLocked || !isRelampago;
                    gameTimeInput.required = isRelampago;
                }

                if (teamsCountBox) {
                    teamsCountBox.classList.toggle('hidden', isGroupStage);
                }

                if (teamsCount) {
                    teamsCount.disabled = isLocked || isGroupStage;
                    teamsCount.required = !isGroupStage;
                    if (!isLocked && !isGroupStage && autoTeams[value] && (!teamsCount.value || isQuadrangular)) {
                        teamsCount.value = autoTeams[value];
                    }
                }

                if (startDate && endDate) {
                    startDate.required = isQuadrangular || isRelampago || isGroupStage;
                    endDate.required = isQuadrangular || isRelampago || isGroupStage;
                    endDate.readOnly = isQuadrangular;
                    if (isQuadrangular) {
                        endDate.value = startDate.value;
                    }
                }

                fields.forEach((field) => {
                    const visible = (field.dataset.formatFields ?? '').split(' ').filter(Boolean).includes(value);
                    field.classList.toggle('hidden', !visible);
                });

                if (returnLegField) {
                    const showReturnLeg = !isGroupStage;
                    returnLegField.classList.toggle('hidden', !showReturnLeg);
                    if (returnLegFallback) {
                        returnLegFallback.disabled = isLocked || isGroupStage;
                    }
                    if (returnLegInput) {
                        returnLegInput.disabled = isLocked || isGroupStage || isRelampago;
                        if (isRelampago || isGroupStage) {
                            returnLegInput.checked = false;
                        }
                    }
                }

                if (qualifiersField) {
                    qualifiersField.classList.add('hidden');
                    if (qualifiersInput) {
                        qualifiersInput.disabled = isLocked || !isGroupStage;
                        if (isGroupStage && !qualifiersInput.value) {
                            qualifiersInput.value = '2';
                        }
                    }
                }

                if (gsHiddenReturnLeg) {
                    gsHiddenReturnLeg.disabled = !isGroupStage;
                    gsHiddenReturnLeg.value = '0';
                }

                if (gsHiddenQualifiers) {
                    gsHiddenQualifiers.disabled = !isGroupStage;
                    if (isGroupStage) {
                        gsHiddenQualifiers.value = qualifiersInput?.value || '2';
                    }
                }

                if (gsPanel) {
                    gsPanel.classList.toggle('hidden', !isGroupStage);
                }

                filterTeamsByLeague();
                syncGroupStageTeamsByLeague(false);
            }

            const semifinal1 = document.querySelector('[name="semifinal_1_time"]');
            const semifinal2 = document.querySelector('[name="semifinal_2_time"]');
            const finalTime = document.querySelector('[name="final_time"]');

            function minutesSinceMidnight(time) {
                const [hours, minutes] = time.split(':').map(Number);
                return hours * 60 + minutes;
            }

            function validateGap(earlier, later, message) {
                if (!earlier || !later) return;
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
                if (!input) return;
                input.addEventListener('input', validateSchedule);
                input.addEventListener('change', () => {
                    validateSchedule();
                    if (semifinal2 && !semifinal2.reportValidity()) return;
                    finalTime?.reportValidity();
                });
            });

            validateSchedule();

            if (isLocked) {
                form?.querySelectorAll('button[type="submit"]').forEach((btn) => {
                    btn.disabled = true;
                });
                updateFormatFields();
                return;
            }

            gsToggleAllBtn?.addEventListener('click', () => {
                if (isGroupTeamsLocked) return;
                const boxes = getGsVisibleCheckboxes();
                if (!boxes.length) return;
                const shouldCheck = !boxes.every((cb) => cb.checked);
                boxes.forEach((cb) => {
                    cb.checked = shouldCheck;
                });
                syncGsToggleAllLabel();
            });

            document.addEventListener('change', (e) => {
                if (e.target.matches?.('[data-gs-team-checkbox]')) {
                    hideError();
                    syncGsToggleAllLabel();
                }
            });

            teamOptions.forEach((option) => {
                const checkbox = option.querySelector('input[type="checkbox"]');
                checkbox?.addEventListener('change', () => {
                    hideError();

                    if (formatSelect?.value === 'knockout' && teamsCount) {
                        teamsCount.value = document.querySelectorAll('[data-team-option] input[type="checkbox"]:checked').length;
                    }

                    syncTeamFields();
                });
            });

            leagueSelect?.addEventListener('change', () => {
                hideError();
                filterTeamsByLeague();
                syncGroupStageTeamsByLeague(true);
            });
            leagueSelect?.addEventListener('input', () => {
                hideError();
                filterTeamsByLeague();
            });
            formatSelect?.addEventListener('change', () => {
                hideError();
                updateFormatFields();
            });
            startDate?.addEventListener('change', () => {
                hideError();
                if (formatSelect?.value === 'quadrangular' && endDate) {
                    endDate.value = startDate.value;
                }
            });

            form?.addEventListener('submit', (event) => {
                hideError();

                if (formatSelect?.value === 'knockout') {
                    const selectedLeague = String(leagueSelect?.value ?? '').trim();
                    const checkedTeams = [...document.querySelectorAll('[data-team-option] input[type="checkbox"]:checked')];
                    const expectedTeams = Number(teamsCount?.value ?? 0);

                    if (!selectedLeague) {
                        event.preventDefault();
                        showError('Selecciona una liga para el torneo relámpago.');
                        return;
                    }

                    if (checkedTeams.length === 0) {
                        event.preventDefault();
                        showError('Selecciona al menos un equipo participante para el torneo relámpago.');
                        return;
                    }

                    if (expectedTeams > 0 && checkedTeams.length !== expectedTeams) {
                        event.preventDefault();
                        showError(`Debes seleccionar exactamente ${expectedTeams} equipos participantes.`);
                    }
                    return;
                }

                if (formatSelect?.value === 'group_stage' && !isGroupTeamsLocked) {
                    const checkedCount = [...document.querySelectorAll('[data-gs-team-checkbox]:checked')].length;
                    const gCount = Number(groupsCountSelect?.value || 2);
                    const minAllowedTeams = gCount * 2;
                    const maxAllowedTeams = gCount * maxTeamsPerGroup;

                    if (checkedCount === 0 || checkedCount % 2 !== 0) {
                        event.preventDefault();
                        showError('En Fase de grupos debes seleccionar una cantidad par de equipos.');
                        return;
                    }

                    if (checkedCount > maxAllowedTeams) {
                        event.preventDefault();
                        showError(`En Fase de grupos se aceptan como máximo ${maxTeamsPerGroup} equipos por grupo (máximo ${maxAllowedTeams} equipos para ${gCount} grupos).`);
                        return;
                    }

                    if (checkedCount < minAllowedTeams || checkedCount % gCount !== 0) {
                        event.preventDefault();
                        showError(`Selecciona una cantidad de equipos divisible exactamente entre ${gCount} grupos (mínimo ${minAllowedTeams} y máximo ${maxAllowedTeams}).`);
                    }
                }
            });

            updateFormatFields();
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initTournamentLeagueFilter, { once: true });
        } else {
            initTournamentLeagueFilter();
        }
    })();
</script>