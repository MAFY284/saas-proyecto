<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $tournament->name }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 12px;
            color: #111827;
            margin: 24px;
        }
        .header-box {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 16px;
        }
        .title {
            font-size: 20px;
            font-weight: bold;
            margin: 0 0 6px 0;
        }
        .badge {
            display: inline-block;
            padding: 2px 8px;
            font-size: 10px;
            font-weight: bold;
            border-radius: 6px;
            background: #f3f4f6;
            color: #374151;
            margin-left: 6px;
        }
        .badge-finished {
            background: #dcfce7;
            color: #166534;
        }
        .meta {
            font-size: 11px;
            color: #4b5563;
        }
        .champion-box {
            background: #0f172a;
            color: #ffffff;
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 16px;
        }
        .champion-label {
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #cbd5e1;
            margin-bottom: 4px;
        }
        .champion-name {
            font-size: 20px;
            font-weight: bold;
        }
        .bye-box {
            border: 1px solid #e5e7eb;
            background: #f9fafb;
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 14px;
            font-size: 11px;
        }
        .round-box {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 14px;
            margin-bottom: 14px;
        }
        .round-title {
            font-size: 13px;
            font-weight: bold;
            margin: 0 0 10px 0;
        }
        .match-row {
            border-top: 1px solid #f3f4f6;
            padding: 8px 0;
            font-size: 11px;
        }
        .match-row:first-child {
            border-top: 0;
            padding-top: 0;
        }
        .score {
            display: inline-block;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 2px 8px;
            font-weight: bold;
            margin: 0 6px;
        }
    </style>
</head>
<body>
    @php
        $roundsData = $rounds ?? ($tournament->games ?? collect())->sortBy('id')->groupBy('matchday');
        $byeList = $byeTeams ?? collect();
        $championModel = $champion ?? null;
    @endphp

    <div class="header-box">
        <p class="title">
            {{ $tournament->name }}
            <span class="badge">{{ strtoupper($tournament->format ?? '') }}</span>
            <span class="badge badge-finished">{{ $tournament->statusLabel() }}</span>
        </p>
        <div class="meta">
            Liga: {{ $tournament->league->name ?? 'N/A' }}
            @if ($tournament->start_date)
                • Fecha: {{ $tournament->start_date->format('d/m/Y') }}
            @endif
        </div>
    </div>

    @if ($championModel)
        <div class="champion-box">
            <div class="champion-label">Campeón del torneo {{ strtolower($tournament->formatLabel()) }}</div>
            <div class="champion-name">{{ $championModel->name }}</div>
        </div>
    @endif

    @if ($byeList->isNotEmpty())
        <div class="bye-box">
            <strong>Pase directo (BYE) a Eliminatoria 2:</strong> {{ $byeList->pluck('name')->join(', ') }}
        </div>
    @endif

    @foreach ($roundsData as $matchday => $roundGames)
        <div class="round-box">
            <p class="round-title">
                Eliminatoria {{ $matchday }} • Jornada {{ $loop->iteration }}
                ({{ $roundGames->count() }} {{ $roundGames->count() === 1 ? 'partido' : 'partidos' }})
            </p>
            @foreach ($roundGames as $game)
                @php
                    $tieneCedula = $game->refereeCard !== null;
                    $golesLocal = $tieneCedula ? $game->refereeCard->local_score : $game->local_goals;
                    $golesVisitante = $tieneCedula ? $game->refereeCard->visitor_score : $game->visitor_goals;
                    $estaFinalizado = $game->status === 'finished' || $tieneCedula;
                    $nombreCancha = $game->refereeCard?->field?->name ?? $game->field?->name ?? 'Sin asignar';
                    $fechaHora = $game->date_time
                        ? \Illuminate\Support\Carbon::parse($game->date_time)->format('H:i') . ' hrs • ' . \Illuminate\Support\Carbon::parse($game->date_time)->format('d/m/Y')
                        : '';
                @endphp
                <div class="match-row">
                    <div>
                        @if ($fechaHora !== '')
                            {{ $fechaHora }} •
                        @endif
                        Cancha: {{ $nombreCancha }}
                    </div>
                    <div style="margin-top: 4px;">
                        <strong>{{ $game->localTeam->name ?? 'Por definir' }}</strong>
                        @if ($estaFinalizado)
                            <span class="score">{{ $golesLocal ?? 0 }} - {{ $golesVisitante ?? 0 }}</span>
                        @else
                            <span class="score">vs</span>
                        @endif
                        <span>{{ $game->visitorTeam->name ?? 'Por definir' }}</span>
                        <span class="badge">
                            {{ $estaFinalizado ? 'Finalizado' : $game->statusLabel() }}
                        </span>
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
</body>
</html>