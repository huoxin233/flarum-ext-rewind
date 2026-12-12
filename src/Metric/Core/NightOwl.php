<?php

namespace HuseyinFiliz\Rewind\Metric\Core;

use Flarum\User\User;
use HuseyinFiliz\Rewind\ContentVisibility;
use HuseyinFiliz\Rewind\DateHistogram;
use HuseyinFiliz\Rewind\Metric\RewindMetric;
use HuseyinFiliz\Rewind\RewindYear;

class NightOwl implements RewindMetric
{
    public function __construct(
        protected ContentVisibility $visibility,
        protected RewindYear $years,
    ) {
    }

    public function key(): string
    {
        return 'night_owl';
    }

    public function requiredExtension(): ?string
    {
        return null;
    }

    public function calculate(User $user, int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $hourCounts = DateHistogram::counts($this->visibility->posts()->where('user_id', $user->id)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end), 'hour', $this->years->timezone());

        $peakCount = max($hourCounts);

        if ($peakCount === 0) {
            return [
                'peak_hour' => null,
                'count' => 0,
                'is_night_owl' => false,
                'hour_counts' => $hourCounts,
            ];
        }

        $sorted = $hourCounts;
        arsort($sorted);
        $peakHour = array_key_first($sorted);

        // 22:00 (10 PM) ve 05:00 (5 AM) arası "Night Owl" kabul edelim
        $isNightOwl = ($peakHour >= 22 || $peakHour <= 5);

        return [
            'peak_hour' => $peakHour,
            'count' => $peakCount,
            'is_night_owl' => $isNightOwl,
            'hour_counts' => $hourCounts,
        ];
    }
}
