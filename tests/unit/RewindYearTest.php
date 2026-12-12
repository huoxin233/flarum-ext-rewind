<?php

namespace HuseyinFiliz\Rewind\Tests\unit;

use Carbon\Carbon;
use Flarum\Foundation\ValidationException;
use Flarum\Settings\SettingsRepositoryInterface;
use HuseyinFiliz\Rewind\RewindYear;
use PHPUnit\Framework\TestCase;

class RewindYearTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @test */
    public function automatic_year_rolls_over_at_server_utc_midnight()
    {
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturnCallback(fn ($key, $default = null) => $key === 'huseyinfiliz-rewind.automatic_year' ? true : $default);
        $year = new RewindYear($settings);

        Carbon::setTestNow('2026-12-31 23:59:59 UTC');
        $this->assertSame(2025, $year->active());
        Carbon::setTestNow('2027-01-01 00:00:00 UTC');
        $this->assertSame(2026, $year->active());
    }

    /** @test */
    public function manual_year_is_preserved_when_automation_is_disabled()
    {
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturnCallback(fn ($key, $default = null) => match ($key) {
            'huseyinfiliz-rewind.automatic_year' => false,
            'huseyinfiliz-rewind.active_year' => 2024,
            default => $default,
        });
        Carbon::setTestNow('2027-01-01 00:00:00 UTC');
        $this->assertSame(2024, (new RewindYear($settings))->active());
    }

    /** @test */
    public function locked_years_are_parsed_and_enforced()
    {
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturnCallback(fn ($key, $default = null) => match ($key) {
            'huseyinfiliz-rewind.locked_years' => json_encode([2024, '2025', 2024, 1999, 'invalid']),
            default => $default,
        });

        $years = new RewindYear($settings);

        $this->assertSame([2025, 2024], $years->lockedYears());
        $this->assertTrue($years->isLocked(2024));
        $this->assertTrue($years->isLocked(2025));
        $this->assertFalse($years->isLocked(2026));

        $years->assertUnlocked(2026);

        $this->expectException(ValidationException::class);
        $years->assertUnlocked(2025);
    }

    /** @test */
    public function timezone_controls_previous_year_rollover_and_year_bounds()
    {
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturnCallback(fn ($key, $default = null) => match ($key) {
            'huseyinfiliz-rewind.automatic_year' => true,
            'huseyinfiliz-rewind.timezone' => 'Asia/Kuala_Lumpur',
            default => $default,
        });

        $years = new RewindYear($settings);
        $this->assertSame('Asia/Kuala_Lumpur', $years->timezone());
        $this->assertSame(['2024-12-31 16:00:00', '2025-12-31 16:00:00'], $years->yearBounds(2025));

        Carbon::setTestNow('2026-12-31 16:00:00 UTC');
        // 2027-01-01 00:00:00 in Asia/Kuala_Lumpur -> rolls over to 2026
        $this->assertSame(2026, $years->active());
    }

    /** @test */
    public function invalid_timezone_falls_back_to_utc()
    {
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturnCallback(fn ($key, $default = null) => match ($key) {
            'huseyinfiliz-rewind.timezone' => 'Invalid/Zone',
            default => $default,
        });

        $years = new RewindYear($settings);
        $this->assertSame('UTC', $years->timezone());
        $this->assertSame(['2025-01-01 00:00:00', '2026-01-01 00:00:00'], $years->yearBounds(2025));
    }
}
