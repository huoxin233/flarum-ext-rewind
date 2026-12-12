<?php

namespace HuseyinFiliz\Rewind\Community\Metric;

use Flarum\User\User;
use HuseyinFiliz\Rewind\Community\CommunityMetric;
use HuseyinFiliz\Rewind\RewindYear;

class NewUsers implements CommunityMetric
{
    public function __construct(protected RewindYear $years)
    {
    }

    public function requiredExtension(): ?string
    {
        return null;
    }

    public function key(): string
    {
        return 'new_users';
    }

    public function calculate(int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $count = User::where('joined_at', '>=', $start)
            ->where('joined_at', '<', $end)->count();

        return ['count' => $count];
    }
}
