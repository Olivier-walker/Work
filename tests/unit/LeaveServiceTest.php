<?php

use App\Libraries\LeaveService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class LeaveServiceTest extends CIUnitTestCase
{
    public function testBusinessDaysExcludeConfiguredRestDaysAndHolidays(): void
    {
        $stats = LeaveService::businessDayStats(
            '2026-12-28',
            '2027-01-04',
            [0],
            ['2027-01-01']
        );

        $this->assertSame(['days' => 6, 'holidays' => 1, 'rest_days' => 1], $stats);
    }

    public function testOverlappingHolidayAndRestDayIsExcludedOnlyOnceFromDays(): void
    {
        $stats = LeaveService::businessDayStats(
            '2027-01-03',
            '2027-01-03',
            [0],
            ['2027-01-03']
        );

        $this->assertSame(['days' => 0, 'holidays' => 1, 'rest_days' => 1], $stats);
    }

    public function testRejectsInvalidDateRanges(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LeaveService::businessDayStats('2027-01-05', '2027-01-04', [0], []);
    }
}
