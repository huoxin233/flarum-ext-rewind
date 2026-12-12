<?php

namespace HuseyinFiliz\Rewind;

use Carbon\Carbon;
use Flarum\Foundation\ValidationException;
use Flarum\Settings\SettingsRepositoryInterface;

class RewindYear
{
    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    public function active(): int
    {
        if ($this->settings->get('huseyinfiliz-rewind.automatic_year', true)) {
            return $this->previous();
        }

        return (int) $this->settings->get('huseyinfiliz-rewind.active_year', $this->previous());
    }

    public function previous(): int
    {
        // Flarum stores timestamps in UTC. Never use the visitor's browser clock.
        return Carbon::now('UTC')->year - 1;
    }

    public function __invoke(mixed $value): int
    {
        return $this->active();
    }

    /**
     * @return list<int>
     */
    public function lockedYears(): array
    {
        $raw = $this->settings->get('huseyinfiliz-rewind.locked_years', '[]');
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($decoded)) {
            return [];
        }

        $years = [];
        foreach ($decoded as $year) {
            if (is_numeric($year)) {
                $intYear = (int) $year;
                if ($intYear >= 2000 && $intYear <= 2100) {
                    $years[$intYear] = $intYear;
                }
            }
        }

        $list = array_values($years);
        rsort($list);

        return $list;
    }

    public function isLocked(int $year): bool
    {
        return in_array($year, $this->lockedYears(), true);
    }

    public function assertUnlocked(int $year): void
    {
        if ($this->isLocked($year)) {
            throw new ValidationException([
                'year' => "Rewind for {$year} is locked and cannot be modified or deleted.",
            ]);
        }
    }
}
