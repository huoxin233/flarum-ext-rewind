<?php

namespace HuseyinFiliz\Rewind\Metric\Core;

use Flarum\User\User;
use HuseyinFiliz\Rewind\ContentVisibility;
use HuseyinFiliz\Rewind\Metric\RewindMetric;
use HuseyinFiliz\Rewind\RewindYear;

class DiscussionCount implements RewindMetric
{
    public function __construct(
        protected ContentVisibility $visibility,
        protected RewindYear $years,
    ) {
    }

    public function key(): string
    {
        return 'discussion_count';
    }

    public function requiredExtension(): ?string
    {
        return null;
    }

    public function calculate(User $user, int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $count = $this->visibility->discussions()->where('user_id', $user->id)
            ->whereNull('hidden_at')
            ->where('is_private', false)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->count();

        return ['count' => $count];
    }
}
