<?php

namespace NextDeveloper\CRM\Tests\Feature\Perspectives;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Bus;
use NextDeveloper\Commons\Database\Models\Comments;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\CRM\Jobs\Opportunities\SendResponsibleReminderJob;
use NextDeveloper\CRM\Services\ResponsibleRemindersService;
use Tests\TestCase;

/**
 * "Send reminder" to an opportunity's responsible person (leo4#1484), with the role check ON.
 */
class ResponsibleReminderTest extends TestCase
{
    use DatabaseTransactions;
    use TwoTenantFixture;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => 'array']);
        Bus::fake();

        $this->bootTwoTenants();
    }

    public function test_manager_reminds_the_responsible_and_it_is_recorded(): void
    {
        $this->actAsRole('A', 'manager');
        $opportunity = $this->opportunity['A']['person'];

        $status = ResponsibleRemindersService::send($opportunity['uuid'], 'Please add the quote');

        Bus::assertDispatched(SendResponsibleReminderJob::class);
        $this->assertSame($this->user['A']['person']->uuid, $status['responsible']['id']);
        $this->assertFalse($status['can_send']);
        $this->assertSame('cooldown', $status['reason']);
        $this->assertNotNull($status['last_sent_at']);

        $comment = Comments::withoutGlobalScopes()
            ->where('object_type', Opportunities::class)
            ->where('object_id', $opportunity['id'])
            ->first();

        $this->assertNotNull($comment);
        $this->assertContains(ResponsibleRemindersService::COMMENT_TAG, $comment->tags);
        $this->assertStringContainsString('Please add the quote', $comment->body);
    }

    public function test_a_second_reminder_within_the_hour_is_refused(): void
    {
        $this->actAsRole('A', 'manager');
        $opportunity = $this->opportunity['A']['person']['uuid'];

        ResponsibleRemindersService::send($opportunity);

        $this->assertSame(429, $this->refusalStatus(fn () => ResponsibleRemindersService::send($opportunity)));
        Bus::assertDispatchedTimes(SendResponsibleReminderJob::class, 1);
    }

    public function test_the_responsible_cannot_remind_themselves(): void
    {
        $this->actAsRole('A', 'person');

        $this->assertSame(422, $this->refusalStatus(
            fn () => ResponsibleRemindersService::send($this->opportunity['A']['person']['uuid'])
        ));
        Bus::assertNotDispatched(SendResponsibleReminderJob::class);
    }

    public function test_another_tenant_cannot_see_or_remind(): void
    {
        $this->actAsRole('B', 'manager');

        $this->assertSame(404, $this->refusalStatus(
            fn () => ResponsibleRemindersService::send($this->opportunity['A']['person']['uuid'])
        ));
        Bus::assertNotDispatched(SendResponsibleReminderJob::class);
    }

    public function test_the_email_escapes_what_users_typed(): void
    {
        $opportunity = Opportunities::withoutGlobalScopes()->find($this->opportunity['A']['person']['id']);

        $message = SendResponsibleReminderJob::message(
            $opportunity, $this->user['A']['manager'], '<i>Acme</i>', '<script>x</script>'
        );

        $this->assertStringNotContainsString('<script>', $message['html']);
        $this->assertStringNotContainsString('<i>Acme</i>', $message['html']);
        $this->assertStringContainsString('/crm/opportunity/'.$opportunity->uuid, $message['html']);

        $accountUuid = \NextDeveloper\IAM\Database\Models\Accounts::withoutGlobalScopes()
            ->where('id', $opportunity->iam_account_id)
            ->value('uuid');
        $this->assertStringEndsWith('/crm/opportunity/'.$opportunity->uuid.'?account='.$accountUuid, $message['url']);
    }

    private function refusalStatus(callable $call): ?int
    {
        try {
            $call();
        } catch (HttpResponseException $e) {
            return $e->getResponse()->getStatusCode();
        }

        return null;
    }
}
