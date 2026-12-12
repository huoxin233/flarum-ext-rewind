<?php

namespace HuseyinFiliz\Rewind\Community\Metric;

use Flarum\User\User;
use HuseyinFiliz\Rewind\Community\CommunityMetric;
use HuseyinFiliz\Rewind\RewindYear;

class NewMembersList implements CommunityMetric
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
        return 'new_members_list';
    }

    public function calculate(int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $count = User::where('joined_at', '>=', $start)
            ->where('joined_at', '<', $end)->count();

        $recent = User::where('joined_at', '>=', $start)
            ->where('joined_at', '<', $end)
            ->orderByDesc('joined_at')
            ->limit(12)
            ->get(['id', 'username']);

        return [
            'count' => $count,
            'recent' => $recent->map(fn ($u) => [
                'user_id' => (int) $u->id,
                'username' => $u->username,
            ])->toArray(),
        ];
    }
}
