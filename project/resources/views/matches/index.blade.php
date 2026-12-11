@extends('layouts.crud')

@section('title', 'Partidos')
@section('module', 'Partidos')

@php
    $canWrite = auth()->user()->canAccess('matches', true);
    $canCreate = auth()->user()->canAccessAction('matches', 'create');
    $canDelete = auth()->user()->canAccessAction('matches', 'delete');

    $tournamentFilterOptions = $tournaments->map(fn ($tournament) => [
        'value' => $tournament->id,
        'label' => $tournament->name,
    ])->prepend(['value' => '', 'label' => 'Todos'])->values();

    $eliminationFilterOptions = $eliminations->map(fn ($elimination) => [
        'value' => $elimination->id,
        'label' => ($elimination->tournament->name ?? 'Sin torneo').' · '.$elimination->name,
        'data' => ['tournament' => $elimination->tournament_id],
    ])->prepend(['value' => '', 'label' => 'Todas'])->values();

    $matchdayFilterOptions = $matchdays->map(fn ($matchday) => [
        'value' => $matchday->id,
        'label' => ($matchday->elimination?->name ?? 'Sin eliminatoria').' · '.$matchday->name,
        'data' => [
            'tournament' => $matchday->elimination?->tournament_id,
            'elimination' => $matchday->elimination_id,
        ],
    ])->prepend(['value' => '', 'label' => 'Todas'])->values();
@endphp

@section('header-search')
    <form method="GET" action="{{ route('matches.index') }}" role="search">
        <label for="crud-search" class="sr-only">Buscar partidos</label>
        <div class="relative">
            <svg
                class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-gray-400"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                aria-hidden="true"
            >
                <circle cx="11" cy="11" r="7" />
                <path stroke-linecap="round" d="M20 20l-3-3" />
            </svg>
            <input
                id="crud-search"
                type="search"
                name="q"
                value="{{ $search }}"
                placeholder="Buscar por equipo, torneo, eliminatoria, jornada o sede..."
                class="w-full rounded-lg border border-gray-300 py-2 pr-3 pl-9 text-sm text-gray-800 placeholder:text-gray-400 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600"
            >
        </div>
    </form>
@endsection

@if ($canCreate)
@section('actions')
    <a
        href="{{ route('matches.create') }}"
        class="inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white no-underline hover:bg-blue-700"
    >
        Crear Partido
    </a>
@endsection

@endif

@if ($canDelete)
@section('header-center')
    <div id="bulk-menu" class="relative hidden" hidden>
        <button
            type="button"
            id="bulk-menu-toggle"
            class="inline-flex cursor-pointer items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50"
            aria-expanded="false"
            aria-controls="bulk-menu-panel"
            aria-haspopup="true"
        >
            Acciones
        </button>
        <div
            id="bulk-menu-panel"
            class="absolute left-0 top-full z-30 mt-1 hidden w-48 rounded-lg border border-gray-200 bg-white py-1 shadow-lg"
        >
            <button
                type="submit"
                form="bulk-form"
                formaction="{{ route('matches.destroy') }}"
                name="_method"
                value="DELETE"
                id="delete-selected"
                class="block w-full cursor-pointer border-0 bg-transparent px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50"
                onclick="return confirm('¿Eliminar los partidos seleccionados?')"
            >
                Eliminar
            </button>
        </div>
    </div>
@endsection
@endif

@section('header-right')
    @include('pagination.header', ['paginator' => $paginator])
@endsection

@section('content')
    @if ($canDelete)
        <form id="bulk-form" method="POST">
            @csrf
        </form>
    @endif

    <form method="GET" action="{{ route('matches.index') }}" class="mb-5 flex flex-wrap items-end gap-3">
        <input type="hidden" name="q" value="{{ $search }}">

        <div>
            <label for="filter-tournament" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500">Torneo</label>
            <x-searchable-select
                name="tournament_id"
                id="filter-tournament"
                :value="$tournamentId ?: ''"
                :options="$tournamentFilterOptions"
                placeholder="Buscar torneo..."
                class="min-w-52"
            />
        </div>

        <div id="filter-elimination-group">
            <label for="filter-elimination" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500">Eliminatoria</label>
            <x-searchable-select
                name="elimination_id"
                id="filter-elimination"
                :value="$eliminationId ?: ''"
                :options="$eliminationFilterOptions"
                placeholder="Buscar eliminatoria..."
                class="min-w-60"
            />
        </div>

        <div id="filter-matchday-group">
            <label for="filter-matchday" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500">Jornada</label>
            <x-searchable-select
                name="matchday_id"
                id="filter-matchday"
                :value="$matchdayId ?: ''"
                :options="$matchdayFilterOptions"
                placeholder="Buscar jornada..."
                class="min-w-60"
            />
        </div>

        <div>
            <label for="filter-status" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500">Estado</label>
            <select
                id="filter-status"
                name="status"
                class="min-w-44 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600"
            >
                <option value="">Todos</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <button
            type="submit"
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50"
        >
            Filtrar
        </button>

        @if ($search !== '' || $tournamentId > 0 || $eliminationId > 0 || $matchdayId > 0 || $status !== '')
            <a
                href="{{ route('matches.index') }}"
                class="inline-flex items-center justify-center rounded-lg px-2 py-2 text-sm font-semibold text-gray-500 no-underline hover:text-gray-800"
            >
                Limpiar
            </a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="min-w-full border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500">
                    @if ($canDelete)
                        <th class="w-10 px-3 py-3">
                            <input
                                id="select-all"
                                type="checkbox"
                                class="rounded border-gray-300"
                                aria-label="Seleccionar todos"
                            >
                        </th>
                    @endif
                    <th class="px-3 py-3">Fecha</th>
                    <th class="px-3 py-3">Torneo</th>
                    <th class="px-3 py-3">Jornada</th>
                    <th class="px-3 py-3">Local</th>
                    <th class="px-3 py-3 text-center">Resultado</th>
                    <th class="px-3 py-3">Visitante</th>
                    <th class="px-3 py-3">Sede</th>
                    <th class="px-3 py-3">Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($games as $game)
                    <tr
                        @if ($canWrite)
                            data-edit-url="{{ route('matches.edit', $game) }}"
                        @endif
                        class="border-b border-gray-100 {{ $canWrite ? 'cursor-pointer hover:bg-gray-50' : '' }}"
                    >
                        @if ($canDelete)
                            <td class="px-3 py-3" onclick="event.stopPropagation()">
                                <input
                                    form="bulk-form"
                                    type="checkbox"
                                    name="ids[]"
                                    value="{{ $game->id }}"
                                    class="row-check rounded border-gray-300"
                                >
                            </td>
                        @endif
                        <td class="px-3 py-3 text-gray-600">
                            {{ $game->date_time?->format('d/m/Y H:i') ?? '—' }}
                        </td>
                        <td class="px-3 py-3 text-gray-600">{{ $game->tournament?->name ?? '—' }}</td>
                        <td class="px-3 py-3 text-gray-600">
                        @if ($game->tournament?->isGoldCup() && $game->notes)
                            {{ $game->notes }}
                        @elseif ($game->tournament?->isQuadrangular() && (int) $game->elimination_order === 1)
                            1 — Semifinales
                        @elseif ($game->tournament?->isQuadrangular() && (int) $game->elimination_order === 2)
                            2 — Final
                        @elseif ($game->matchdayRecord)
                            {{ $game->matchdayRecord->elimination?->name }} · {{ $game->matchdayRecord->name }}
                        @else
                            {{ $game->matchday ?? '-' }}
                        @endif
</td>
                        <td class="px-3 py-3 font-medium text-gray-800">{{ $game->localTeam?->name ?? '—' }}</td>
                        <td class="px-3 py-3 text-center font-semibold tabular-nums text-gray-800">{{ $game->scoreLabel() }}</td>
                        <td class="px-3 py-3 font-medium text-gray-800">{{ $game->visitorTeam?->name ?? '—' }}</td>
                        <td class="px-3 py-3 text-gray-600">{{ $game->field?->name ?? '—' }}</td>
                        <td class="px-3 py-3">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $game->statusClasses() }}">
                                {{ $game->statusLabel() }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canDelete ? 9 : 8 }}" class="px-3 py-8 text-center text-gray-500">No hay partidos registrados.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($canWrite || $canDelete)
        @include('layouts.partials.crud-bulk-scripts')
    @endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const rootByName = (name) => document.querySelector(`[data-searchable-select][data-searchable-name="${name}"]`);
    const tournamentRoot = rootByName('tournament_id');
    const eliminationRoot = rootByName('elimination_id');
    const matchdayRoot = rootByName('matchday_id');
    const eliminationGroup = document.getElementById('filter-elimination-group');
    const matchdayGroup = document.getElementById('filter-matchday-group');

    if (!tournamentRoot || !eliminationRoot || !matchdayRoot) return;

    const tournament = tournamentRoot.searchableSelect;
    const elimination = eliminationRoot.searchableSelect;
    const matchday = matchdayRoot.searchableSelect;

    if (!tournament || !elimination || !matchday) return;

    const tournamentOptions = [...tournamentRoot.querySelectorAll('[data-searchable-option]')];
    const eliminationOptions = [...eliminationRoot.querySelectorAll('[data-searchable-option]')];
    const matchdayOptions = [...matchdayRoot.querySelectorAll('[data-searchable-option]')];

    const labelFor = (options, value) => options.find((option) => option.dataset.value === value)?.textContent.trim() ?? '';

    const eliminationSelected = eliminationOptions.find((option) => option.dataset.value === elimination.getValue());
    const matchdaySelected = matchdayOptions.find((option) => option.dataset.value === matchday.getValue());

    if (tournament.getValue() === '' && eliminationSelected?.dataset.tournament) {
        tournament.setValue(eliminationSelected.dataset.tournament, labelFor(tournamentOptions, eliminationSelected.dataset.tournament));
    }

    if (elimination.getValue() === '' && matchdaySelected?.dataset.elimination) {
        elimination.setValue(matchdaySelected.dataset.elimination, labelFor(eliminationOptions, matchdaySelected.dataset.elimination));
    }

    if (tournament.getValue() === '' && matchdaySelected?.dataset.tournament) {
        tournament.setValue(matchdaySelected.dataset.tournament, labelFor(tournamentOptions, matchdaySelected.dataset.tournament));
    }

    function filterEliminations(resetSelection = false) {
        const tournamentId = tournament.getValue();
        let selectedIsAvailable = false;

        eliminationOptions.forEach((option) => {
            const isAll = option.dataset.value === '';
            const matches = isAll || tournamentId === '' || option.dataset.tournament === tournamentId;

            option.dataset.available = matches ? '1' : '0';

            if (option.dataset.value === elimination.getValue() && matches) {
                selectedIsAvailable = true;
            }
        });

        elimination.refresh();

        if (resetSelection && !selectedIsAvailable) {
            elimination.reset();
        }
    }

    function filterMatchdays(resetSelection = false) {
        const tournamentId = tournament.getValue();
        const eliminationId = elimination.getValue();
        let selectedIsAvailable = false;

        matchdayOptions.forEach((option) => {
            const isAll = option.dataset.value === '';
            const matchesTournament = tournamentId === '' || option.dataset.tournament === tournamentId;
            const matchesElimination = eliminationId === '' || option.dataset.elimination === eliminationId;
            const matches = isAll || (matchesTournament && matchesElimination);

            option.dataset.available = matches ? '1' : '0';

            if (option.dataset.value === matchday.getValue() && matches) {
                selectedIsAvailable = true;
            }
        });

        matchday.refresh();

        if (resetSelection && !selectedIsAvailable) {
            matchday.reset();
        }
    }

    function updateGroupVisibility() {
        const tournamentId = tournament.getValue();
        const hasEliminations = tournamentId === ''
            || eliminationOptions.some((option) => option.dataset.value !== '' && option.dataset.tournament === tournamentId);

        eliminationGroup?.classList.toggle('hidden', !hasEliminations);
        matchdayGroup?.classList.toggle('hidden', !hasEliminations);

        if (!hasEliminations) {
            elimination.close();
            matchday.close();
            elimination.reset();
            matchday.reset();
        }
    }

    tournamentRoot.querySelector('[data-searchable-value]')?.addEventListener('change', () => {
        filterEliminations(true);
        filterMatchdays(true);
        updateGroupVisibility();
    });

    eliminationRoot.querySelector('[data-searchable-value]')?.addEventListener('change', () => {
        filterMatchdays(true);
    });

    filterEliminations(true);
    filterMatchdays(true);
    updateGroupVisibility();
});
</script>
@endpush
