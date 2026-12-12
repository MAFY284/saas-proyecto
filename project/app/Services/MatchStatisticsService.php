<?php

namespace App\Services;

use App\Models\RefereeCard;
use App\Models\RefereeCardPlayer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MatchStatisticsService
{
    private const VERSION_KEY = 'statistics:version';
    private const CARDS_LIST_KEY = 'statistics:active_cards';
    private const CARD_STATS_PREFIX = 'statistics:card:v2:';
    private const CACHE_TTL_SECONDS = 300;

    /**
     * Trigger de aplicación: invalida y refresca el caché de estadísticas
     * cada vez que se crea, actualiza o elimina una cédula arbitral o sus registros.
     */
    public function refreshFromRefereeCard(?int $refereeCardId = null): void
    {
        try {
            Cache::forget(self::CARDS_LIST_KEY);

            if ($refereeCardId !== null) {
                Cache::forget(self::CARD_STATS_PREFIX.$refereeCardId);
            }

            Cache::forever(self::VERSION_KEY, (string) microtime(true));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Genera una huella ligera para detectar cambios en tiempo real
     * (combina el trigger de caché con un conteo rápido de las tablas de cédulas).
     */
    public function syncFingerprint(): string
    {
        $triggerVersion = '0';

        try {
            $triggerVersion = (string) Cache::get(self::VERSION_KEY, '0');
        } catch (\Throwable $e) {
            report($e);
        }

        $cardsMeta = DB::table('referee_cards')
            ->selectRaw('COUNT(*) as total, COALESCE(MAX(id), 0) as max_id, COALESCE(MAX(updated_at), "") as last_updated')
            ->first();

        $playersMeta = DB::table('referee_card_players')
            ->selectRaw('COUNT(*) as total, COALESCE(MAX(updated_at), "") as last_updated')
            ->first();

        return sha1(implode('|', [
            $triggerVersion,
            $cardsMeta->total ?? 0,
            $cardsMeta->max_id ?? 0,
            $cardsMeta->last_updated ?? '',
            $playersMeta->total ?? 0,
            $playersMeta->last_updated ?? '',
        ]));
    }

    /**
     * Lista de partidos que cuentan con una cédula arbitral activa.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeCards(?string $version = null): array
    {
        $fingerprint = $version ?? $this->syncFingerprint();
        $cacheKey = self::CARDS_LIST_KEY.':'.$fingerprint;

        $resolver = function (): array {
            return RefereeCard::query()
                ->with(['game.localTeam', 'game.visitorTeam', 'game.tournament'])
                ->orderByDesc('match_date')
                ->orderByDesc('id')
                ->get()
                ->map(function (RefereeCard $card): array {
                    $date = $card->match_date?->format('Y-m-d') ?? 'Sin fecha';
                    $score = $card->scoreLabel();

                    return [
                        'id' => $card->id,
                        'match_id' => $card->match_id,
                        'match_label' => $card->matchLabel(),
                        'match_date' => $date,
                        'score_label' => $score,
                        'tournament' => $card->game?->tournament?->name,
                        'option_label' => sprintf(
                            '%s — %s (%s)',
                            $card->matchLabel(),
                            $date,
                            $score
                        ),
                    ];
                })
                ->values()
                ->all();
        };

        try {
            return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, $resolver);
        } catch (\Throwable $e) {
            report($e);
            return $resolver();
        }
    }

    /**
     * Construye el payload completo de estadísticas para una cédula arbitral específica.
     *
     * @return array<string, mixed>|null
     */
    public function statsForCard(int $cardId, ?string $version = null): ?array
    {
        $fingerprint = $version ?? $this->syncFingerprint();
        $cacheKey = self::CARD_STATS_PREFIX.$cardId.':'.$fingerprint;

        $resolver = function () use ($cardId): ?array {
            $card = RefereeCard::query()
                ->with([
                    'game.localTeam',
                    'game.visitorTeam',
                    'game.tournament',
                    'field',
                    'mainReferee.person',
                    'secondReferee.person',
                    'thirdReferee.person',
                    'fourthReferee.person',
                    'entries.player.person',
                    'entries.player.teams',
                ])
                ->find($cardId);

            if (! $card) {
                return null;
            }

            $localTeamId = $card->game?->local_team_id;
            $visitorTeamId = $card->game?->visitor_team_id;
            $localTeamName = $card->game?->localTeam?->name ?? 'Local';
            $visitorTeamName = $card->game?->visitorTeam?->name ?? 'Visitante';

            $teamStats = [
                'local' => [
                    'name' => $localTeamName,
                    'goals' => 0,
                    'yellow_cards' => 0,
                    'direct_red_cards' => 0,
                    'indirect_red_cards' => 0,
                    'starters' => 0,
                    'substitutes' => 0,
                    'players_count' => 0,
                ],
                'visitor' => [
                    'name' => $visitorTeamName,
                    'goals' => 0,
                    'yellow_cards' => 0,
                    'direct_red_cards' => 0,
                    'indirect_red_cards' => 0,
                    'starters' => 0,
                    'substitutes' => 0,
                    'players_count' => 0,
                ],
            ];

            $playersList = [];

            foreach ($card->entries as $entry) {
                $player = $entry->player;
                $teamIds = $player?->teams?->pluck('id')->all() ?? [];

                $side = 'other';
                $teamName = 'Sin equipo';
                $jerseyNumber = null;

                if ($localTeamId && in_array($localTeamId, $teamIds, true)) {
                    $side = 'local';
                    $teamName = $localTeamName;
                    $pivotTeam = $player->teams->firstWhere('id', $localTeamId);
                    $jerseyNumber = $pivotTeam?->pivot?->jersey_number;
                } elseif ($visitorTeamId && in_array($visitorTeamId, $teamIds, true)) {
                    $side = 'visitor';
                    $teamName = $visitorTeamName;
                    $pivotTeam = $player->teams->firstWhere('id', $visitorTeamId);
                    $jerseyNumber = $pivotTeam?->pivot?->jersey_number;
                }

                $goals = (int) $entry->goals;
                $yellow = (int) $entry->yellow_cards;
                $directRed = (int) $entry->direct_red_cards;
                $indirectRed = max(
                    (int) $entry->indirect_red_cards,
                    RefereeCardPlayer::indirectRedFromYellowCards($yellow)
                );
                $isStarter = (bool) $entry->is_starter;

                if (isset($teamStats[$side])) {
                    $teamStats[$side]['goals'] += $goals;
                    $teamStats[$side]['yellow_cards'] += $yellow;
                    $teamStats[$side]['direct_red_cards'] += $directRed;
                    $teamStats[$side]['indirect_red_cards'] += $indirectRed;
                    $teamStats[$side]['players_count']++;
                    if ($isStarter) {
                        $teamStats[$side]['starters']++;
                    } else {
                        $teamStats[$side]['substitutes']++;
                    }
                }

                $playersList[] = [
                    'player_id' => $entry->player_id,
                    'name' => $player?->fullName() ?? ('Jugador #'.$entry->player_id),
                    'jersey_number' => $jerseyNumber,
                    'side' => $side,
                    'team_name' => $teamName,
                    'is_starter' => $isStarter,
                    'role_label' => $isStarter ? 'Titular' : 'Suplente',
                    'goals' => $goals,
                    'yellow_cards' => $yellow,
                    'direct_red_cards' => $directRed,
                    'indirect_red_cards' => $indirectRed,
                    'total_cards' => $yellow + $directRed + $indirectRed,
                ];
            }

            usort($playersList, static function (array $a, array $b): int {
                return [$b['goals'], $b['total_cards'], $a['side'], $a['name']]
                    <=> [$a['goals'], $a['total_cards'], $b['side'], $b['name']];
            });

            $scorers = array_values(array_filter(
                $playersList,
                static fn (array $row): bool => $row['goals'] > 0
            ));

            $totalGoalsEntries = array_sum(array_column($playersList, 'goals'));
            $localScore = $card->local_score !== null ? (int) $card->local_score : $teamStats['local']['goals'];
            $visitorScore = $card->visitor_score !== null ? (int) $card->visitor_score : $teamStats['visitor']['goals'];

            $teamStats['local']['goals_from_players'] = $teamStats['local']['goals'];
            $teamStats['visitor']['goals_from_players'] = $teamStats['visitor']['goals'];
            $teamStats['local']['goals'] = $localScore;
            $teamStats['visitor']['goals'] = $visitorScore;

            $totalGoals = ($card->local_score !== null && $card->visitor_score !== null)
                ? ($localScore + $visitorScore)
                : $totalGoalsEntries;

            $totalYellow = array_sum(array_column($playersList, 'yellow_cards'));
            $totalDirectRed = array_sum(array_column($playersList, 'direct_red_cards'));
            $totalIndirectRed = array_sum(array_column($playersList, 'indirect_red_cards'));

            $referees = array_values(array_filter([
                $card->mainReferee?->fullName() ? ['role' => 'Principal', 'name' => $card->mainReferee->fullName()] : null,
                $card->secondReferee?->fullName() ? ['role' => 'Asistente 1', 'name' => $card->secondReferee->fullName()] : null,
                $card->thirdReferee?->fullName() ? ['role' => 'Asistente 2', 'name' => $card->thirdReferee->fullName()] : null,
                $card->fourthReferee?->fullName() ? ['role' => 'Cuarto árbitro', 'name' => $card->fourthReferee->fullName()] : null,
            ]));

            return [
                'card' => [
                    'id' => $card->id,
                    'match_id' => $card->match_id,
                    'match_label' => $card->matchLabel(),
                    'local_team' => $localTeamName,
                    'visitor_team' => $visitorTeamName,
                    'local_score' => $card->local_score,
                    'visitor_score' => $card->visitor_score,
                    'score_label' => $card->scoreLabel(),
                    'match_date' => $card->match_date?->format('Y-m-d') ?? '—',
                    'field' => $card->field?->name ?? '—',
                    'city' => $card->city ?? '—',
                    'tournament' => $card->game?->tournament?->name ?? '—',
                    'matchday' => $card->game?->matchday,
                    'status_label' => $card->game?->statusLabel() ?? '—',
                    'main_referee' => $card->mainReferee?->fullName() ?? '—',
                    'referees' => $referees,
                    'observations' => $card->observations,
                    'updated_at' => $card->updated_at?->format('Y-m-d H:i:s'),
                ],
                'totals' => [
                    'players' => count($playersList),
                    'starters' => count(array_filter($playersList, static fn (array $p): bool => $p['is_starter'])),
                    'substitutes' => count(array_filter($playersList, static fn (array $p): bool => ! $p['is_starter'])),
                    'goals' => $totalGoals,
                    'goals_in_entries' => $totalGoalsEntries,
                    'yellow_cards' => $totalYellow,
                    'direct_red_cards' => $totalDirectRed,
                    'indirect_red_cards' => $totalIndirectRed,
                    'total_cards' => $totalYellow + $totalDirectRed + $totalIndirectRed,
                ],
                'teams' => $teamStats,
                'scorers' => $scorers,
                'players' => $playersList,
            ];
        };

        try {
            return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, $resolver);
        } catch (\Throwable $e) {
            report($e);
            return $resolver();
        }
    }
}