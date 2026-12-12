@extends('layouts.crud')

@php
    $flashSuccess = session('success');
    $flashError = $errors->first();

    $formatLabels = \App\Models\Tournament::FORMATS ?? [];
    $selectedFormatLabel = $selectedTournament
        ? ($formatLabels[$selectedTournament->format] ?? $selectedTournament->format)
        : '—';

    $assignedTeams = collect($teams ?? [])
        ->filter(fn ($team) => in_array((int) $team->id, $selectedTeamIds ?? [], true))
        ->values();

    $teamGroupMap = collect($groupedTeams ?? [])
        ->flatMap(function ($members, $groupName) {
            return collect($members)->mapWithKeys(function ($team) use ($groupName) {
                $teamId = is_object($team) ? ($team->id ?? null) : ($team['id'] ?? null);
                return $teamId ? [(int) $teamId => (string) $groupName] : [];
            });
        });

    $resolveMatchGroup = function ($match) use ($teamGroupMap): string {
        $localId = (int) ($match->local_team_id ?? 0);
        $visitorId = (int) ($match->visitor_team_id ?? 0);
        $localGroup = $teamGroupMap->get($localId);
        $visitorGroup = $teamGroupMap->get($visitorId);

        if ($localGroup && $visitorGroup && $localGroup === $visitorGroup) {
            return $localGroup;
        }

        $roundName = (string) ($match->round_name ?? '');
        if (preg_match('/(Grupo\s+[A-Z0-9]+)/i', $roundName, $m)) {
            return trim($m[1]);
        }

        $notes = (string) ($match->notes ?? '');
        if (preg_match('/(Grupo\s+[A-Z0-9]+)/i', $notes, $m)) {
            return trim($m[1]);
        }

        return 'Sin grupo';
    };

    $isValidGroupMatch = function ($match) use ($teamGroupMap): bool {
        $localId = (int) ($match->local_team_id ?? 0);
        $visitorId = (int) ($match->visitor_team_id ?? 0);
        $localGroup = $teamGroupMap->get($localId);
        $visitorGroup = $teamGroupMap->get($visitorId);

        if ($localGroup && $visitorGroup) {
            return $localGroup === $visitorGroup;
        }

        $text = (string) ($match->round_name ?? '') . ' ' . (string) ($match->notes ?? '');
        return (bool) preg_match('/Grupo\s+[A-Z0-9]+/i', $text);
    };

    $resolveMatchdayNumber = function ($match): int {
        $text = (string) ($match->round_name ?? '') . ' ' . (string) ($match->notes ?? '');
        if (preg_match('/jornada\s*(\d+)/i', $text, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/\bj\s*(\d+)\b/i', $text, $m)) {
            return (int) $m[1];
        }
        if (is_numeric($match->matchday ?? null) && (int) $match->matchday > 0) {
            return (int) $match->matchday;
        }
        return 999;
    };

    $resolveMatchdayLabel = function ($match) use ($resolveMatchdayNumber): string {
        $num = $resolveMatchdayNumber($match);
        if ($num < 999) {
            return "Jornada {$num}";
        }
        return 'Jornada 1';
    };

    $sortGroups = function ($byGroupCollection) {
        return $byGroupCollection->sortBy(function ($matches, $groupLabel) {
            if (preg_match('/grupo\s*([a-z0-9]+)/i', (string) $groupLabel, $m)) {
                $token = strtoupper($m[1]);
                return ctype_digit($token) ? (1000 + (int) $token) : ord($token[0]);
            }
            return 9999;
        });
    };

    $sortMatchdays = function ($byMatchdayCollection) use ($resolveMatchdayNumber) {
        return $byMatchdayCollection->sortBy(function ($matchesOrGroups, $label) use ($resolveMatchdayNumber) {
            $firstItem = $matchesOrGroups->first();
            if ($firstItem instanceof \Illuminate\Support\Collection) {
                $firstItem = $firstItem->first();
            }
            if ($firstItem) {
                $num = $resolveMatchdayNumber($firstItem);
                if ($num < 999) {
                    return $num;
                }
            }
            if (preg_match('/(\d+)/', (string) $label, $m)) {
                return (int) $m[1];
            }
            return 999;
        });
    };

    $resolveMatchWinnerLabel = function ($match): ?string {
        if (($match->status ?? '') !== 'finished') {
            return null;
        }
        $localGoals = (int) ($match->local_goals ?? 0);
        $visitorGoals = (int) ($match->visitor_goals ?? 0);
        if ($localGoals > $visitorGoals) {
            return 'Ganador: ' . ($match->localTeam?->name ?? 'Local');
        }
        if ($visitorGoals > $localGoals) {
            return 'Ganador: ' . ($match->visitorTeam?->name ?? 'Visitante');
        }
        return 'Empate';
    };

    $groupMatchesCollection = collect($groupMatches ?? [])->filter($isValidGroupMatch);
    $hasGroupMatches = $groupMatchesCollection->isNotEmpty();
    $allGroupMatchesFinished = $hasGroupMatches
        && $groupMatchesCollection->every(fn ($m) => ($m->status ?? '') === 'finished');

    $groupedGroupMatches = $sortMatchdays(
        $groupMatchesCollection
            ->groupBy(fn ($match) => $resolveMatchdayLabel($match))
            ->map(function ($dayMatches) use ($resolveMatchGroup, $sortGroups) {
                return $sortGroups($dayMatches->groupBy(fn ($m) => $resolveMatchGroup($m)));
            })
    );

    $knockoutStageOrder = [
        'Cuartos de Final' => 1,
        'Semifinal' => 2,
        'Final' => 3,
    ];

    $knockoutMatchesCollection = collect($knockoutMatches ?? [])->filter(function ($match) {
        $round = trim((string) ($match->round_name ?? ''));
        $notes = trim((string) ($match->notes ?? ''));

        if (preg_match('/Grupo\s+[A-Z0-9]+/i', $round . ' ' . $notes)) {
            return false;
        }

        return in_array($round, ['Cuartos de Final', 'Semifinal', 'Final'], true)
            || in_array($notes, ['Cuartos de Final', 'Semifinal', 'Final'], true);
    });

    $hasKnockoutMatches = $knockoutMatchesCollection->isNotEmpty();
    $hasChampion = ! empty($champion);
    $disableGenerateKnockout = $hasKnockoutMatches || $hasChampion;
    $disableAdvanceRound = ! $hasKnockoutMatches || $hasChampion;

    $knockoutElimNamesByStage = collect($eliminationTree ?? [])
        ->mapWithKeys(function ($stage) {
            $name = trim((string) ($stage['name'] ?? ''));
            if (preg_match('/\(([^)]+)\)\s*$/u', $name, $m)) {
                return [trim($m[1]) => $name];
            }
            return [$name => $name];
        });

    $groupedKnockoutMatches = $knockoutMatchesCollection
        ->groupBy(function ($match) {
            $round = trim((string) ($match->round_name ?? ''));
            $notes = trim((string) ($match->notes ?? ''));
            return $round !== '' ? $round : ($notes !== '' ? $notes : 'Eliminatoria');
        })
        ->sortBy(fn ($games, $stageName) => $knockoutStageOrder[$stageName] ?? 99)
        ->map(function ($gamesInElim) use ($resolveMatchdayLabel, $sortMatchdays) {
            return $sortMatchdays(
                $gamesInElim->groupBy(fn ($match) => $resolveMatchdayLabel($match))
            );
        });

    // Ranking de terceros lugares o mejores segundos lugares (para torneos de 3 grupos)
    $isThreeGroupsTwoTeams = false;
    $thirdPlaceTeams = collect();

    if ($groupedTeams->count() === 3) {
        $groupSizes = $groupedTeams->map(fn ($members) => collect($members)->count())->unique()->values();
        $isThreeGroupsTwoTeams = $groupSizes->count() === 1 && (int) $groupSizes->first() === 2;
        $candidateIndex = $isThreeGroupsTwoTeams ? 1 : 2;

        $thirdPlaceTeams = $groupedTeams
            ->map(function ($members, $groupName) use ($candidateIndex) {
                $candidate = collect($members)->values()->get($candidateIndex);
                if (! $candidate) {
                    return null;
                }
                return [
                    'team' => $candidate,
                    'group_name' => $groupName,
                    'played' => (int) ($candidate->pivot->played ?? 0),
                    'won' => (int) ($candidate->pivot->won ?? 0),
                    'drawn' => (int) ($candidate->pivot->drawn ?? 0),
                    'lost' => (int) ($candidate->pivot->lost ?? 0),
                    'goals_for' => (int) ($candidate->pivot->goals_for ?? 0),
                    'goal_difference' => (int) ($candidate->pivot->goal_difference ?? 0),
                    'fair_play_points' => (int) ($candidate->pivot->fair_play_points ?? 0),
                    'points' => (int) ($candidate->pivot->points ?? 0),
                ];
            })
            ->filter()
            ->sort(function ($a, $b) {
                if ($b['points'] !== $a['points']) {
                    return $b['points'] <=> $a['points'];
                }
                if ($b['goal_difference'] !== $a['goal_difference']) {
                    return $b['goal_difference'] <=> $a['goal_difference'];
                }
                if ($b['goals_for'] !== $a['goals_for']) {
                    return $b['goals_for'] <=> $a['goals_for'];
                }
                if ($a['fair_play_points'] !== $b['fair_play_points']) {
                    return $a['fair_play_points'] <=> $b['fair_play_points'];
                }
                return strcmp((string) $a['team']->name, (string) $b['team']->name);
            })
            ->values();
    }

    $renderActionNotice = function (string $actionKey) use ($flashSuccess, $flashError) {
        if (session('gk_last_action') !== $actionKey) {
            return '';
        }
        if ($flashError) {
            return '<span style="color:#b91c1c;font-size:0.75rem;font-weight:600;">' . e($flashError) . '</span>';
        }
        if ($flashSuccess) {
            return '<span style="color:#047857;font-size:0.75rem;font-weight:600;">' . e($flashSuccess) . '</span>';
        }
        return '';
    };
@endphp

@section('title', 'Fase de Grupos y Eliminatorias')
@section('subtitle', 'Torneos')
@section('module', 'Grupos y Eliminatorias')

@section('actions')
    @if (Route::has('tournaments.index'))
        <a
            href="{{ route('tournaments.index') }}"
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 no-underline hover:bg-gray-50"
        >
            Volver a Torneos
        </a>
    @endif
    @if (Route::has('eliminations.index'))
        <a
            href="{{ route('eliminations.index') }}"
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 no-underline hover:bg-gray-50"
        >
            Eliminatorias
        </a>
    @endif
    @if (Route::has('matchdays.index'))
        <a
            href="{{ route('matchdays.index') }}"
            class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 no-underline hover:bg-gray-50"
        >
            Jornadas
        </a>
    @endif
    @if (Route::has('referee-cards.index'))
        <a
            href="{{ route('referee-cards.index') }}"
            class="inline-flex items-center justify-center rounded-lg border-0 bg-gray-900 px-4 py-2 text-sm font-semibold text-white no-underline hover:bg-gray-800"
        >
            Cédulas Arbitrales
        </a>
    @endif
@endsection

@section('content')
<div class="space-y-6">
    <p class="text-sm text-gray-600">
        Consulta los equipos del torneo y gestiona sorteo de grupos, jornadas, tablas de posiciones y eliminatorias.
    </p>

    {{-- Selector de torneo y configuración --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <form method="GET" action="{{ route('tournaments.groups-knockout') }}" class="flex flex-col gap-4 sm:flex-row sm:items-end">
            <div class="flex-1">
                <label for="tournament_id" class="mb-1.5 block text-sm font-semibold text-gray-700">Torneo activo</label>
                <select id="tournament_id" name="tournament_id" onchange="this.form.submit()" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-gray-900 focus:outline-none">
                    @forelse ($tournaments as $tournament)
                        <option value="{{ $tournament->id }}" @selected($selectedTournament?->id === $tournament->id)>
                            {{ $tournament->name }} @if($tournament->season) ({{ $tournament->season }}) @endif
                        </option>
                    @empty
                        <option value="">No hay torneos registrados</option>
                    @endforelse
                </select>
            </div>
        </form>

        @if ($selectedTournament)
            <div class="mt-4 grid grid-cols-1 gap-3 border-t border-gray-100 pt-4 text-xs sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-lg border border-gray-100 bg-gray-50 px-3.5 py-2.5">
                    <span class="block text-gray-500">Formato</span>
                    <span class="mt-0.5 block text-sm font-bold text-gray-800">{{ $selectedFormatLabel }}</span>
                </div>
                <div class="rounded-lg border border-gray-100 bg-gray-50 px-3.5 py-2.5">
                    <span class="block text-gray-500">Equipos configurados</span>
                    <span class="mt-0.5 block text-sm font-bold text-gray-800">{{ $selectedTournament->teams_count ?? 'Libre' }}</span>
                </div>
                <div class="rounded-lg border border-gray-100 bg-gray-50 px-3.5 py-2.5">
                    <span class="block text-gray-500">Grupos</span>
                    <span class="mt-0.5 block text-sm font-bold text-gray-800">{{ $selectedTournament->groups_count ?? '—' }}</span>
                </div>
                <div class="rounded-lg border border-gray-100 bg-gray-50 px-3.5 py-2.5">
                    <span class="block text-gray-500">Clasifican / grupo</span>
                    <span class="mt-0.5 block text-sm font-bold text-gray-800">{{ $selectedTournament->qualifiers_per_group ?? 2 }}</span>
                </div>
            </div>
        @endif
    </div>

    @if ($selectedTournament)
        {{-- 1. Equipos participantes (solo lectura) --}}
        <section id="sec-teams" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-bold text-gray-900">1. Equipos participantes</h2>
                    <p class="mt-0.5 text-xs text-gray-500">Equipos registrados en este torneo (solo consulta).</p>
                </div>
                <span class="inline-flex w-fit items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">
                    {{ $assignedTeams->count() }} {{ \Illuminate\Support\Str::plural('equipo', $assignedTeams->count()) }}
                </span>
            </div>

            @if ($assignedTeams->isEmpty())
                <p class="mt-3 text-sm text-gray-500">No hay equipos asignados a este torneo todavía.</p>
            @else
                <div class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                    @foreach ($assignedTeams as $team)
                        <div class="rounded-lg border border-gray-200 bg-gray-50 px-3.5 py-2 text-sm font-medium text-gray-800">
                            {{ $team->name }}
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- 2. Sorteo de grupos y generación de partidos --}}
        <section id="sec-draw" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @php
                $configuredGroups = (int) ($selectedTournament->groups_count ?? 0);
            @endphp
            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-bold text-gray-900">2. Sorteo de grupos y calendario</h2>
                    <p class="mt-0.5 text-xs text-gray-500">Sortea los grupos y genera sus jornadas y partidos (se reflejan en Eliminatorias y Jornadas).</p>
                </div>
                <span class="inline-flex w-fit items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">
                    @if ($configuredGroups > 0)
                        {{ $configuredGroups }} {{ \Illuminate\Support\Str::plural('grupo', $configuredGroups) }}
                    @else
                        Grupos sin configurar
                    @endif
                </span>
            </div>

            <div class="mt-4 flex flex-wrap items-center" style="gap: 20px;">
                <form method="POST" action="{{ route('tournaments.groups-knockout.draw-groups') }}" data-gk-form="draw-groups" class="flex flex-wrap items-center" style="gap: 12px;">
                    @csrf
                    <input type="hidden" name="tournament_id" value="{{ $selectedTournament->id }}">
                    @if ($configuredGroups >= 2)
                        <input type="hidden" name="group_count" value="{{ $configuredGroups }}">
                    @endif
                    <button
                        type="submit"
                        @disabled($hasGroupMatches)
                        style="background-color:{{ $hasGroupMatches ? '#9ca3af' : '#374151' }};color:#ffffff;padding:0.5rem 1.1rem;border-radius:0.5rem;font-size:0.875rem;font-weight:600;border:0;cursor:{{ $hasGroupMatches ? 'not-allowed' : 'pointer' }};opacity:{{ $hasGroupMatches ? '0.7' : '1' }};"
                    >
                        Sortear grupos
                    </button>
                    {!! $renderActionNotice('draw-groups') !!}
                </form>

                <form method="POST" action="{{ route('tournaments.groups-knockout.generate-group-matches') }}" data-gk-form="generate-group-matches" class="flex flex-wrap items-center" style="gap: 12px;">
                    @csrf
                    <input type="hidden" name="tournament_id" value="{{ $selectedTournament->id }}">
                    <button
                        type="submit"
                        @disabled($hasGroupMatches)
                        style="background-color:{{ $hasGroupMatches ? '#9ca3af' : '#111827' }};color:#ffffff;padding:0.5rem 1.1rem;border-radius:0.5rem;font-size:0.875rem;font-weight:600;border:0;cursor:{{ $hasGroupMatches ? 'not-allowed' : 'pointer' }};opacity:{{ $hasGroupMatches ? '0.7' : '1' }};"
                    >
                        Generar partidos de grupos
                    </button>
                    {!! $renderActionNotice('generate-group-matches') !!}
                </form>
            </div>
        </section>

        {{-- 3. Tablas de posiciones y jornadas por grupo --}}
        <section id="sec-groups" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @php
                $qualLimit = $isThreeGroupsTwoTeams ? 1 : (int) ($selectedTournament->qualifiers_per_group ?? 2);
                $groupCountForLabel = $groupedTeams->count() > 0 ? $groupedTeams->count() : (int) ($selectedTournament->groups_count ?? 0);
                if ($groupCountForLabel === 3 && $isThreeGroupsTwoTeams) {
                    $qualSummaryText = 'Eliminatoria 1 (Fase de Grupos): clasifica el mejor de cada grupo y el mejor segundo lugar a Semifinal.';
                } elseif ($groupCountForLabel === 3) {
                    $qualSummaryText = "Eliminatoria 1 (Fase de Grupos): clasifican los mejores {$qualLimit} de cada grupo y los 2 mejores terceros lugares.";
                } else {
                    $qualSummaryText = "Eliminatoria 1 (Fase de Grupos): clasifican los mejores {$qualLimit} de cada grupo.";
                }
            @endphp
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-bold text-gray-900">3. Tablas de posiciones y partidos de grupos</h2>
                    <p class="mt-0.5 text-xs text-gray-500">{{ $qualSummaryText }}</p>
                </div>
                <span class="inline-flex w-fit items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-bold text-gray-800">
                    Eliminatoria 1 (Fase de Grupos)
                </span>
            </div>

            @if ($groupedTeams->isEmpty())
                <p class="mt-3 text-sm text-gray-500">Aún no hay grupos sorteados para este torneo.</p>
            @else
                <div class="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-2">
                    @foreach ($groupedTeams as $groupName => $members)
                        <div class="rounded-lg border border-gray-200 p-4">
                            <h3 class="mb-3 text-sm font-bold text-gray-800">{{ $groupName }}</h3>
                            <div class="overflow-x-auto">
                                <table class="w-full border-collapse text-xs">
                                    <thead>
                                        <tr class="border-b border-gray-200 text-gray-500 uppercase">
                                            <th class="py-2 pr-3 text-left">Equipo</th>
                                            <th style="width:48px;text-align:center;" class="py-2">PJ</th>
                                            <th style="width:48px;text-align:center;" class="py-2">G</th>
                                            <th style="width:48px;text-align:center;" class="py-2">E</th>
                                            <th style="width:48px;text-align:center;" class="py-2">P</th>
                                            <th style="width:52px;text-align:center;" class="py-2">DG</th>
                                            <th style="width:48px;text-align:center;" class="py-2">FP</th>
                                            <th style="width:54px;text-align:center;" class="py-2">Pts</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($members as $idx => $team)
                                            @php
                                                $pivot = $team->pivot;
                                                $isQualified = ($pivot->status ?? null) === 'qualified' || ($idx < $qualLimit && ($pivot->played ?? 0) > 0);
                                            @endphp
                                            <tr class="border-b border-gray-100 {{ $isQualified ? 'bg-gray-50' : '' }}">
                                                <td class="py-2 pr-3 text-left font-semibold text-gray-800">{{ $team->name }}</td>
                                                <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $pivot->played ?? 0 }}</td>
                                                <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $pivot->won ?? 0 }}</td>
                                                <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $pivot->drawn ?? 0 }}</td>
                                                <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $pivot->lost ?? 0 }}</td>
                                                <td style="width:52px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $pivot->goal_difference ?? 0 }}</td>
                                                <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $pivot->fair_play_points ?? 0 }}</td>
                                                <td style="width:54px;text-align:center;" class="py-2 font-bold tabular-nums text-gray-900">{{ $pivot->points ?? 0 }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Tabla de mejores terceros o mejores segundos lugares (cuando hay 3 grupos) --}}
                @if ($thirdPlaceTeams->isNotEmpty())
                    @php
                        $bonusTitle = $isThreeGroupsTwoTeams
                            ? 'Tabla de mejores segundos lugares'
                            : 'Tabla de mejores terceros lugares';
                        $bonusSubtitle = $isThreeGroupsTwoTeams
                            ? 'El mejor 2.º lugar avanza a Semifinal para completar los 4 clasificados (desempate: Pts, DG, GF, Fair Play).'
                            : 'Los 2 mejores terceros avanzan a Cuartos de Final (desempate: Pts, DG, GF, Fair Play).';
                        $bonusBadge = $isThreeGroupsTwoTeams
                            ? 'Clasifica el mejor 2.º'
                            : 'Clasifican los 2 mejores';
                        $bonusQualCount = $isThreeGroupsTwoTeams ? 1 : 2;
                        $bonusQualifiedLabel = $isThreeGroupsTwoTeams ? 'Clasificado (2º)' : 'Clasificado (3º)';
                    @endphp
                    <div class="mt-6 rounded-lg border border-gray-200 bg-gray-50/40 p-4">
                        <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-gray-900">{{ $bonusTitle }}</h3>
                                <p class="text-xs text-gray-500">{{ $bonusSubtitle }}</p>
                            </div>
                            <span class="inline-flex w-fit items-center rounded-full bg-gray-200 px-2.5 py-0.5 text-xs font-semibold text-gray-800">
                                {{ $bonusBadge }}
                            </span>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-xs">
                                <thead>
                                    <tr class="border-b border-gray-200 text-gray-500 uppercase">
                                        <th style="width:42px;text-align:center;" class="py-2">#</th>
                                        <th class="py-2 pr-3 text-left">Equipo</th>
                                        <th style="width:90px;text-align:center;" class="py-2">Grupo</th>
                                        <th style="width:48px;text-align:center;" class="py-2">PJ</th>
                                        <th style="width:48px;text-align:center;" class="py-2">G</th>
                                        <th style="width:48px;text-align:center;" class="py-2">E</th>
                                        <th style="width:48px;text-align:center;" class="py-2">P</th>
                                        <th style="width:52px;text-align:center;" class="py-2">DG</th>
                                        <th style="width:48px;text-align:center;" class="py-2">FP</th>
                                        <th style="width:54px;text-align:center;" class="py-2">Pts</th>
                                        <th style="width:130px;text-align:center;" class="py-2">Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @for ($rankIdx = 0; $rankIdx < 3; $rankIdx++)
                                        @php
                                            $item = $allGroupMatchesFinished ? $thirdPlaceTeams->get($rankIdx) : null;
                                            $isBonusQualified = $item !== null && $rankIdx < $bonusQualCount && $item['played'] > 0;
                                        @endphp
                                        <tr class="border-b border-gray-100 {{ $isBonusQualified ? 'bg-white' : '' }}">
                                            <td style="width:42px;text-align:center;" class="py-2 font-bold tabular-nums text-gray-700">{{ $rankIdx + 1 }}</td>
                                            <td class="py-2 pr-3 text-left font-semibold text-gray-900">{{ $item ? $item['team']->name : '' }}</td>
                                            <td style="width:90px;text-align:center;" class="py-2 text-gray-600">{{ $item ? $item['group_name'] : '—' }}</td>
                                            <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $item ? $item['played'] : 0 }}</td>
                                            <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $item ? $item['won'] : 0 }}</td>
                                            <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $item ? $item['drawn'] : 0 }}</td>
                                            <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $item ? $item['lost'] : 0 }}</td>
                                            <td style="width:52px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $item ? $item['goal_difference'] : 0 }}</td>
                                            <td style="width:48px;text-align:center;" class="py-2 tabular-nums text-gray-700">{{ $item ? $item['fair_play_points'] : 0 }}</td>
                                            <td style="width:54px;text-align:center;" class="py-2 font-bold tabular-nums text-gray-900">{{ $item ? $item['points'] : 0 }}</td>
                                            <td style="width:130px;text-align:center;" class="py-2">
                                                @if (! $item || $item['played'] === 0)
                                                    <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-[11px] font-semibold text-gray-600">Pendiente</span>
                                                @elseif ($isBonusQualified)
                                                    <span class="rounded-full bg-gray-900 px-2.5 py-0.5 text-[11px] font-semibold text-white">{{ $bonusQualifiedLabel }}</span>
                                                @else
                                                    <span class="rounded-full bg-gray-200 px-2.5 py-0.5 text-[11px] font-semibold text-gray-600">No clasifica</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            @endif

            @if ($groupedGroupMatches->isNotEmpty())
                <div class="mt-6 space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 pb-2">
                        <h3 class="text-sm font-bold text-gray-800">Eliminatoria 1 (Fase de Grupos) — Jornadas</h3>
                    </div>
                    @foreach ($groupedGroupMatches as $matchdayLabel => $matchesByGroup)
                        @php
                            $totalDayMatches = $matchesByGroup->sum(fn ($list) => $list->count());
                        @endphp
                        <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-4">
                            <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-2">
                                <span class="text-sm font-bold uppercase tracking-wide text-gray-900">{{ $matchdayLabel }}</span>
                                <span class="rounded-full bg-gray-200 px-2.5 py-0.5 text-xs font-semibold text-gray-700">
                                    {{ $totalDayMatches }} {{ \Illuminate\Support\Str::plural('partido', $totalDayMatches) }}
                                </span>
                            </div>

                            <div class="space-y-4">
                                @foreach ($matchesByGroup as $groupLabel => $dayMatches)
                                    <div class="rounded-lg border border-gray-200 bg-white p-3.5">
                                        <div class="mb-2.5 text-xs font-bold uppercase tracking-wider text-gray-800">
                                            {{ $groupLabel }}
                                        </div>
                                        <div class="space-y-2.5">
                                            @foreach ($dayMatches as $match)
                                                <div class="flex flex-col justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50/40 p-3 sm:flex-row sm:items-center">
                                                    <div class="text-sm">
                                                        <span class="font-semibold text-gray-800">{{ $match->localTeam?->name ?? 'Local' }}</span>
                                                        <span class="mx-1.5 text-gray-400">vs</span>
                                                        <span class="font-semibold text-gray-800">{{ $match->visitorTeam?->name ?? 'Visitante' }}</span>
                                                    </div>

                                                    <div class="flex flex-wrap items-center" style="gap: 12px;">
                                                        <span class="rounded-md border border-gray-200 bg-white px-3 py-1 text-sm font-bold tabular-nums text-gray-900">
                                                            {{ (int) ($match->local_goals ?? 0) }} - {{ (int) ($match->visitor_goals ?? 0) }}
                                                        </span>

                                                        @if ($match->refereeCard && Route::has('referee-cards.edit'))
                                                            <a href="{{ route('referee-cards.edit', $match->refereeCard) }}" class="rounded border border-gray-300 bg-white px-3 py-1 text-xs font-semibold text-gray-700 no-underline hover:bg-gray-50">
                                                                Editar cédula
                                                            </a>
                                                        @elseif (Route::has('referee-cards.create'))
                                                            <a href="{{ route('referee-cards.create', ['match_id' => $match->id]) }}" class="rounded border border-gray-300 bg-white px-3 py-1 text-xs font-semibold text-gray-700 no-underline hover:bg-gray-50">
                                                                Cédula arbitral
                                                            </a>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- 4. Eliminatorias directas --}}
        <section id="sec-knockout" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                <div>
                    <h2 class="text-base font-bold text-gray-900">4. Eliminatorias</h2>
                    <p class="mt-0.5 text-xs text-gray-500">Genera los cruces con los clasificados de cada grupo y avanza de ronda.</p>
                </div>
                <div class="flex flex-wrap items-center" style="gap: 16px;">
                    <form method="POST" action="{{ route('tournaments.groups-knockout.generate-knockout') }}" data-gk-form="generate-knockout" class="flex flex-wrap items-center" style="gap: 12px;">
                        @csrf
                        <input type="hidden" name="tournament_id" value="{{ $selectedTournament->id }}">
                        <button
                            type="submit"
                            @disabled($disableGenerateKnockout)
                            style="background-color:{{ $disableGenerateKnockout ? '#9ca3af' : '#374151' }};color:#ffffff;padding:0.5rem 1.1rem;border-radius:0.5rem;font-size:0.875rem;font-weight:600;border:0;cursor:{{ $disableGenerateKnockout ? 'not-allowed' : 'pointer' }};opacity:{{ $disableGenerateKnockout ? '0.7' : '1' }};"
                        >
                            Generar eliminatoria
                        </button>
                        {!! $renderActionNotice('generate-knockout') !!}
                    </form>

                    <form method="POST" action="{{ route('tournaments.groups-knockout.advance-round') }}" data-gk-form="advance-round" class="flex flex-wrap items-center" style="gap: 12px;">
                        @csrf
                        <input type="hidden" name="tournament_id" value="{{ $selectedTournament->id }}">
                        <button
                            type="submit"
                            @disabled($disableAdvanceRound)
                            style="background-color:{{ $disableAdvanceRound ? '#9ca3af' : '#111827' }};color:#ffffff;padding:0.5rem 1.1rem;border-radius:0.5rem;font-size:0.875rem;font-weight:600;border:0;cursor:{{ $disableAdvanceRound ? 'not-allowed' : 'pointer' }};opacity:{{ $disableAdvanceRound ? '0.7' : '1' }};"
                        >
                            Avanzar ronda
                        </button>
                        {!! $renderActionNotice('advance-round') !!}
                    </form>
                </div>
            </div>

            @if ($champion)
                <div class="mt-4 rounded-lg border border-gray-300 bg-gray-50 px-4 py-3 text-sm font-bold text-gray-900">
                    Campeón del torneo: {{ $champion->name }}
                </div>
            @endif

            @if ($groupedKnockoutMatches->isNotEmpty())
                <div class="mt-4 space-y-5">
                    @foreach ($groupedKnockoutMatches as $stageName => $matchdays)
                        @php
                            $resolvedElimTitle = $knockoutElimNamesByStage->get($stageName)
                                ?? ('Eliminatoria ' . ($loop->iteration + 1) . " ({$stageName})");
                        @endphp
                        <div class="rounded-xl border border-gray-200 bg-gray-50/50 p-4">
                            <div class="mb-3 flex items-center justify-between border-b border-gray-200 pb-2">
                                <h3 class="text-sm font-bold text-gray-900">{{ $resolvedElimTitle }}</h3>
                                <span class="rounded-full bg-gray-200 px-2.5 py-0.5 text-xs font-semibold text-gray-800">
                                    {{ $matchdays->count() }} {{ \Illuminate\Support\Str::plural('jornada', $matchdays->count()) }}
                                </span>
                            </div>

                            <div class="space-y-4">
                                @foreach ($matchdays as $matchdayLabel => $dayMatches)
                                    <div class="rounded-lg border border-gray-200 bg-white p-3">
                                        <div class="mb-2.5 flex items-center justify-between">
                                            <span class="text-xs font-bold uppercase tracking-wide text-gray-800">
                                                {{ $matchdayLabel }}
                                            </span>
                                            <span class="text-xs text-gray-500">
                                                {{ $dayMatches->count() }} {{ \Illuminate\Support\Str::plural('partido', $dayMatches->count()) }}
                                            </span>
                                        </div>

                                        <div class="space-y-2.5">
                                            @foreach ($dayMatches as $match)
                                                @php
                                                    $winnerLabel = $resolveMatchWinnerLabel($match);
                                                @endphp
                                                <div class="flex flex-col justify-between gap-3 rounded-lg border border-gray-200 p-3 sm:flex-row sm:items-center">
                                                    <div class="flex flex-wrap items-center gap-2 text-sm">
                                                        <span class="font-semibold text-gray-800">{{ $match->localTeam?->name ?? 'Local' }}</span>
                                                        <span class="mx-1 text-gray-400">vs</span>
                                                        <span class="font-semibold text-gray-800">{{ $match->visitorTeam?->name ?? 'Visitante' }}</span>
                                                        @if ($winnerLabel)
                                                            <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-bold text-gray-900">
                                                                {{ $winnerLabel }}
                                                            </span>
                                                        @endif
                                                    </div>

                                                    <div class="flex flex-wrap items-center" style="gap: 12px;">
                                                        <span class="rounded-md border border-gray-200 bg-gray-50 px-3 py-1 text-sm font-bold tabular-nums text-gray-900">
                                                            {{ (int) ($match->local_goals ?? 0) }} - {{ (int) ($match->visitor_goals ?? 0) }}
                                                        </span>

                                                        @if ($match->refereeCard && Route::has('referee-cards.edit'))
                                                            <a href="{{ route('referee-cards.edit', $match->refereeCard) }}" class="rounded border border-gray-300 bg-white px-3 py-1 text-xs font-semibold text-gray-700 no-underline hover:bg-gray-50">
                                                                Editar cédula
                                                            </a>
                                                        @elseif (Route::has('referee-cards.create'))
                                                            <a href="{{ route('referee-cards.create', ['match_id' => $match->id]) }}" class="rounded border border-gray-300 bg-white px-3 py-1 text-xs font-semibold text-gray-700 no-underline hover:bg-gray-50">
                                                                Cédula arbitral
                                                            </a>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
</div>

<script>
    (function () {
        const scrollKey = 'gk_scroll_y';

        document.querySelectorAll('form[data-gk-form]').forEach((form) => {
            form.addEventListener('submit', () => {
                sessionStorage.setItem(scrollKey, String(window.scrollY || window.pageYOffset || 0));
            });
        });

        const savedY = sessionStorage.getItem(scrollKey);
        if (savedY !== null) {
            const y = parseInt(savedY, 10);
            sessionStorage.removeItem(scrollKey);
            if (!Number.isNaN(y)) {
                window.scrollTo(0, y);
            }
        }
    })();
</script>
@endsection