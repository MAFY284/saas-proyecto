<?php

namespace App\Observers;

use App\Models\RefereeCardPlayer;
use App\Services\MatchStatisticsService;

class RefereeCardPlayerObserver
{
    public function __construct(
        private readonly MatchStatisticsService $statisticsService
    ) {}

    public function created(RefereeCardPlayer $entry): void
    {
        $this->statisticsService->refreshFromRefereeCard($entry->referee_card_id);
    }

    public function updated(RefereeCardPlayer $entry): void
    {
        $this->statisticsService->refreshFromRefereeCard($entry->referee_card_id);
    }

    public function deleted(RefereeCardPlayer $entry): void
    {
        $this->statisticsService->refreshFromRefereeCard($entry->referee_card_id);
    }
}
