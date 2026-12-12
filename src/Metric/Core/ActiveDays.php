<?php

namespace HuseyinFiliz\Rewind\Metric\Core;

use DateTimeImmutable;
use DateTimeZone;
use Flarum\User\User;
use HuseyinFiliz\Rewind\ContentVisibility;
use HuseyinFiliz\Rewind\Metric\RewindMetric;
use HuseyinFiliz\Rewind\RewindYear;

class ActiveDays implements RewindMetric
{
    public function __construct(
        protected ContentVisibility $visibility,
        protected RewindYear $years,
    ) {
    }

    public function key(): string
    {
        return 'active_days';
    }

    public function requiredExtension(): ?string
    {
        return null;
    }

    public function calculate(User $user, int $year): array
    {
        [$start, $end] = $this->years->yearBounds($year);
        $timezone = $this->years->timezone();

        $query = $this->visibility->posts()->where('user_id', $user->id)
            ->where('type', 'comment')
            ->whereNull('hidden_at')
            ->where('is_private', false)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);

        if ($timezone === 'UTC') {
            $count = $query->selectRaw('COUNT(DISTINCT DATE(created_at)) as days')->value('days');

            return ['count' => (int) $count];
        }

        $utc = new DateTimeZone('UTC');
        $targetTz = new DateTimeZone($timezone);
        $days = [];

        $query->select('posts.id', 'posts.created_at')
            ->toBase()
            ->chunkById(5000, function ($rows) use (&$days, $utc, $targetTz) {
                foreach ($rows as $row) {
                    if (empty($row->created_at)) {
                        continue;
                    }
                    $date = (new DateTimeImmutable((string) $row->created_at, $utc))
                        ->setTimezone($targetTz)
                        ->format('Y-m-d');
                    $days[$date] = true;
                }
            }, 'posts.id', 'id');

        return ['count' => count($days)];
    }
}
