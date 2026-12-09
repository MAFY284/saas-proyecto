<?php

namespace App\Http\Controllers;

use App\Services\MatchStatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StatisticController extends Controller
{
    public function __construct(
        private readonly MatchStatisticsService $statisticsService
    ) {}

    public function index(Request $request): View
    {
        $version = $this->statisticsService->syncFingerprint();
        $cards = $this->statisticsService->activeCards($version);
        $selectedCardId = $this->resolveSelectedCardId($request, $cards);
        $stats = $selectedCardId !== null
            ? $this->statisticsService->statsForCard($selectedCardId, $version)
            : null;

        return view('statistics.index', [
            'cards' => $cards,
            'selectedCardId' => $selectedCardId,
            'stats' => $stats,
            'syncVersion' => $version,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $version = $this->statisticsService->syncFingerprint();
        $clientVersion = (string) $request->query('version', '');
        $force = $request->boolean('force');

        if (! $force && $clientVersion !== '' && hash_equals($version, $clientVersion)) {
            return response()->json([
                'changed' => false,
                'version' => $version,
            ]);
        }

        $cards = $this->statisticsService->activeCards($version);
        $selectedCardId = $this->resolveSelectedCardId($request, $cards);
        $stats = $selectedCardId !== null
            ? $this->statisticsService->statsForCard($selectedCardId, $version)
            : null;

        return response()->json([
            'changed' => true,
            'version' => $version,
            'cards' => $cards,
            'selected_card_id' => $selectedCardId,
            'stats' => $stats,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cards
     */
    private function resolveSelectedCardId(Request $request, array $cards): ?int
    {
        if ($cards === []) {
            return null;
        }

        $requestedId = $request->filled('card_id') ? (int) $request->query('card_id') : null;
        $availableIds = array_column($cards, 'id');

        if ($requestedId !== null && in_array($requestedId, $availableIds, true)) {
            return $requestedId;
        }

        return (int) $cards[0]['id'];
    }
}
