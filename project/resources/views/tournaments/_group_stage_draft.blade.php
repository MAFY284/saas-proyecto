@php
    $tournament = $tournament ?? null;
    $teams = $teams ?? \App\Models\Team::query()->where('is_active', true)->orderBy('name')->get();
    $selectedLeagueId = old('league_id', $tournament?->league_id);

    $gsSelectedIds = [];
    $isTeamsLocked = false;

    if ($tournament?->exists) {
        $pivotRows = \Illuminate\Support\Facades\DB::table('tournament_teams')
            ->where('tournament_id', $tournament->id)
            ->orderBy('id')
            ->get();

        $gsSelectedIds = $pivotRows->pluck('team_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $hasGeneratedStructure = (
            \Illuminate\Support\Facades\Schema::hasTable('eliminations')
            && \Illuminate\Support\Facades\DB::table('eliminations')->where('tournament_id', $tournament->id)->exists()
        ) || \App\Models\Game::query()->where('tournament_id', $tournament->id)->exists();

        $isTeamsLocked = $hasGeneratedStructure;
    } else {
        $gsSelectedIds = collect(old('team_ids', old('draft_team_ids', [])))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    $selectedGroupCount = (int) old('groups_count', $tournament?->groups_count ?? 2);
@endphp

<div class="mb-4 flex items-center justify-between gap-2">
    <h2 class="text-base font-bold text-gray-900">Fase de grupos</h2>
    @if ($tournament?->exists && \Illuminate\Support\Facades\Route::has('tournaments.groups-knockout'))
        <a
            href="{{ route('tournaments.groups-knockout', ['tournament_id' => $tournament->id]) }}"
            class="text-xs font-semibold text-blue-700 hover:underline"
        >
            Ver tablero completo
        </a>
    @endif
</div>

<div
    id="gs-draft-builder"
    class="space-y-4"
>
    <div class="rounded-lg border border-gray-200 p-4">
        <div class="mb-3 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <span class="text-xs font-bold uppercase text-gray-700">Equipos participantes</span>
                @if ($isTeamsLocked)
                    <span class="rounded bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-600">Bloqueado</span>
                @endif
            </div>

            @if (! $isTeamsLocked)
                <button
                    type="button"
                    id="btn-gs-toggle-all"
                    class="rounded-md border border-gray-300 bg-white px-2.5 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-50"
                >
                    Seleccionar todos
                </button>
            @endif
        </div>

        <div id="gs-teams-empty" class="hidden py-2 text-xs text-gray-500">
            No hay equipos activos registrados en esta liga.
        </div>

        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 md:grid-cols-4">
            @foreach ($teams as $team)
                @php
                    $isChecked = in_array((int) $team->id, $gsSelectedIds, true);
                    $teamMatchesLeague = empty($team->league_id) || (string) $team->league_id === (string) $selectedLeagueId;
                    $shouldShow = (! empty($selectedLeagueId) && $teamMatchesLeague) || ($isTeamsLocked && $isChecked);
                @endphp
                <label
                    data-team-league="{{ $team->league_id ?? '' }}"
                    data-team-locked-selected="{{ ($isTeamsLocked && $isChecked) ? '1' : '0' }}"
                    class="{{ $shouldShow ? 'flex' : 'hidden' }} items-center gap-2 rounded border border-gray-200 px-2.5 py-1.5 text-xs {{ $isTeamsLocked ? 'cursor-not-allowed bg-gray-50 opacity-85' : 'cursor-pointer' }}"
                >
                    <input
                        type="checkbox"
                        @if (! $isTeamsLocked) name="team_ids[]" @endif
                        value="{{ $team->id }}"
                        data-gs-team
                        class="rounded border-gray-300"
                        @checked($isChecked)
                        @disabled($isTeamsLocked)
                    >
                    <span class="truncate">{{ $team->name }}</span>
                </label>
            @endforeach
        </div>

        @error('team_ids')
            <span class="mt-2 block text-xs text-red-700">{{ $message }}</span>
        @enderror
    </div>

    <div class="flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 p-4">
        <div>
            <label for="gs_group_count" class="mb-1 block text-xs font-semibold text-gray-700">Grupos</label>
            <select
                id="gs_group_count"
                name="groups_count"
                @disabled($isTeamsLocked)
                class="rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs {{ $isTeamsLocked ? 'cursor-not-allowed bg-gray-100 text-gray-600' : 'bg-white' }}"
            >
                @foreach ([2, 3, 4] as $c)
                    <option value="{{ $c }}" @selected($selectedGroupCount === $c)>{{ $c }} grupos</option>
                @endforeach
            </select>
            @if ($isTeamsLocked)
                <input type="hidden" name="groups_count" value="{{ $selectedGroupCount }}">
            @endif
            @error('groups_count')
                <span class="mt-1 block text-xs text-red-700">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const builder = document.getElementById('gs-draft-builder');
        if (!builder) return;

        const leagueSelect = document.getElementById('league_id');
        const emptyMsg = document.getElementById('gs-teams-empty');
        const toggleAllBtn = document.getElementById('btn-gs-toggle-all');
        const isTeamsLocked = @json($isTeamsLocked);

        function getVisibleCheckboxes() {
            return [...builder.querySelectorAll('[data-team-league]')]
                .filter(label => !label.classList.contains('hidden'))
                .map(label => label.querySelector('[data-gs-team]'))
                .filter(Boolean);
        }

        function syncToggleAllLabel() {
            if (!toggleAllBtn) return;
            const visibleBoxes = getVisibleCheckboxes();
            if (!visibleBoxes.length) {
                toggleAllBtn.textContent = 'Seleccionar todos';
                toggleAllBtn.disabled = true;
                return;
            }
            toggleAllBtn.disabled = false;
            const allChecked = visibleBoxes.every(cb => cb.checked);
            toggleAllBtn.textContent = allChecked ? 'Deseleccionar todos' : 'Seleccionar todos';
        }

        toggleAllBtn?.addEventListener('click', () => {
            if (isTeamsLocked) return;
            const visibleBoxes = getVisibleCheckboxes();
            if (!visibleBoxes.length) return;
            const shouldCheck = !visibleBoxes.every(cb => cb.checked);
            visibleBoxes.forEach(cb => {
                cb.checked = shouldCheck;
            });
            syncToggleAllLabel();
        });

        builder.addEventListener('change', (e) => {
            if (e.target.matches?.('[data-gs-team]')) {
                syncToggleAllLabel();
            }
        });

        function syncTeamsByLeague(clearPrevious = false) {
            const leagueId = String(leagueSelect?.value || '');
            const hasLeague = leagueId !== '';

            let visibleCount = 0;
            builder.querySelectorAll('[data-team-league]').forEach((label) => {
                const teamLeague = String(label.dataset.teamLeague ?? '');
                const isLockedSelected = label.dataset.teamLockedSelected === '1';
                const matchesLeague = (hasLeague && (teamLeague === '' || teamLeague === leagueId)) || isLockedSelected;

                label.classList.toggle('hidden', !matchesLeague);
                label.classList.toggle('flex', matchesLeague);

                const cb = label.querySelector('[data-gs-team]');
                if (cb && !isTeamsLocked && (!matchesLeague || clearPrevious)) {
                    cb.checked = false;
                }
                if (matchesLeague) {
                    visibleCount++;
                }
            });

            if (emptyMsg) {
                emptyMsg.classList.toggle('hidden', isTeamsLocked || !hasLeague || visibleCount > 0);
            }

            syncToggleAllLabel();
        }

        leagueSelect?.addEventListener('change', () => syncTeamsByLeague(true));
        syncTeamsByLeague(false);
    });
</script>