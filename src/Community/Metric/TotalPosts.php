<?php

namespace HuseyinFiliz\Rewind\Community\Metric;

use HuseyinFiliz\Rewind\Community\CommunityMetric;
use HuseyinFiliz\Rewind\ContentVisibility;
use HuseyinFiliz\Rewind\RewindYear;

class TotalPosts implements CommunityMetric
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
        return 'total_posts';
    }

    public function calculate(int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $count = $this->visibility->posts()->where('type', 'comment')
            ->whereNull('hidden_at')
            ->where('is_private', false)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->count();

        return ['count' => $count];
    }
}
