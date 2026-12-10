@extends('layouts.crud')

@php
    $isRelampago = in_array($tournament->format, ['knockout', 'relampago'], true);
@endphp

@section('title', $tournament->name)
@section('module', $isRelampago ? 'Torneo Relámpago' : 'Detalle del Torneo')

@section('content')
    <div class="max-w-5xl mx-auto space-y-6">
        <div class="flex items-center justify-between gap-3">
            <a href="{{ route('tournaments.pdf', $tournament) }}"
               class="px-4 py-2 bg-white border border-gray-300 text-gray-800 rounded-lg hover:bg-gray-50 text-sm font-semibold shadow-sm no-underline">
                Descargar PDF
            </a>

            <a href="{{ route('tournaments.index') }}"
               class="px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 text-sm font-semibold no-underline">
                Volver a Torneos
            </a>
        </div>

        <div class="bg-white p-6 rounded-lg shadow-sm border border-gray-200 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-3">
                    <h1 class="text-2xl font-bold text-gray-900">{{ $tournament->name }}</h1>
                    <span class="px-2.5 py-0.5 text-xs font-semibold rounded-full bg-gray-100 text-gray-800 uppercase">
                        {{ $tournament->formatLabel() }}
                    </span>
                    <span class="px-2.5 py-0.5 text-xs font-semibold rounded-full
                        {{ $tournament->status === 'finished' ? 'bg-emerald-100 text-emerald-800' : '' }}
                        {{ $tournament->status === 'active' ? 'bg-gray-100 text-gray-800 border border-gray-300' : '' }}
                        {{ $tournament->status === 'cancelled' ? 'bg-gray-100 text-gray-500 line-through' : '' }}
                        {{ $tournament->status === 'draft' ? 'bg-gray-100 text-gray-600' : '' }}">
                        {{ $tournament->statusLabel() }}
                    </span>
                </div>
                <p class="text-sm text-gray-500 mt-1">
                    Liga: <span class="font-medium text-gray-700">{{ $tournament->league->name ?? 'N/A' }}</span> •
                    Fecha: <span class="font-medium text-gray-700">{{ optional($tournament->start_date)->format('d/m/Y') }}</span>
                </p>
            </div>

            <div class="flex items-center gap-3">
                @if($tournament->status === 'draft')
                    <form action="{{ route('tournaments.activate', $tournament) }}" method="POST">
                        @csrf
                        <button type="submit"
                            class="px-4 py-2 bg-gray-900 text-white rounded-lg hover:bg-gray-800 text-sm font-semibold transition border-0 cursor-pointer">
                            Activar torneo
                        </button>
                    </form>
                @endif

                @if($isRelampago && $tournament->status === 'active')
                    <form action="{{ route('tournaments.advance', $tournament) }}" method="POST">
                        @csrf
                        <button type="submit"
                            class="px-4 py-2 rounded-lg text-sm font-semibold transition border-0 {{ $canAdvance ? 'bg-gray-900 text-white hover:bg-gray-800 cursor-pointer' : 'bg-gray-200 text-gray-500 hover:bg-gray-300' }}"
                            title="{{ $canAdvance ? 'Generar llaves de la siguiente eliminatoria' : 'Registra las cédulas arbitrales de la eliminatoria actual para habilitar' }}">
                            Avanzar a la siguiente eliminatoria →
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if($tournament->status === 'cancelled')
            <div class="bg-gray-50 border border-gray-300 text-gray-800 px-4 py-3 rounded-lg text-sm font-medium">
                Este torneo se encuentra <strong>Cancelado</strong>. No se pueden registrar marcadores ni avanzar de eliminatoria.
            </div>
        @elseif($tournament->status === 'draft')
            <div class="bg-gray-50 border border-gray-300 text-gray-800 px-4 py-3 rounded-lg text-sm font-medium">
                Este torneo está en <strong>Borrador</strong>. Usa el botón <strong>Activar torneo</strong> o cámbialo a estado <strong>Activo</strong> desde Editar Torneo para iniciar la competencia y avanzar eliminatorias.
            </div>
        @endif

        @if($champion)
            <div class="bg-gray-900 text-white p-6 rounded-xl shadow-sm flex items-center justify-between">
                <div>
                    <p class="text-xs uppercase tracking-wider font-bold text-gray-300">Campeón del Torneo Relámpago</p>
                    <h2 class="text-3xl font-extrabold mt-1">🏆 {{ $champion->name }}</h2>
                </div>
            </div>
        @endif

        @if($byeTeams->isNotEmpty())
            <div class="bg-gray-50 border border-gray-200 text-gray-800 px-4 py-3 rounded-lg text-sm">
                <span class="font-bold text-gray-900">Pase directo (BYE) a Eliminatoria 2:</span>
                {{ $byeTeams->pluck('name')->join(', ') }}
            </div>
        @endif

        @forelse($rounds as $matchday => $games)
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden">
                <div class="bg-gray-50 px-6 py-3 border-b border-gray-200 flex items-center justify-between">
                    <h3 class="font-bold text-gray-800">
                        Eliminatoria {{ $matchday }} • Jornada {{ $loop->iteration }}
                    </h3>
                    <span class="text-xs text-gray-500">{{ $games->count() }} {{ $games->count() === 1 ? 'partido' : 'partidos' }}</span>
                </div>

                <div class="divide-y divide-gray-100">
                    @foreach($games as $game)
                        @php
                            $tieneCedula = $game->refereeCard !== null;
                            $golesLocal = $tieneCedula ? $game->refereeCard->local_score : $game->local_goals;
                            $golesVisitante = $tieneCedula ? $game->refereeCard->visitor_score : $game->visitor_goals;
                            $estaFinalizado = $game->status === 'finished' || $tieneCedula;
                            $hayEmpate = $estaFinalizado && ((int) ($golesLocal ?? 0) === (int) ($golesVisitante ?? 0));
                            $puedeIrACedula = ! in_array($tournament->status, ['cancelled', 'draft'], true)
                                && (! $estaFinalizado || $hayEmpate);
                            $nombreCancha = $game->refereeCard?->field?->name ?? $game->field?->name ?? 'Sin asignar';
                        @endphp

                        <div class="p-4 md:px-6 flex flex-col md:flex-row md:items-center justify-between gap-4 hover:bg-gray-50/50">
                            <div class="text-xs text-gray-500 min-w-[165px]">
                                <div class="font-semibold text-gray-700">{{ $game->date_time->format('H:i') }} hrs • {{ $game->date_time->format('d/m/Y') }}</div>
                                <div>Jornada {{ $game->matchday ?? $loop->parent->iteration }} • Cancha: {{ $nombreCancha }}</div>
                            </div>

                            <div class="flex-1 flex items-center justify-center gap-3">
                                <div class="flex-1 text-right text-sm {{ $estaFinalizado && (int) $golesLocal > (int) $golesVisitante ? 'text-gray-900 font-bold' : 'text-gray-600 font-medium' }}">
                                    {{ $game->localTeam->name }}
                                </div>

                                <div class="px-3 py-1 rounded-lg bg-gray-100 border border-gray-200 font-bold text-sm text-gray-900 min-w-[84px] text-center">
                                    @if($estaFinalizado)
                                        {{ $golesLocal ?? 0 }} - {{ $golesVisitante ?? 0 }}
                                    @else
                                        vs
                                    @endif
                                </div>

                                <div class="flex-1 text-left text-sm {{ $estaFinalizado && (int) $golesVisitante > (int) $golesLocal ? 'text-gray-900 font-bold' : 'text-gray-600 font-medium' }}">
                                    {{ $game->visitorTeam->name }}
                                </div>
                            </div>

                            <div class="flex items-center justify-end gap-2 min-w-[175px]">
                                @if($estaFinalizado)
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-emerald-100 text-emerald-800">
                                        Finalizado
                                    </span>
                                @elseif($tournament->status === 'cancelled')
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-500">
                                        Cancelado
                                    </span>
                                @elseif($tournament->status === 'draft')
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-gray-100 text-gray-600">
                                        Borrador
                                    </span>
                                @endif

                                @if($puedeIrACedula)
                                    @if($game->refereeCard)
                                        <a href="{{ route('referee-cards.edit', $game->refereeCard) }}"
                                           class="px-3 py-1.5 bg-white text-gray-700 border border-gray-300 text-xs font-semibold rounded-lg hover:bg-gray-50 no-underline">
                                            Editar Cédula Arb. →
                                        </a>
                                    @else
                                        <a href="{{ route('referee-cards.create', ['match_id' => $game->id]) }}"
                                           class="px-3 py-1.5 bg-gray-900 text-white text-xs font-semibold rounded-lg hover:bg-gray-800 no-underline">
                                            Cédula Arb. →
                                        </a>
                                    @endif
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="bg-white p-8 rounded-lg border border-gray-200 text-center text-gray-500 text-sm">
                No hay partidos generados para este torneo.
            </div>
        @endforelse
    </div>
@endsection