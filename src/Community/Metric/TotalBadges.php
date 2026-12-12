<?php

namespace HuseyinFiliz\Rewind\Community\Metric;

use HuseyinFiliz\Rewind\Community\CommunityMetric;
use HuseyinFiliz\Rewind\RewindYear;
use Illuminate\Database\ConnectionInterface;

class TotalBadges implements CommunityMetric
{
    public function __construct(
        protected ConnectionInterface $db,
        protected RewindYear $years,
    ) {
    }

    public function requiredExtension(): ?string
    {
        return 'fof-badges';
    }

    public function key(): string
    {
        return 'total_badges';
    }

    public function calculate(int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $count = $this->db->table('fof_badge_user')
            ->where('earned_at', '>=', $start)
            ->where('earned_at', '<', $end)
            ->count();

        return ['count' => $count];
    }
}
