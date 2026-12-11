@extends('layouts.crud')

@section('title', 'Torneos de Copa')
@section('subtitle', 'Gestión Deportiva')
@section('module', 'Torneos de Copa')

@section('header-search')
    <form id="crud-search-form" method="GET" action="{{ route('tournaments-pro.index') }}" role="search">
        <input type="hidden" name="status" value="{{ $status }}">
        <label for="crud-search" class="sr-only">Buscar torneos de Copa</label>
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
                type="text"
                name="q"
                value="{{ $search }}"
                placeholder="Buscar..."
                style="padding-left: 2.25rem; padding-right: 2.25rem;"
                class="w-full rounded-lg border border-gray-300 py-2 text-sm text-gray-800 placeholder:text-gray-400 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600"
            >
            @if ($search !== '')
                <a
                    href="{{ route('tournaments-pro.index', ['status' => $status]) }}"
                    title="Limpiar búsqueda y ver todos"
                    style="right: 0.65rem;"
                    class="absolute top-1/2 flex h-5 w-5 -translate-y-1/2 items-center justify-center rounded-full bg-gray-200 text-xs font-bold text-gray-600 no-underline hover:bg-gray-300 hover:text-gray-900"
                >
                    ✕
                </a>
            @endif
        </div>
    </form>
@endsection

@section('actions')
    <div class="flex flex-wrap items-center gap-2.5">
        <a
            href="{{ route('tournaments-pro.create') }}"
            class="inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white no-underline hover:bg-blue-700"
        >
            Crear Torneo de Copa
        </a>

        <div id="actions-menu" class="relative">
            <button
                type="button"
                id="actions-menu-toggle"
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50"
                aria-expanded="false"
                aria-controls="actions-menu-panel"
                aria-haspopup="true"
            >
                <span>Acciones</span>
                @if ($status !== 'all')
                    <span class="rounded bg-blue-50 px-1.5 py-0.5 text-[11px] font-semibold text-blue-700">
                        {{ ['active' => 'Activos', 'draft' => 'Borradores', 'finished' => 'Finalizados'][$status] ?? $status }}
                    </span>
                @endif
                <svg class="h-4 w-4 text-gray-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                </svg>
            </button>

            <div
                id="actions-menu-panel"
                class="absolute left-0 top-full z-30 mt-1 hidden w-56 rounded-lg border border-gray-200 bg-white py-1.5 shadow-lg"
            >
                <button
                    type="button"
                    id="edit-selected"
                    disabled
                    class="flex w-full cursor-not-allowed items-center justify-between border-0 bg-transparent px-3.5 py-2 text-left text-sm text-gray-400 enabled:cursor-pointer enabled:text-gray-700 enabled:hover:bg-gray-50"
                >
                    <span>Editar</span>
                    <span id="edit-hint" class="text-[11px] text-gray-400">Marca 1</span>
                </button>

                <button
                    type="submit"
                    form="bulk-form"
                    formaction="{{ route('tournaments-pro.destroy') }}"
                    name="_method"
                    value="DELETE"
                    id="delete-selected"
                    disabled
                    class="flex w-full cursor-not-allowed items-center justify-between border-0 bg-transparent px-3.5 py-2 text-left text-sm text-gray-400 enabled:cursor-pointer enabled:text-red-700 enabled:hover:bg-red-50"
                    onclick="return confirm('¿Eliminar los torneos de Copa seleccionados?')"
                >
                    <span>Eliminar</span>
                    <span id="delete-count" class="text-[11px] text-gray-400"></span>
                </button>

                <div class="my-1.5 border-t border-gray-100"></div>

                <div class="px-3.5 py-1 text-[11px] font-semibold uppercase tracking-wider text-gray-400">
                    Filtrar por estado
                </div>

                @php
                    $filterOptions = [
                        'all'      => 'Todos los torneos',
                        'active'   => 'Activos',
                        'draft'    => 'Borradores',
                        'finished' => 'Finalizados',
                    ];
                @endphp

                @foreach ($filterOptions as $key => $label)
                    <a
                        href="{{ route('tournaments-pro.index', ['status' => $key, 'q' => $search]) }}"
                        class="flex items-center justify-between px-3.5 py-1.5 text-sm no-underline {{ $status === $key ? 'bg-blue-50 font-semibold text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}"
                    >
                        <span>{{ $label }}</span>
                        @if ($status === $key)
                            <span class="text-xs font-bold">✓</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endsection

@section('header-right')
    @if (view()->exists('pagination.header'))
        @include('pagination.header', ['paginator' => $tournaments])
    @else
        <div class="inline-flex items-center gap-2 text-xs text-gray-600">
            <span>
                Página <strong>{{ $tournaments->currentPage() }}</strong> de <strong>{{ $tournaments->lastPage() }}</strong>
            </span>
            <div class="inline-flex overflow-hidden rounded-lg border border-gray-300 bg-white">
                @if ($tournaments->onFirstPage())
                    <span class="px-2.5 py-1.5 text-gray-300 select-none">&lt;</span>
                @else
                    <a href="{{ $tournaments->previousPageUrl() }}" class="px-2.5 py-1.5 font-semibold text-gray-700 no-underline hover:bg-gray-50">&lt;</a>
                @endif

                @if ($tournaments->hasMorePages())
                    <a href="{{ $tournaments->nextPageUrl() }}" class="border-l border-gray-200 px-2.5 py-1.5 font-semibold text-gray-700 no-underline hover:bg-gray-50">&gt;</a>
                @else
                    <span class="border-l border-gray-200 px-2.5 py-1.5 text-gray-300 select-none">&gt;</span>
                @endif
            </div>
        </div>
    @endif
@endsection

@section('content')
    @if (session('success'))
        <div class="mb-4 flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="cursor-pointer font-bold text-emerald-700 hover:text-emerald-950">✕</button>
        </div>
    @endif

    @if (session('error'))
        <div class="mb-4 flex items-center justify-between rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <span>{{ session('error') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="cursor-pointer font-bold text-red-700 hover:text-red-950">✕</button>
        </div>
    @endif

    <form id="bulk-form" method="POST">
        @csrf
    </form>

    <div class="overflow-x-auto">
        <table class="min-w-full border-collapse text-left text-sm">
            <thead>
                <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500">
                    <th class="w-10 px-3 py-3">
                        <input id="select-all" type="checkbox" class="rounded border-gray-300" aria-label="Seleccionar todos">
                    </th>
                    <th class="px-3 py-3">Torneo de Copa</th>
                    <th class="px-3 py-3">Liga</th>
                    <th class="px-3 py-3">Modalidad</th>
                    <th class="px-3 py-3">Temporada / Fechas</th>
                    <th class="px-3 py-3 text-center">Equipos</th>
                    <th class="px-3 py-3">Estado</th>
                    <th class="px-3 py-3 text-right">Detalle</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($tournaments as $tournament)
                    @php
                        $formatText  = 'Copa Oro';
                        $formatBadge = 'bg-blue-50 text-blue-700 border-blue-200';

                        $statusLabels = [
                            'active'   => ['Activo', 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                            'draft'    => ['Borrador', 'bg-amber-50 text-amber-700 border-amber-200'],
                            'finished' => ['Finalizado', 'bg-gray-100 text-gray-600 border-gray-200'],
                        ];
                        [$statusText, $statusBadge] = $statusLabels[$tournament->status] ?? [ucfirst($tournament->status), 'bg-gray-100 text-gray-700 border-gray-200'];

                        $groupsData = $teamsByTournament[$tournament->id] ?? [];
                        $champion   = $championsByTournament[$tournament->id] ?? null;
                    @endphp

                    <tr
                        data-edit-url="{{ route('tournaments-pro.edit', $tournament->id) }}"
                        class="cup-row cursor-pointer border-b border-gray-100 hover:bg-gray-50"
                    >
                        <td class="px-3 py-3" onclick="event.stopPropagation()">
                            <input
                                form="bulk-form"
                                type="checkbox"
                                name="ids[]"
                                value="{{ $tournament->id }}"
                                data-edit-url="{{ route('tournaments-pro.edit', $tournament->id) }}"
                                class="row-check rounded border-gray-300"
                            >
                        </td>
                        <td class="px-3 py-3 font-medium text-gray-800">
                            <div>{{ $tournament->name }}</div>
                            <div class="text-xs text-gray-400">
                                {{ $tournament->groups_count ?: 2 }} grupos · {{ $tournament->rounds_count ?? 7 }} rondas · Partido único
                            </div>
                        </td>
                        <td class="px-3 py-3 text-gray-600">{{ $tournament->league_name ?? '—' }}</td>
                        <td class="px-3 py-3">
                            <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium {{ $formatBadge }}">
                                {{ $formatText }}
                            </span>
                        </td>
                        <td class="px-3 py-3 text-gray-600">
                            <div class="font-medium text-gray-800">{{ $tournament->season ?: '—' }}</div>
                            @if ($tournament->start_date || $tournament->end_date)
                                <div class="text-xs text-gray-400">{{ $tournament->start_date ?? '—' }} al {{ $tournament->end_date ?? '—' }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-700">
                                {{ $tournament->registered_teams_count }}
                            </span>
                        </td>
                        <td class="px-3 py-3">
                            <span class="inline-flex items-center rounded-md border px-2 py-0.5 text-xs font-medium {{ $statusBadge }}">
                                {{ $statusText }}
                            </span>
                        </td>
                        <td class="px-3 py-3 text-right" onclick="event.stopPropagation()">
                            <button
                                type="button"
                                class="toggle-drawer inline-flex cursor-pointer items-center gap-1 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50"
                                data-target="drawer-{{ $tournament->id }}"
                            >
                                <span>Ficha y Grupos</span>
                                <span class="arrow text-[10px]">▾</span>
                            </button>
                        </td>
                    </tr>

                    {{-- PANEL DESPLEGABLE EJECUTIVO: GRUPOS REALES + CAMPEÓN + ACCESO AL MÓDULO DE PARTIDOS --}}
                    <tr id="drawer-{{ $tournament->id }}" class="hidden border-b border-gray-200 bg-gray-50/80">
                        <td colspan="8" class="px-6 py-4">
                            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs">
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 pb-3">
                                    <div>
                                        <h3 class="text-sm font-semibold text-gray-900">
                                            Distribución de Grupos — {{ $tournament->name }}
                                        </h3>
                                        <p class="text-xs text-gray-500">
                                            4 jornadas de fase de grupos (4 partidos por equipo) · Clasifican los mejores de cada grupo a fases eliminatorias.
                                        </p>
                                    </div>

                                    <div class="flex items-center gap-2">
                                        @if ($tournament->status === 'draft')
                                            <a
                                                href="{{ route('tournaments-pro.edit', $tournament->id) }}"
                                                class="inline-flex items-center rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 no-underline hover:bg-amber-100"
                                            >
                                                Completar y Activar Torneo →
                                            </a>
                                        @else
                                            <a
                                                href="{{ route('matches.index', ['tournament_id' => $tournament->id]) }}"
                                                class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white no-underline hover:bg-blue-700"
                                            >
                                                <span>Administrar Partidos ({{ $tournament->matches_count }}) →</span>
                                            </a>
                                        @endif
                                    </div>
                                </div>

                                @if (empty($groupsData))
                                    <p class="py-3 text-center text-xs text-gray-500">
                                        Aún no hay selecciones inscritas en este borrador.
                                    </p>
                                @else
                                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                                        @foreach ($groupsData as $groupTitle => $members)
                                            <div class="rounded-lg border border-gray-200 bg-gray-50/60 p-3">
                                                <div class="mb-2 flex items-center justify-between">
                                                    <span class="text-xs font-bold uppercase tracking-wide text-blue-700">{{ $groupTitle }}</span>
                                                    <span class="text-[11px] font-medium text-gray-500">{{ count($members) }} equipos</span>
                                                </div>
                                                <div class="flex flex-wrap gap-1.5">
                                                    @foreach ($members as $member)
                                                        <span class="inline-flex items-center gap-1 rounded-md border border-gray-200 bg-white px-2.5 py-1 text-xs font-medium text-gray-800">
                                                            {{ $member->name }}
                                                            @if (!empty($member->short_name))
                                                                <span class="text-[10px] text-gray-400">({{ $member->short_name }})</span>
                                                            @endif
                                                        </span>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                {{-- CARTEL DE CAMPEÓN (SE MUESTRA SOLO CUANDO EL TORNEO TIENE CAMPEÓN DEFINIDO) --}}
                                @if ($champion)
                                    <div class="mt-4 border-t border-gray-100 pt-3">
                                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50/80 px-4 py-3">
                                            <div>
                                                <div class="text-[11px] font-bold uppercase tracking-wider text-amber-700">
                                                    Campeón del Torneo
                                                </div>
                                                <div class="text-sm font-bold text-gray-900">
                                                    {{ $champion->name }}
                                                    @if (!empty($champion->short_name))
                                                        <span class="ml-1 text-xs font-normal text-gray-500">({{ $champion->short_name }})</span>
                                                    @endif
                                                </div>
                                            </div>

                                            <span class="inline-flex items-center rounded-md border border-amber-200 bg-white px-2.5 py-1 text-xs font-semibold text-amber-800">
                                                Torneo Finalizado
                                            </span>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-3 py-10 text-center text-gray-500">
                            <p class="font-medium text-gray-700">No se encontraron torneos de Copa con ese criterio.</p>
                            @if ($search !== '' || $status !== 'all')
                                <a
                                    href="{{ route('tournaments-pro.index') }}"
                                    class="mt-3 inline-flex items-center rounded-lg border border-gray-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-gray-700 no-underline hover:bg-gray-50"
                                >
                                    ← Volver a ver todos los torneos de Copa
                                </a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const selectAll = document.getElementById('select-all');
    const checks = () => [...document.querySelectorAll('.row-check:not(:disabled)')];
    const actionsMenu = document.getElementById('actions-menu');
    const actionsToggle = document.getElementById('actions-menu-toggle');
    const actionsPanel = document.getElementById('actions-menu-panel');
    const editBtn = document.getElementById('edit-selected');
    const editHint = document.getElementById('edit-hint');
    const deleteBtn = document.getElementById('delete-selected');
    const deleteCount = document.getElementById('delete-count');

    function selectedChecks() {
        return checks().filter((input) => input.checked);
    }

    function setActionsMenuOpen(open) {
        if (!actionsPanel || !actionsToggle) return;
        actionsPanel.classList.toggle('hidden', !open);
        actionsToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function refreshActions() {
        const selected = selectedChecks();
        const count = selected.length;

        if (editBtn && editHint) {
            editBtn.disabled = count !== 1;
            editHint.textContent = count === 1 ? '' : 'Marca 1';
        }

        if (deleteBtn && deleteCount) {
            deleteBtn.disabled = count === 0;
            deleteCount.textContent = count > 0 ? `(${count})` : '';
        }

        if (selectAll) {
            const enabled = checks();
            selectAll.checked = enabled.length > 0 && enabled.every((input) => input.checked);
        }
    }

    actionsToggle?.addEventListener('click', (event) => {
        event.stopPropagation();
        setActionsMenuOpen(actionsPanel.classList.contains('hidden'));
    });

    document.addEventListener('click', (event) => {
        if (actionsMenu && !actionsMenu.contains(event.target)) {
            setActionsMenuOpen(false);
        }
    });

    editBtn?.addEventListener('click', () => {
        const selected = selectedChecks();
        if (selected.length === 1 && selected[0].dataset.editUrl) {
            window.location.href = selected[0].dataset.editUrl;
        }
    });

    selectAll?.addEventListener('change', () => {
        checks().forEach((input) => { input.checked = selectAll.checked; });
        refreshActions();
    });

    document.querySelectorAll('.row-check').forEach((input) => {
        input.addEventListener('change', refreshActions);
    });

    document.querySelectorAll('.cup-row[data-edit-url]').forEach((row) => {
        row.addEventListener('click', (event) => {
            if (event.target.closest('input') || event.target.closest('a') || event.target.closest('button')) return;
            window.location.href = row.dataset.editUrl;
        });
    });

    document.querySelectorAll('.toggle-drawer').forEach((btn) => {
        btn.addEventListener('click', (event) => {
            event.stopPropagation();
            const drawer = document.getElementById(btn.dataset.target);
            const arrow = btn.querySelector('.arrow');
            if (!drawer) return;

            const isHidden = drawer.classList.toggle('hidden');
            if (arrow) arrow.textContent = isHidden ? '▾' : '▴';
        });
    });

    refreshActions();
});
</script>
@endpush