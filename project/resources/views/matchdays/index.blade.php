@extends('layouts.crud')

@section('title', 'Jornadas')
@section('module', 'Jornadas')

@php
    $canWrite = auth()->user()->canAccess('matchdays', true);
    $canCreate = auth()->user()->canAccessAction('matchdays', 'create');
    $canDelete = auth()->user()->canAccessAction('matchdays', 'delete');
@endphp

@section('header-search')
    <form method="GET" action="{{ route('matchdays.index') }}" role="search">
        <label for="crud-search" class="sr-only">Buscar jornadas</label>
        <div class="relative">
            <svg class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="11" cy="11" r="7" />
                <path stroke-linecap="round" d="M20 20l-3-3" />
            </svg>
            <input id="crud-search" type="search" name="q" value="{{ $search }}" placeholder="Buscar por jornada, eliminatoria o torneo..." class="w-full rounded-lg border border-gray-300 py-2 pr-3 pl-9 text-sm text-gray-800 placeholder:text-gray-400 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600">
        </div>
    </form>
@endsection

@if ($canCreate)
@section('actions')
    <a href="{{ route('matchdays.create') }}" class="inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white no-underline hover:bg-blue-700">
        Crear Jornada
    </a>
@endsection

@endif

@if ($canDelete)
@section('header-center')
    <div id="bulk-menu" class="relative hidden" hidden>
        <button type="button" id="bulk-menu-toggle" class="inline-flex cursor-pointer items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50" aria-expanded="false" aria-controls="bulk-menu-panel" aria-haspopup="true">
            Acciones
        </button>
        <div id="bulk-menu-panel" class="absolute left-0 top-full z-30 mt-1 hidden w-48 rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
            <button type="submit" form="bulk-form" formaction="{{ route('matchdays.destroy-selected') }}" name="_method" value="DELETE" id="delete-selected" class="block w-full cursor-pointer border-0 bg-transparent px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50" onclick="return confirm('¿Eliminar las jornadas seleccionadas?')">
                Eliminar
            </button>
        </div>
    </div>
@endsection
@endif

@section('header-right')
    @include('pagination.header', ['paginator' => $matchdays])
@endsection

@section('content')
    @if ($canDelete)
        <form id="bulk-form" method="POST">@csrf</form>
    @endif

    <form method="GET" action="{{ route('matchdays.index') }}" class="mb-5 flex flex-wrap items-end gap-3">
        <input type="hidden" name="q" value="{{ $search }}">
        <div>
            <label for="filter-tournament" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500">Torneo</label>
            <select id="filter-tournament" name="tournament_id" class="min-w-52 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600">
                <option value="">Todos</option>
                @foreach ($tournaments as $tournament)
                    <option value="{{ $tournament->id }}" @selected($tournamentId === $tournament->id)>{{ $tournament->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter-elimination" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500">Eliminatoria</label>
            <select id="filter-elimination" name="elimination_id" class="min-w-60 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600">
                <option value="">Todas</option>
                @foreach ($eliminations as $elimination)
                    <option value="{{ $elimination->id }}" data-tournament="{{ $elimination->tournament_id }}" @selected($eliminationId === $elimination->id)>
                        {{ $elimination->tournament->name ?? 'Sin torneo' }} · {{ $elimination->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter-status" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500">Estado</label>
            <select id="filter-status" name="status" class="min-w-44 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600">
                <option value="">Todos</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
            Filtrar
        </button>
        @if ($search !== '' || $tournamentId > 0 || $eliminationId > 0 || $status !== '')
            <a href="{{ route('matchdays.index') }}" class="inline-flex items-center justify-center rounded-lg px-2 py-2 text-sm font-semibold text-gray-500 no-underline hover:text-gray-800">
                Limpiar
            </a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="min-w-full border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500">
                    @if ($canDelete)
                        <th class="w-10 px-3 py-3"><input id="select-all" type="checkbox" class="rounded border-gray-300" aria-label="Seleccionar todas"></th>
                    @endif
                    <th class="px-3 py-3">Nombre</th>
                    <th class="px-3 py-3">Torneo</th>
                    <th class="px-3 py-3">Eliminatoria</th>
                    <th class="px-3 py-3">Fecha</th>
                    <th class="px-3 py-3 text-center">Orden</th>
                    <th class="px-3 py-3 text-center">Partidos</th>
                    <th class="px-3 py-3">Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($matchdays as $matchday)
                    <tr
                        @if ($canWrite)
                            data-edit-url="{{ route('matchdays.edit', $matchday) }}"
                        @endif
                        class="border-b border-gray-100 {{ $canWrite ? 'cursor-pointer hover:bg-gray-50' : '' }}"
                    >
                        @if ($canDelete)
                            <td class="px-3 py-3" onclick="event.stopPropagation()">
                                <input form="bulk-form" type="checkbox" name="ids[]" value="{{ $matchday->id }}" class="row-check rounded border-gray-300">
                            </td>
                        @endif
                        <td class="px-3 py-3 font-medium text-gray-800">{{ $matchday->name }}</td>
                        <td class="px-3 py-3 text-gray-600">{{ $matchday->elimination->tournament->name ?? '—' }}</td>
                        <td class="px-3 py-3 text-gray-600">{{ $matchday->elimination->name ?? '—' }}</td>
                        <td class="px-3 py-3 text-gray-600">{{ $matchday->date?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-3 py-3 text-center text-gray-600">{{ $matchday->order }}</td>
                        <td class="px-3 py-3 text-center text-gray-600">{{ $matchday->games_count }}</td>
                        <td class="px-3 py-3">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold
                                {{ $matchday->status === 'scheduled' ? 'bg-slate-100 text-slate-700' : '' }}
                                {{ $matchday->status === 'in_progress' ? 'bg-amber-100 text-amber-800' : '' }}
                                {{ $matchday->status === 'finished' ? 'bg-emerald-100 text-emerald-700' : '' }}
                                {{ $matchday->status === 'cancelled' ? 'bg-red-100 text-red-700' : '' }}">
                                {{ $matchday->statusLabel() }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $canDelete ? 8 : 7 }}" class="px-3 py-8 text-center text-gray-500">No hay jornadas registradas.</td></tr>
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
    const tournament = document.getElementById('filter-tournament');
    const elimination = document.getElementById('filter-elimination');

    if (!tournament || !elimination) return;

    const allOptions = [...elimination.options].slice(1);
    const selected = elimination.options[elimination.selectedIndex];

    if (!tournament.value && selected?.dataset.tournament) {
        tournament.value = selected.dataset.tournament;
    }

    function filterEliminations() {
        const tournamentId = tournament.value;
        let hasVisibleSelection = false;

        allOptions.forEach((option) => {
            const matches = tournamentId === '' || option.dataset.tournament === tournamentId;
            option.hidden = !matches;
            option.disabled = !matches;

            if (matches && option.selected) {
                hasVisibleSelection = true;
            }
        });

        if (!hasVisibleSelection) {
            elimination.value = '';
        }
    }

    tournament.addEventListener('change', filterEliminations);
    filterEliminations();
});
</script>
@endpush
