<?php

namespace NextDeveloper\CRM\Tests\Unit;

use NextDeveloper\CRM\Http\Requests\Projects\ProjectsUpdateRequest;
use Tests\TestCase;

/**
 * A project update that sends only one of the two dates is compared with the stored other date, so the database
 * check constraint never answers with a 500. DB-free.
 */
class ProjectsUpdateRequestScheduleOrderTest extends TestCase
{
    public function test_a_due_date_before_the_stored_start_date_is_an_error_on_due_date(): void
    {
        $error = ProjectsUpdateRequest::scheduleOrderError('2026-12-10', '2020-01-01', 'due_date');

        $this->assertSame('due_date', $error['field']);
    }

    public function test_a_start_date_after_the_stored_due_date_is_an_error_on_start_date(): void
    {
        $error = ProjectsUpdateRequest::scheduleOrderError('2027-02-01', '2026-12-31', 'start_date');

        $this->assertSame('start_date', $error['field']);
    }

    public function test_the_same_day_and_a_later_due_date_are_fine(): void
    {
        $this->assertNull(ProjectsUpdateRequest::scheduleOrderError('2026-12-10', '2026-12-10', 'due_date'));
        $this->assertNull(ProjectsUpdateRequest::scheduleOrderError('2026-12-10', '2027-03-01', 'due_date'));
    }

    public function test_an_empty_date_on_either_side_is_never_an_error(): void
    {
        $this->assertNull(ProjectsUpdateRequest::scheduleOrderError(null, '2020-01-01', 'due_date'));
        $this->assertNull(ProjectsUpdateRequest::scheduleOrderError('2026-12-10', null, 'due_date'));
    }
}
