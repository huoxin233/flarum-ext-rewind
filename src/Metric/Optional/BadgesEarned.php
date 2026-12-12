<?php

namespace HuseyinFiliz\Rewind\Metric\Optional;

use Flarum\User\User;
use HuseyinFiliz\Rewind\Metric\RewindMetric;
use HuseyinFiliz\Rewind\RewindYear;
use Illuminate\Database\ConnectionInterface;

class BadgesEarned implements RewindMetric
{
    public function __construct(
        protected ConnectionInterface $db,
        protected RewindYear $years,
    ) {
    }

    public function key(): string
    {
        return 'badges_earned';
    }

    public function requiredExtension(): ?string
    {
        return 'fof-badges';
    }

    public function calculate(User $user, int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);

        $count = $this->db->table('fof_badge_user')
            ->where('fof_badge_user.user_id', $user->id)
            ->where('fof_badge_user.earned_at', '>=', $start)
            ->where('fof_badge_user.earned_at', '<', $end)
            ->count();

        $badges = $this->db->table('fof_badge_user')
            ->join('fof_badges', 'fof_badges.id', '=', 'fof_badge_user.badge_id')
            ->where('fof_badge_user.user_id', $user->id)
            ->where('fof_badge_user.earned_at', '>=', $start)
            ->where('fof_badge_user.earned_at', '<', $end)
            ->select('fof_badges.name', 'fof_badges.icon')
            ->limit(3)
            ->get();

        return [
            'count' => $count,
            'badges' => $badges->map(fn ($b) => [
                'name' => $b->name,
                'icon' => $b->icon,
            ])->toArray(),
        ];
    }
}
