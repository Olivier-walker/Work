<?php

namespace App\Libraries;

use CodeIgniter\Test\CIUnitTestCase;
use InvalidArgumentException;

final class TerminationWorkflowServiceTest extends CIUnitTestCase
{
    public function testCompletedMonthsRequiresFullCalendarMonths(): void
    {
        $this->assertSame(1, TerminationWorkflowService::completedMonths('2026-01-15', '2026-02-15'));
        $this->assertSame(0, TerminationWorkflowService::completedMonths('2026-01-15', '2026-02-14'));
        $this->assertSame(12, TerminationWorkflowService::completedMonths('2025-01-31', '2026-03-01'));
    }

    public function testNoticeEndDateUsesOnlyConfiguredDayCount(): void
    {
        $this->assertSame('2026-12-10', TerminationWorkflowService::noticeEndDate('2026-12-01', 9));
        $this->assertSame('2026-12-01', TerminationWorkflowService::noticeEndDate('2026-12-01', 0));
    }

    public function testNoticeEndDateRejectsUnboundedInput(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TerminationWorkflowService::noticeEndDate('2026-12-01', 4000);
    }
}
