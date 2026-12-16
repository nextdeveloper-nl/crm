<?php

namespace NextDeveloper\CRM\Tests\Unit\Authorization;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use NextDeveloper\CRM\Authorization\Roles\SalesPersonRole;
use NextDeveloper\CRM\Database\Models\Notes;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\CRM\Database\Models\OpportunitiesPerspective;
use NextDeveloper\CRM\Database\Models\Tasks;
use NextDeveloper\CRM\Helpers\SharedPipelineHelper;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;
use Tests\TestCase;

/**
 * leo4#1543: a sales person reads a colleague's deal that sits on a pipeline of the current account, and the notes the
 * team wrote on the customers they work on. DB-free: the scope is checked on the generated SQL and its bindings.
 */
class SalesPersonSharedPipelineScopeTest extends TestCase
{
    private const USER_ID = 41;

    private const ACCOUNT_ID = 7;

    private ?Users $previousUser = null;

    private ?Accounts $previousAccount = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousUser = $this->userHelperStatic('user');
        $this->previousAccount = $this->userHelperStatic('account');

        $this->userHelperStatic('user', (new Users)->forceFill(['id' => self::USER_ID]));
        $this->userHelperStatic('account', (new Accounts)->forceFill(['id' => self::ACCOUNT_ID]));
    }

    protected function tearDown(): void
    {
        $this->userHelperStatic('user', $this->previousUser);
        $this->userHelperStatic('account', $this->previousAccount);

        parent::tearDown();
    }

    public function test_opportunities_are_own_or_on_a_pipeline_of_the_current_account(): void
    {
        foreach ([new Opportunities, new OpportunitiesPerspective] as $model) {
            [$sql, $bindings] = $this->scoped($model);
            $this->assertStringContainsString('where "iam_account_id" = ? and ("iam_user_id" = ? or id in (', $sql);
            $this->assertStringContainsString('from flow_items fi', $sql);
            $this->assertStringContainsString('fi.iam_account_id = ? and fi.deleted_at is null', $sql);
            $this->assertSame(
                [self::ACCOUNT_ID, self::USER_ID, SharedPipelineHelper::OPPORTUNITY_OBJECT_TYPE, self::ACCOUNT_ID],
                $bindings
            );
        }
    }

    public function test_notes_are_own_or_the_teams_notes_on_customers_the_user_works_on(): void
    {
        [$sql, $bindings] = $this->scoped(new Notes);

        // own notes OR (written in the current account AND (managed customer OR customer of a deal on a pipeline))
        $this->assertMatchesRegularExpression(
            '/where \("iam_user_id" = \? or \("iam_account_id" = \? and \(crm_account_id in \(/',
            $sql
        );
        $this->assertStringContainsString('from crm_account_managers cam', $sql);
        $this->assertStringContainsString('or crm_account_id in (', $sql);
        $this->assertStringContainsString('from crm_opportunities o', $sql);
        $this->assertSame(
            [
                self::USER_ID,
                self::ACCOUNT_ID,
                self::USER_ID, self::ACCOUNT_ID,
                self::ACCOUNT_ID, SharedPipelineHelper::OPPORTUNITY_OBJECT_TYPE, self::ACCOUNT_ID,
            ],
            $bindings
        );
    }

    public function test_the_customer_condition_is_grouped_so_its_or_cannot_escape_the_account_filter(): void
    {
        [$sql] = SharedPipelineHelper::notesCustomerCondition(self::USER_ID, self::ACCOUNT_ID);

        $sql = trim($sql);
        $this->assertStringStartsWith('(', $sql);
        $this->assertStringEndsWith(')', $sql);
        $this->assertSame(substr_count($sql, '('), substr_count($sql, ')'));
    }

    public function test_tasks_stay_own_only(): void
    {
        [$sql, $bindings] = $this->scoped(new Tasks);

        $this->assertStringContainsString('where "iam_account_id" = ? and "iam_user_id" = ?', $sql);
        $this->assertStringNotContainsString('flow_items', $sql);
        $this->assertSame([self::ACCOUNT_ID, self::USER_ID], $bindings);
    }

    public function test_update_and_delete_of_a_colleagues_deal_stay_refused(): void
    {
        $role = new SalesPersonRole;
        $colleaguesDeal = (new Opportunities)->forceFill([
            'iam_user_id' => self::USER_ID + 1,
            'iam_account_id' => self::ACCOUNT_ID,
            'crm_account_id' => null,
        ]);

        $this->assertFalse($role->checkDeletePolicy($colleaguesDeal, UserHelper::me()));
        $this->assertFalse((bool) $role->checkUpdatePolicy($colleaguesDeal, UserHelper::me()));
    }

    /**
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function scoped(Model $model): array
    {
        /** @var Builder $builder */
        $builder = $model->newQueryWithoutScopes();
        (new SalesPersonRole)->apply($builder, $model);

        return [preg_replace('/\s+/', ' ', $builder->toSql()), $builder->getBindings()];
    }

    private function userHelperStatic(string $name, mixed ...$value): mixed
    {
        $property = new \ReflectionProperty(UserHelper::class, $name);
        $property->setAccessible(true);

        if ($value !== []) {
            $property->setValue(null, $value[0]);
        }

        return $property->getValue();
    }
}
