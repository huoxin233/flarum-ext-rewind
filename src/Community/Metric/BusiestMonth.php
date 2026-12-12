<?php

namespace HuseyinFiliz\Rewind\Community\Metric;

use HuseyinFiliz\Rewind\Community\CommunityMetric;
use HuseyinFiliz\Rewind\ContentVisibility;
use HuseyinFiliz\Rewind\DateHistogram;
use HuseyinFiliz\Rewind\RewindYear;

class BusiestMonth implements CommunityMetric
{
    public function __construct(
        protected ContentVisibility $visibility,
        protected RewindYear $years,
    ) {
    }

    public function requiredExtension(): ?string
    {
        return null;
    }

    public function key(): string
    {
        return 'busiest_month';
    }

    public function calculate(int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $monthCounts = DateHistogram::counts($this->visibility->posts()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end), 'month', $this->years->timezone());

        $peakCount = max($monthCounts);

        if ($peakCount === 0) {
            return [
                'months' => $monthCounts,
                'peak_month' => 0,
                'peak_count' => 0,
            ];
        }

        $peakMonth = array_search($peakCount, $monthCounts);

        return [
            'months' => $monthCounts,
            'peak_month' => $peakMonth,
            'peak_count' => $peakCount,
        ];
    }
}
