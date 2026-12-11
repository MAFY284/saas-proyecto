@csrf

@if ($tournament->exists)
    @method('PUT')
@endif

@php
    $fieldClass = 'w-full rounded-lg border border-gray-300 bg-white px-[0.7rem] py-[0.55rem] font-sans text-sm text-gray-800 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600';
    $readonlyClass = 'w-full cursor-not-allowed rounded-lg border border-gray-200 bg-gray-100 px-[0.7rem] py-[0.55rem] font-sans text-sm font-semibold text-gray-700 focus:outline-none';
    $oldTeamIds = array_map('intval', old('team_ids', $selectedTeamIds ?? []));
    $currentFormat = (string) old('format', $tournament->format ?? '');
    if ($currentFormat !== '' && ! in_array($currentFormat, ['COPA_ORO_OFICIAL', 'COPA_PERSONALIZADA'], true)) {
        $currentFormat = 'COPA_PERSONALIZADA';
    }
    $currentTeamsCount = (int) old('teams_count', $tournament->teams_count ?: 16);
    $currentStatus = old('status', $tournament->status ?: 'draft');
    $currentLeagueId = (int) old('league_id', $tournament->league_id ?? 0);
    $initialAvailableCount = $teams->count();
@endphp

<div class="space-y-8">
    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold">Revisa los siguientes puntos antes de guardar:</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (!empty($hasPlayedMatches))
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Este torneo ya tiene partidos disputados o con marcador. Por integridad deportiva, la liga y los equipos inscritos están bloqueados.
        </div>
    @endif

    <div class="grid grid-cols-1 gap-x-8 gap-y-5 md:grid-cols-2 xl:grid-cols-3">
        <div>
            <label for="league_id" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Liga / Competición</label>
            <select
                id="league_id"
                name="league_id"
                required
                data-teams-url-template="{{ route('tournaments-pro.league-teams', ['leagueId' => '__LEAGUE__']) }}"
                @disabled(!empty($hasPlayedMatches))
                class="{{ $fieldClass }}"
            >
                <option value="" disabled @selected($currentLeagueId === 0)>Selecciona una liga...</option>
                @foreach ($leagues as $league)
                    <option value="{{ $league->id }}" @selected($currentLeagueId === (int) $league->id)>
                        {{ $league->name }}
                    </option>
                @endforeach
            </select>
            @if (!empty($hasPlayedMatches))
                <input type="hidden" name="league_id" value="{{ $currentLeagueId }}">
            @endif
            <span class="mt-1 block text-xs text-gray-500">Solo muestra los equipos vinculados a la competición elegida.</span>
            @error('league_id')
                <span class="mt-1 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div>
            <label for="name" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Nombre del Torneo de Copa</label>
            <input
                id="name"
                name="name"
                type="text"
                required
                value="{{ old('name', $tournament->name) }}"
                placeholder="Ej. Copa Oro Concacaf 2027"
                class="{{ $fieldClass }}"
            >
            @error('name')
                <span class="mt-1 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div>
            <label for="season" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Temporada / Edición</label>
            <input
                id="season"
                name="season"
                type="text"
                readonly
                value="{{ old('season', $tournament->season) }}"
                placeholder="Automático según fechas"
                class="{{ $readonlyClass }}"
            >
            <span class="mt-1 block text-xs text-gray-500">Se calcula automáticamente a partir de las fechas de inicio y cierre.</span>
            @error('season')
                <span class="mt-1 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div>
            <label for="format" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Modalidad de Copa</label>
            <select id="format" name="format" required class="{{ $fieldClass }}">
                <option value="" disabled @selected($currentFormat === '')>Selecciona una modalidad...</option>
                <option value="COPA_ORO_OFICIAL" @selected($currentFormat === 'COPA_ORO_OFICIAL')>
                    Copa Oro (16 selecciones · 2 grupos de 8 + Llaves)
                </option>
                <option value="COPA_PERSONALIZADA" @selected($currentFormat === 'COPA_PERSONALIZADA')>
                    Copa Oro Personalizada (Cupo a medida · soporta impar)
                </option>
            </select>
            <span id="format-helper" class="mt-1 block text-xs text-gray-500">
                Elige si el torneo será en formato oficial de 16 selecciones o con cupo personalizado.
            </span>
            @error('format')
                <span class="mt-1 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        {{-- CAMPO DE CUPO PERSONALIZADO (Visible cuando se elige Copa Oro Personalizada) --}}
        <div id="custom-count-wrapper" class="{{ $currentFormat === 'COPA_PERSONALIZADA' ? '' : 'hidden' }}">
            <label for="teams_count" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">
                Cantidad de equipos del torneo
            </label>
            <input
                id="teams_count"
                name="teams_count"
                type="number"
                min="4"
                max="128"
                value="{{ $currentTeamsCount }}"
                @disabled(!empty($hasPlayedMatches))
                class="{{ $fieldClass }}"
            >
            <span id="teams-count-feedback" class="mt-1 block text-xs text-gray-500">
                @if ($initialAvailableCount > 0)
                    Máximo disponible en esta liga: {{ $initialAvailableCount }} equipos activos.
                @else
                    Selecciona una liga para validar el máximo de equipos disponibles.
                @endif
            </span>
            @error('teams_count')
                <span class="mt-1 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div>
            <label for="status" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Estado del Torneo</label>
            <select id="status" name="status" required class="{{ $fieldClass }}">
                <option value="draft" @selected($currentStatus === 'draft')>Borrador (En preparación · oculto en Partidos)</option>
                <option value="active" @selected($currentStatus === 'active')>Activo (Publica torneo y genera jornadas en Partidos)</option>
                <option value="finished" @selected($currentStatus === 'finished')>Finalizado (Histórico cerrado)</option>
            </select>
            <span class="mt-1 block text-xs text-gray-500">Mientras sea Borrador no aparece en el módulo de Partidos.</span>
            @error('status')
                <span class="mt-1 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div>
                <label for="start_date" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Fecha de inicio</label>
                <input
                    id="start_date"
                    name="start_date"
                    type="date"
                    value="{{ old('start_date', $tournament->start_date) }}"
                    class="{{ $fieldClass }}"
                >
            </div>
            <div>
                <label for="end_date" class="mb-1.5 block text-[0.9rem] font-semibold text-gray-700">Fecha de cierre</label>
                <input
                    id="end_date"
                    name="end_date"
                    type="date"
                    value="{{ old('end_date', $tournament->end_date) }}"
                    class="{{ $fieldClass }}"
                >
            </div>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-3.5">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Equipos / Selecciones Participantes</h2>
                <p id="cup-teams-subtitle" class="text-xs text-gray-500">
                    @if ($currentLeagueId === 0)
                        Selecciona una liga arriba para cargar sus equipos desde MariaDB.
                    @else
                        Mostrando exclusivamente los equipos vinculados a la liga seleccionada ({{ $initialAvailableCount }} disponibles).
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span id="cup-selected-badge" class="rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
                    {{ count($oldTeamIds) }} seleccionados
                </span>

                <span id="cup-parity-badge" class="hidden rounded-full border px-3 py-1 text-xs font-semibold"></span>

                <button
                    type="button"
                    id="btn-select-target"
                    class="hidden cursor-pointer rounded-lg border border-blue-300 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100"
                >
                    Marcar cupo (16)
                </button>
                <button
                    type="button"
                    id="btn-select-all-teams"
                    class="hidden cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Todos
                </button>
                <button
                    type="button"
                    id="btn-clear-teams"
                    class="cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Limpiar
                </button>
            </div>
        </div>

        <div id="cup-limit-alert" class="mb-4 hidden rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs font-medium text-amber-800"></div>

        <div class="mb-4 max-w-md">
            <input
                type="text"
                id="cup-team-search"
                placeholder="Filtrar equipos cargados por nombre o siglas..."
                class="{{ $fieldClass }}"
            >
        </div>

        <div id="cup-teams-grid" class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @forelse ($teams as $team)
                @php
                    $isChecked = in_array((int) $team->id, $oldTeamIds, true);
                    $teamShort = $team->short_name ?? '';
                @endphp
                <label
                    class="cup-team-card flex cursor-pointer items-center justify-between rounded-lg border bg-white px-3.5 py-2.5 text-sm transition {{ $isChecked ? 'border-blue-600 bg-blue-50/40' : 'border-gray-200 hover:border-gray-300' }}"
                    data-team-name="{{ strtolower($team->name . ' ' . $teamShort) }}"
                >
                    <span class="flex min-w-0 items-center gap-2.5">
                        <input
                            type="checkbox"
                            name="team_ids[]"
                            value="{{ $team->id }}"
                            class="cup-team-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-600"
                            @checked($isChecked)
                            @disabled(!empty($hasPlayedMatches))
                        >
                        <span class="truncate font-medium text-gray-800">{{ $team->name }}</span>
                    </span>
                    @if ($teamShort)
                        <span class="ml-2 shrink-0 rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-500">
                            {{ $teamShort }}
                        </span>
                    @endif
                </label>
            @empty
                <div id="cup-empty-placeholder" class="col-span-full rounded-lg border border-dashed border-gray-300 bg-white py-10 text-center text-sm text-gray-500">
                    El listado está vacío. Elige una <strong>Liga / Competición</strong> arriba para traer sus equipos desde la base de datos.
                </div>
            @endforelse
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const leagueSelect = document.getElementById('league_id');
    const seasonInput = document.getElementById('season');
    const startDateInput = document.getElementById('start_date');
    const endDateInput = document.getElementById('end_date');
    const formatSelect = document.getElementById('format');
    const formatHelper = document.getElementById('format-helper');
    const customCountWrapper = document.getElementById('custom-count-wrapper');
    const teamsCountInput = document.getElementById('teams_count');
    const teamsCountFeedback = document.getElementById('teams-count-feedback');
    const grid = document.getElementById('cup-teams-grid');
    const subtitle = document.getElementById('cup-teams-subtitle');
    const searchInput = document.getElementById('cup-team-search');
    const badge = document.getElementById('cup-selected-badge');
    const parityBadge = document.getElementById('cup-parity-badge');
    const limitAlert = document.getElementById('cup-limit-alert');
    const btnSelectTarget = document.getElementById('btn-select-target');
    const btnSelectAll = document.getElementById('btn-select-all-teams');
    const btnClear = document.getElementById('btn-clear-teams');
    const preselectedIds = new Set(@json($oldTeamIds));
    const isLocked = @json(!empty($hasPlayedMatches));

    let availableTeamsInLeague = @json($initialAvailableCount);

    const formatDescriptions = {
        '': 'Elige si el torneo será en formato oficial de 16 selecciones o con cupo personalizado.',
        COPA_ORO_OFICIAL: 'Exige exactamente 16 selecciones: 2 grupos de 8, 4 partidos por equipo y cuartos/semis/final a partido único.',
        COPA_PERSONALIZADA: 'Define la cantidad exacta de participantes (par o impar). Si es impar, aplica descanso (Bye) automático por jornada.',
    };

    function syncSeasonFromDates() {
        if (!seasonInput) return;
        const startVal = startDateInput?.value || '';
        const endVal = endDateInput?.value || '';

        const startYear = startVal ? startVal.split('-')[0] : '';
        const endYear = endVal ? endVal.split('-')[0] : '';

        if (startYear && endYear) {
            seasonInput.value = startYear === endYear ? startYear : `${startYear} - ${endYear}`;
        } else if (startYear) {
            seasonInput.value = startYear;
        } else if (endYear) {
            seasonInput.value = endYear;
        } else {
            seasonInput.value = '';
        }
    }

    function getCheckboxes() {
        return [...grid.querySelectorAll('.cup-team-checkbox')];
    }

    function getTargetQuota() {
        const format = formatSelect?.value || '';
        if (format === 'COPA_ORO_OFICIAL') {
            return 16;
        }
        if (format === 'COPA_PERSONALIZADA') {
            return Math.max(4, parseInt(teamsCountInput?.value || '4', 10) || 4);
        }
        return null;
    }

    function showLimitAlert(message) {
        if (!limitAlert) return;
        if (!message) {
            limitAlert.classList.add('hidden');
            limitAlert.textContent = '';
            return;
        }
        limitAlert.textContent = message;
        limitAlert.classList.remove('hidden');
    }

    function validateCustomQuota() {
        const format = formatSelect?.value || '';
        if (format !== 'COPA_PERSONALIZADA' || !teamsCountFeedback || !teamsCountInput) return;

        const requested = parseInt(teamsCountInput.value || '0', 10);

        if (availableTeamsInLeague === 0) {
            teamsCountFeedback.className = 'mt-1 block text-xs text-gray-500';
            teamsCountFeedback.textContent = 'Selecciona una liga arriba para validar el máximo disponible.';
            teamsCountInput.setCustomValidity('');
            return;
        }

        if (requested < 4) {
            teamsCountFeedback.className = 'mt-1 block text-xs font-medium text-red-700';
            teamsCountFeedback.textContent = 'No cumple: el mínimo permitido para Copa Oro Personalizada es de 4 equipos.';
            teamsCountInput.setCustomValidity('Mínimo 4 equipos.');
            return;
        }

        if (requested > availableTeamsInLeague) {
            teamsCountFeedback.className = 'mt-1 block text-xs font-medium text-red-700';
            teamsCountFeedback.textContent = `No cumple: la cantidad máxima disponible en esta liga es de ${availableTeamsInLeague} equipos.`;
            teamsCountInput.setCustomValidity(`La cantidad máxima es ${availableTeamsInLeague}.`);
            return;
        }

        teamsCountFeedback.className = 'mt-1 block text-xs font-medium text-emerald-700';
        teamsCountFeedback.textContent = `Cupo válido (${requested} de ${availableTeamsInLeague} equipos disponibles en la liga).`;
        teamsCountInput.setCustomValidity('');
    }

    function updateFormatAndStatus() {
        const format = formatSelect?.value || '';
        const quota = getTargetQuota();

        if (formatHelper) {
            formatHelper.textContent = formatDescriptions[format] || formatDescriptions[''];
        }

        if (customCountWrapper) {
            customCountWrapper.classList.toggle('hidden', format !== 'COPA_PERSONALIZADA');
        }

        if (btnSelectTarget) {
            btnSelectTarget.classList.toggle('hidden', format === '');
            if (format === 'COPA_ORO_OFICIAL') {
                btnSelectTarget.textContent = 'Marcar 16 habituales';
            } else if (format === 'COPA_PERSONALIZADA') {
                btnSelectTarget.textContent = `Marcar cupo (${quota})`;
            }
        }

        if (btnSelectAll) {
            btnSelectAll.classList.toggle('hidden', format !== 'COPA_PERSONALIZADA');
        }

        validateCustomQuota();

        const boxes = getCheckboxes();
        const checkedCount = boxes.filter(cb => cb.checked).length;
        const reachedLimit = quota !== null && checkedCount >= quota;

        boxes.forEach(cb => {
            const card = cb.closest('.cup-team-card');
            if (!isLocked) {
                cb.disabled = !cb.checked && reachedLimit;
            }
            if (card) {
                card.classList.toggle('opacity-50', !cb.checked && reachedLimit);
                card.classList.toggle('cursor-not-allowed', !cb.checked && reachedLimit);
            }
        });

        if (quota !== null && checkedCount > quota) {
            showLimitAlert(`Has marcado ${checkedCount} equipos, pero el límite permitido para esta modalidad es de ${quota}. Desmarca ${checkedCount - quota} para continuar.`);
        } else {
            showLimitAlert('');
        }

        badge.textContent = quota !== null
            ? `${checkedCount} / ${quota} equipos`
            : `${checkedCount} seleccionados`;

        if (parityBadge) {
            if (checkedCount === 0) {
                parityBadge.classList.add('hidden');
            } else if (format === 'COPA_PERSONALIZADA' && checkedCount % 2 !== 0) {
                parityBadge.classList.remove('hidden', 'border-emerald-200', 'bg-emerald-50', 'text-emerald-700');
                parityBadge.classList.add('border-amber-200', 'bg-amber-50', 'text-amber-800');
                parityBadge.textContent = `Impar (${checkedCount}): Descanso / Bye activo`;
            } else if (format === 'COPA_PERSONALIZADA') {
                parityBadge.classList.remove('hidden', 'border-amber-200', 'bg-amber-50', 'text-amber-800');
                parityBadge.classList.add('border-emerald-200', 'bg-emerald-50', 'text-emerald-700');
                parityBadge.textContent = `Par (${checkedCount}): Grupos equilibrados`;
            } else {
                parityBadge.classList.add('hidden');
            }
        }
    }

    function bindCardListeners() {
        grid.querySelectorAll('.cup-team-card').forEach(card => {
            const cb = card.querySelector('.cup-team-checkbox');
            cb?.addEventListener('change', () => {
                const quota = getTargetQuota();
                const currentChecked = getCheckboxes().filter(item => item.checked).length;

                if (quota !== null && cb.checked && currentChecked > quota) {
                    cb.checked = false;
                    showLimitAlert(`Límite alcanzado: esta modalidad admite máximo ${quota} equipos.`);
                    return;
                }

                card.classList.toggle('border-blue-600', cb.checked);
                card.classList.toggle('bg-blue-50/40', cb.checked);
                card.classList.toggle('border-gray-200', !cb.checked);
                updateFormatAndStatus();
            });
        });
    }

    function renderTeams(teams) {
        availableTeamsInLeague = teams.length;

        if (!teams.length) {
            grid.innerHTML = `
                <div class="col-span-full rounded-lg border border-dashed border-gray-300 bg-white py-10 text-center text-sm text-gray-500">
                    Esta liga no tiene equipos activos asignados todavía en MariaDB.
                </div>
            `;
            updateFormatAndStatus();
            return;
        }

        grid.innerHTML = teams.map(team => {
            const checked = preselectedIds.has(Number(team.id));
            const shortBadge = team.short_name
                ? `<span class="ml-2 shrink-0 rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-500">${team.short_name}</span>`
                : '';

            return `
                <label
                    class="cup-team-card flex cursor-pointer items-center justify-between rounded-lg border bg-white px-3.5 py-2.5 text-sm transition ${checked ? 'border-blue-600 bg-blue-50/40' : 'border-gray-200 hover:border-gray-300'}"
                    data-team-name="${(team.name + ' ' + (team.short_name || '')).toLowerCase()}"
                >
                    <span class="flex min-w-0 items-center gap-2.5">
                        <input
                            type="checkbox"
                            name="team_ids[]"
                            value="${team.id}"
                            class="cup-team-checkbox rounded border-gray-300 text-blue-600 focus:ring-blue-600"
                            ${checked ? 'checked' : ''}
                            ${isLocked ? 'disabled' : ''}
                        >
                        <span class="truncate font-medium text-gray-800">${team.name}</span>
                    </span>
                    ${shortBadge}
                </label>
            `;
        }).join('');

        bindCardListeners();
        updateFormatAndStatus();
    }

    leagueSelect?.addEventListener('change', async () => {
        const leagueId = leagueSelect.value;
        if (!leagueId) return;

        subtitle.textContent = 'Consultando equipos exclusivos de esta liga en MariaDB...';
        grid.innerHTML = `
            <div class="col-span-full rounded-lg border border-gray-200 bg-white py-8 text-center text-sm text-gray-500">
                Cargando equipos desde la base de datos...
            </div>
        `;

        try {
            const url = leagueSelect.dataset.teamsUrlTemplate.replace('__LEAGUE__', leagueId);
            const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
            const payload = await response.json();

            subtitle.textContent = `${payload.count} selección(es) / equipo(s) oficiales disponibles en MariaDB.`;
            renderTeams(payload.teams || []);
        } catch (error) {
            subtitle.textContent = 'Error al consultar los equipos de la liga.';
        }
    });

    searchInput?.addEventListener('input', () => {
        const term = (searchInput.value || '').toLowerCase().trim();
        grid.querySelectorAll('.cup-team-card').forEach(card => {
            card.style.display = (!term || card.dataset.teamName.includes(term)) ? '' : 'none';
        });
    });

    btnSelectTarget?.addEventListener('click', () => {
        if (isLocked) return;
        const limit = getTargetQuota();
        if (limit === null) return;
        const boxes = getCheckboxes();
        boxes.forEach((cb, index) => {
            cb.disabled = false;
            cb.checked = index < limit;
            const card = cb.closest('.cup-team-card');
            if (card) {
                card.classList.toggle('border-blue-600', cb.checked);
                card.classList.toggle('bg-blue-50/40', cb.checked);
                card.classList.toggle('border-gray-200', !cb.checked);
            }
        });
        updateFormatAndStatus();
    });

    btnSelectAll?.addEventListener('click', () => {
        if (isLocked) return;
        const limit = getTargetQuota();
        let count = 0;
        getCheckboxes().forEach(cb => {
            cb.disabled = false;
            const visible = cb.closest('.cup-team-card').style.display !== 'none';
            cb.checked = visible && (limit === null || count < limit);
            if (cb.checked) count++;
            const card = cb.closest('.cup-team-card');
            if (card) {
                card.classList.toggle('border-blue-600', cb.checked);
                card.classList.toggle('bg-blue-50/40', cb.checked);
                card.classList.toggle('border-gray-200', !cb.checked);
            }
        });
        updateFormatAndStatus();
    });

    btnClear?.addEventListener('click', () => {
        if (isLocked) return;
        getCheckboxes().forEach(cb => {
            cb.disabled = false;
            cb.checked = false;
            const card = cb.closest('.cup-team-card');
            if (card) {
                card.classList.remove('border-blue-600', 'bg-blue-50/40');
                card.classList.add('border-gray-200');
            }
        });
        updateFormatAndStatus();
    });

    startDateInput?.addEventListener('change', syncSeasonFromDates);
    endDateInput?.addEventListener('change', syncSeasonFromDates);
    formatSelect?.addEventListener('change', updateFormatAndStatus);
    teamsCountInput?.addEventListener('input', updateFormatAndStatus);

    syncSeasonFromDates();
    bindCardListeners();
    updateFormatAndStatus();
});
</script>
@endpush