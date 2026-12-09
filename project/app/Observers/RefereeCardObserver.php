<?php

namespace App\Observers;

use App\Models\RefereeCard;
use App\Services\MatchStatisticsService;

class RefereeCardObserver
{
    public function __construct(
        private readonly MatchStatisticsService $statisticsService
    ) {}

    public function created(RefereeCard $refereeCard): void
    {
        $this->statisticsService->refreshFromRefereeCard($refereeCard->id);
    }

    public function updated(RefereeCard $refereeCard): void
    {
        $this->statisticsService->refreshFromRefereeCard($refereeCard->id);
    }

    public function deleted(RefereeCard $refereeCard): void
    {
        $this->statisticsService->refreshFromRefereeCard($refereeCard->id);
    }
}
