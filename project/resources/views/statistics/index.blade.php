@extends('layouts.crud')

@section('title', 'Estadísticas')
@section('subtitle', 'Gestión')
@section('module', 'Estadísticas')

@php
    $canAccessCards = auth()->user()->canAccess('referee_cards');
@endphp

@section('header-search')
    <div>
        <label for="match-selector" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500">
            Partido con cédula activa
        </label>
        <select
            id="match-selector"
            aria-label="Seleccionar partido con cédula activa"
            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-blue-600 focus:outline focus:outline-2 focus:outline-offset-1 focus:outline-blue-600 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
            @disabled($cards === [])
        >
            @if ($cards === [])
                <option value="">No hay cédulas activas</option>
            @else
                @foreach ($cards as $cardOption)
                    <option
                        value="{{ $cardOption['id'] }}"
                        @selected($selectedCardId === $cardOption['id'])
                    >
                        {{ $cardOption['option_label'] }}
                    </option>
                @endforeach
            @endif
        </select>
    </div>
@endsection

@section('actions')
    @if ($canAccessCards)
        <a
            href="{{ route('referee-cards.index') }}"
            class="inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white no-underline hover:bg-blue-700"
        >
            Ir a Cédulas arbitrales
        </a>
    @endif

    <button
        type="button"
        id="refresh-stats-btn"
        class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50"
    >
        <svg class="h-4 w-4 shrink-0 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
        </svg>
        Actualizar
    </button>
@endsection

@section('header-right')
    <div class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-1.5 text-xs text-gray-600">
        <span id="sync-dot" style="width: 8px; height: 8px; border-radius: 9999px; background-color: #10b981; display: inline-block;"></span>
        <span id="sync-status">Sincronizado en tiempo real</span>
    </div>
@endsection

@section('content')
    <style>
        .stats-kpi-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.75rem;
        }
        @media (min-width: 1024px) {
            .stats-kpi-grid {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }
        .stats-charts-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 1.25rem;
        }
        @media (min-width: 1200px) {
            .stats-charts-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        .stats-chart-box {
            position: relative;
            width: 100%;
            height: 290px;
        }
        .stats-chart-box canvas {
            display: block;
            width: 100%;
            height: 100%;
        }
    </style>

    <div id="stats-empty-state" class="{{ $stats !== null ? 'hidden' : '' }}">
        <div class="mx-auto my-8 max-w-lg rounded-xl border border-dashed border-gray-300 bg-gray-50 px-6 py-10 text-center">
            <p class="text-base font-semibold text-gray-800">No hay cédulas activas</p>
            <p class="mt-2 text-sm text-gray-500">
                Las estadísticas se generan automáticamente en cuanto se registra una cédula arbitral en el módulo de Cédulas arbitrales.
            </p>
            @if ($canAccessCards)
                <div class="mt-5">
                    <a
                        href="{{ route('referee-cards.create') }}"
                        class="inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white no-underline hover:bg-blue-700"
                    >
                        Crear Cédula arbitral
                    </a>
                </div>
            @endif
        </div>
    </div>

    <div id="stats-dashboard" class="space-y-6 {{ $stats === null ? 'hidden' : '' }}">
        {{-- Encabezado del partido seleccionado --}}
        <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 sm:p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p id="stat-tournament" class="text-xs font-semibold uppercase tracking-wide text-blue-600">—</p>
                    <h2 id="stat-match-label" class="mt-0.5 text-lg font-bold text-gray-900 sm:text-xl">—</h2>
                    <p id="stat-match-meta" class="mt-1 text-xs text-gray-500">—</p>
                </div>
                <div class="flex items-center gap-3">
                    <div class="rounded-lg border border-gray-200 bg-white px-4 py-2 text-center">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Marcador</p>
                        <p id="stat-score" class="text-xl font-bold text-gray-900">—</p>
                    </div>
                </div>
            </div>
            <div id="stat-observations-box" class="mt-3 hidden rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs text-gray-600">
                <span class="font-semibold text-gray-700">Observaciones:</span>
                <span id="stat-observations"></span>
            </div>
        </div>

        {{-- Tarjetas KPI --}}
        <div class="stats-kpi-grid">
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Jugadores en cédula</p>
                <p id="kpi-players" class="mt-1 text-2xl font-bold text-gray-900">0</p>
                <p id="kpi-players-sub" class="mt-1 text-xs text-gray-500">0 titulares · 0 suplentes</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Goles del partido</p>
                <p id="kpi-goals" class="mt-1 text-2xl font-bold text-blue-600">0</p>
                <p id="kpi-goals-sub" class="mt-1 text-xs text-gray-500">0 local · 0 visitante</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Tarjetas amarillas</p>
                <p id="kpi-yellow" class="mt-1 text-2xl font-bold text-amber-600">0</p>
                <p id="kpi-yellow-sub" class="mt-1 text-xs text-gray-500">Amonestaciones</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Tarjetas rojas</p>
                <p id="kpi-red" class="mt-1 text-2xl font-bold text-red-600">0</p>
                <p id="kpi-red-sub" class="mt-1 text-xs text-gray-500">0 directas · 0 indirectas</p>
            </div>
        </div>

        {{-- Gráficas estilo Matplotlib --}}
        <div class="stats-charts-grid">
            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-gray-800">Comparativa por equipo</h3>
                    <button
                        type="button"
                        data-download-chart="chart-team-comparison"
                        class="cursor-pointer rounded border border-gray-200 bg-gray-50 px-2 py-1 text-xs font-medium text-gray-600 hover:bg-gray-100"
                    >
                        Guardar PNG
                    </button>
                </div>
                <div class="stats-chart-box">
                    <canvas id="chart-team-comparison"></canvas>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-gray-800">Goleadores / Goles del partido</h3>
                    <button
                        type="button"
                        data-download-chart="chart-scorers"
                        class="cursor-pointer rounded border border-gray-200 bg-gray-50 px-2 py-1 text-xs font-medium text-gray-600 hover:bg-gray-100"
                    >
                        Guardar PNG
                    </button>
                </div>
                <div class="stats-chart-box">
                    <canvas id="chart-scorers"></canvas>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-gray-800">Distribución disciplinaria</h3>
                    <button
                        type="button"
                        data-download-chart="chart-discipline"
                        class="cursor-pointer rounded border border-gray-200 bg-gray-50 px-2 py-1 text-xs font-medium text-gray-600 hover:bg-gray-100"
                    >
                        Guardar PNG
                    </button>
                </div>
                <div class="stats-chart-box">
                    <canvas id="chart-discipline"></canvas>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-white p-4">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-gray-800">Alineación registrada (Titulares vs Suplentes)</h3>
                    <button
                        type="button"
                        data-download-chart="chart-lineup"
                        class="cursor-pointer rounded border border-gray-200 bg-gray-50 px-2 py-1 text-xs font-medium text-gray-600 hover:bg-gray-100"
                    >
                        Guardar PNG
                    </button>
                </div>
                <div class="stats-chart-box">
                    <canvas id="chart-lineup"></canvas>
                </div>
            </div>
        </div>

        {{-- Tabla de detalle de jugadores de la cédula --}}
        <div class="rounded-xl border border-gray-200 bg-white">
            <div class="flex flex-col gap-3 border-b border-gray-200 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-gray-800">Detalle por jugador en la cédula</h3>
                    <p class="text-xs text-gray-500">Registros individuales capturados en la cédula arbitral del partido seleccionado.</p>
                </div>
                <div class="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 text-xs">
                    <button type="button" data-team-filter="all" class="team-filter-btn cursor-pointer rounded-md bg-white px-3 py-1 font-semibold text-gray-800 shadow-xs">Todos</button>
                    <button type="button" data-team-filter="local" id="filter-local-btn" class="team-filter-btn cursor-pointer rounded-md px-3 py-1 font-medium text-gray-600 hover:text-gray-800">Local</button>
                    <button type="button" data-team-filter="visitor" id="filter-visitor-btn" class="team-filter-btn cursor-pointer rounded-md px-3 py-1 font-medium text-gray-600 hover:text-gray-800">Visitante</button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full border-collapse text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500">
                            <th class="px-4 py-3">Jugador</th>
                            <th class="px-4 py-3">Equipo</th>
                            <th class="px-4 py-3">Rol</th>
                            <th class="px-4 py-3 text-center">Goles</th>
                            <th class="px-4 py-3 text-center">Amarillas</th>
                            <th class="px-4 py-3 text-center">R. directa</th>
                            <th class="px-4 py-3 text-center">R. indirecta</th>
                        </tr>
                    </thead>
                    <tbody id="stats-players-tbody">
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-sm text-gray-500">
                                Sin registros de jugadores.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@include('statistics._scripts')
