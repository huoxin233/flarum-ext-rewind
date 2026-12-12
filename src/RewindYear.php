<?php

namespace HuseyinFiliz\Rewind;

use Carbon\Carbon;
use DateTimeZone;
use Flarum\Foundation\ValidationException;
use Flarum\Settings\SettingsRepositoryInterface;

class RewindYear
{
    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    public function timezone(): string
    {
        $tz = trim((string) $this->settings->get('huseyinfiliz-rewind.timezone', 'UTC'));
        if ($tz !== '' && in_array($tz, DateTimeZone::listIdentifiers(), true)) {
            return $tz;
        }

        return 'UTC';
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
        // Flarum stores timestamps in UTC; roll over based on configured forum Rewind timezone.
        return Carbon::now($this->timezone())->year - 1;
    }

    /**
     * Return UTC [start, end) boundaries for a calendar year in the configured timezone.
     *
     * @return array{0: string, 1: string}
     */
    public function yearBounds(int $year): array
    {
        $tz = $this->timezone();
        $start = Carbon::create($year, 1, 1, 0, 0, 0, $tz)->setTimezone('UTC')->format('Y-m-d H:i:s');
        $end = Carbon::create($year + 1, 1, 1, 0, 0, 0, $tz)->setTimezone('UTC')->format('Y-m-d H:i:s');

        return [$start, $end];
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
