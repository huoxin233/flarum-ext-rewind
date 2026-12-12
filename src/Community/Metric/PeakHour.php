<?php

namespace HuseyinFiliz\Rewind\Community\Metric;

use HuseyinFiliz\Rewind\Community\CommunityMetric;
use HuseyinFiliz\Rewind\ContentVisibility;
use HuseyinFiliz\Rewind\DateHistogram;
use HuseyinFiliz\Rewind\RewindYear;

class PeakHour implements CommunityMetric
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
        return 'peak_hour';
    }

    public function calculate(int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $hourCounts = DateHistogram::counts($this->visibility->posts()
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end), 'hour', $this->years->timezone());

        $peakCount = max($hourCounts);

        if ($peakCount === 0) {
            return [
                'peak_hour' => null,
                'peak_count' => 0,
                'hour_counts' => $hourCounts,
            ];
        }

        $sorted = $hourCounts;
        arsort($sorted);
        $peakHour = array_key_first($sorted);

        return [
            'peak_hour' => $peakHour,
            'peak_count' => $peakCount,
            'hour_counts' => $hourCounts,
        ];
    }
}
