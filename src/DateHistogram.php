<?php

namespace HuseyinFiliz\Rewind;

use DateTimeImmutable;
use DateTimeZone;
use Flarum\Post\Post;
use Illuminate\Database\Eloquent\Builder;

class DateHistogram
{
    /**
     * @param Builder<Post> $query
     * @return array<int, int>
     */
    public static function counts(Builder $query, string $unit, string $timezone = 'UTC'): array
    {
        $counts = $unit === 'month' ? array_fill(1, 12, 0) : array_fill(0, 24, 0);

        if ($timezone === 'UTC') {
            $column = $query->getQuery()->getGrammar()->wrap('posts.created_at');
            $expression = match ($query->getConnection()->getDriverName()) {
                // SQLite can round fractional seconds into the next month. Bucket whole seconds.
                'sqlite' => "CAST(strftime('".($unit === 'month' ? '%m' : '%H')."', substr({$column}, 1, 19)) AS INTEGER)",
                'pgsql' => 'EXTRACT('.($unit === 'month' ? 'MONTH' : 'HOUR')." FROM {$column})",
                default => ($unit === 'month' ? 'MONTH' : 'HOUR')."({$column})",
            };

            $rows = $query->selectRaw("{$expression} as bucket, COUNT(*) as aggregate")
                ->groupByRaw($expression)->toBase()->get();
            foreach ($rows as $row) {
                $counts[(int) $row->bucket] = (int) $row->aggregate;
            }

            return $counts;
        }

        $utc = new DateTimeZone('UTC');
        $targetTz = new DateTimeZone($timezone);

        $query->select('posts.id', 'posts.created_at')
            ->toBase()
            ->chunkById(5000, function ($rows) use (&$counts, $unit, $utc, $targetTz) {
                foreach ($rows as $row) {
                    if (empty($row->created_at)) {
                        continue;
                    }
                    $dt = (new DateTimeImmutable((string) $row->created_at, $utc))->setTimezone($targetTz);
                    $bucket = (int) $dt->format($unit === 'month' ? 'n' : 'G');
                    $counts[$bucket] = ($counts[$bucket] ?? 0) + 1;
                }
            }, 'posts.id', 'id');

        return $counts;
    }
}
