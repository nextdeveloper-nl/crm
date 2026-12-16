<?php

namespace NextDeveloper\CRM\Tests\Unit\Authorization;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NextDeveloper\CRM\Authorization\Roles\SalesPersonRole;
use NextDeveloper\CRM\Authorization\Roles\SeniorSalesPersonRole;
use NextDeveloper\CRM\Database\Models\Accounts as CrmAccounts;
use NextDeveloper\CRM\Database\Models\Notes;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\CRM\Database\Models\Quotes;
use NextDeveloper\CRM\Helpers\PipelineAccessHelper;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;
use Tests\TestCase;

/**
 * leo4#1544 / leo4#1543: the people assigned to a pipeline (responsible person, members and lead of its sales team)
 * see and manage its deals, their customers and the customers' notes and quotes. Others keep the own-records scope,
 * and the access is computed live, so it goes away with the assignment.
 *
 * Runs the real role SQL on an in-memory SQLite database (never the configured one).
 */
class PipelineAssignmentAccessTest extends TestCase
{
    private const ACCOUNT = 7;

    private const OTHER_ACCOUNT = 8;

    private const RESPONSIBLE = 41;

    private const TEAM_MEMBER = 42;

    private const OUTSIDER = 43;

    private const OWNER = 44;

    private const TEAM_LEAD = 45;

    private ?string $previousConnection = null;

    private ?Users $previousUser = null;

    private ?Accounts $previousAccount = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousConnection = DB::getDefaultConnection();
        $this->previousUser = $this->userHelperStatic('user');
        $this->previousAccount = $this->userHelperStatic('account');

        config(['database.connections.crm_pipeline_access_test' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::setDefaultConnection('crm_pipeline_access_test');
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        $this->createTables();
        $this->seedRows();

        $this->userHelperStatic('account', (new Accounts)->forceFill(['id' => self::ACCOUNT]));
    }

    protected function tearDown(): void
    {
        DB::purge('crm_pipeline_access_test');
        DB::setDefaultConnection($this->previousConnection);
        $this->userHelperStatic('user', $this->previousUser);
        $this->userHelperStatic('account', $this->previousAccount);

        parent::tearDown();
    }

    public function test_the_responsible_person_sees_the_pipelines_deals_customers_notes_and_quotes(): void
    {
        $this->actAs(self::RESPONSIBLE);

        $this->assertSame([100], $this->visibleIds(new Opportunities));
        $this->assertSame([500], $this->visibleIds(new CrmAccounts));
        // The colleague's note on the customer is shared; the note written in another account is not.
        $this->assertSame([900], $this->visibleIds(new Notes));
        $this->assertSame([700], $this->visibleIds(new Quotes));
    }

    public function test_members_and_the_lead_of_the_pipelines_sales_team_are_assigned_too(): void
    {
        foreach ([self::TEAM_MEMBER, self::TEAM_LEAD] as $userId) {
            $this->actAs($userId);

            $this->assertSame([101], $this->visibleIds(new Opportunities), "user $userId");
            $this->assertSame([501], $this->visibleIds(new CrmAccounts), "user $userId");
        }
    }

    public function test_a_sales_person_not_assigned_to_the_pipeline_keeps_the_own_records_scope(): void
    {
        $this->actAs(self::OUTSIDER);

        $this->assertSame([], $this->visibleIds(new Opportunities));
        $this->assertSame([], $this->visibleIds(new CrmAccounts));
        $this->assertSame([], $this->visibleIds(new Notes));
        $this->assertSame([], $this->visibleIds(new Quotes));

        // The deal owner still sees all of their own deals, on a pipeline or not, and nothing of other accounts.
        $this->actAs(self::OWNER);
        $this->assertSame([100, 101, 102], $this->visibleIds(new Opportunities));
    }

    public function test_removing_the_responsible_person_removes_the_access_at_once(): void
    {
        $this->actAs(self::RESPONSIBLE);
        $deal = $this->find(new Opportunities, 100);
        $this->assertTrue((new SalesPersonRole)->checkUpdatePolicy($deal, UserHelper::me()));

        DB::table('flow_pipelines')->where('id', 1)->update(['responsible_iam_user_id' => self::OUTSIDER]);

        $this->assertSame([], $this->visibleIds(new Opportunities));
        $this->assertSame([], $this->visibleIds(new CrmAccounts));
        $this->assertSame([], $this->visibleIds(new Notes));
        $this->assertFalse((new SalesPersonRole)->checkUpdatePolicy($deal, UserHelper::me()));

        // ... and it moves to the new responsible person.
        $this->actAs(self::OUTSIDER);
        $this->assertSame([100], $this->visibleIds(new Opportunities));
    }

    public function test_leaving_the_sales_team_removes_the_access(): void
    {
        DB::table('crm_sales_team_members')->where('member_iam_user_id', self::TEAM_MEMBER)->update(['deleted_at' => '2026-12-16 10:00:00']);
        $this->actAs(self::TEAM_MEMBER);

        $this->assertSame([], $this->visibleIds(new Opportunities));
        $this->assertSame([], $this->visibleIds(new CrmAccounts));
    }

    public function test_without_the_pipeline_team_column_only_the_responsible_person_is_assigned(): void
    {
        Schema::table('flow_pipelines', fn (Blueprint $table) => $table->dropColumn('crm_sales_team_id'));
        Cache::forget('table_flow_pipelines_has_column_crm_sales_team_id');

        $this->actAs(self::RESPONSIBLE);
        $this->assertSame([100], $this->visibleIds(new Opportunities));

        $this->actAs(self::TEAM_MEMBER);
        $this->assertSame([], $this->visibleIds(new Opportunities));
    }

    public function test_assigned_people_manage_but_do_not_delete_others_records(): void
    {
        $this->actAs(self::RESPONSIBLE);

        foreach ([new SalesPersonRole, new SeniorSalesPersonRole] as $role) {
            $deal = $this->find(new Opportunities, 100);
            $note = $this->find(new Notes, 900);
            $quote = $this->find(new Quotes, 700);
            $customer = $this->find(new CrmAccounts, 500);

            $this->assertTrue($role->checkUpdatePolicy($deal, UserHelper::me()), $role::NAME.' deal');
            $this->assertTrue($role->checkUpdatePolicy($note, UserHelper::me()), $role::NAME.' note');
            $this->assertTrue($role->checkUpdatePolicy($quote, UserHelper::me()), $role::NAME.' quote');
            $this->assertTrue($role->checkUpdatePolicy($customer, UserHelper::me()), $role::NAME.' customer');

            $this->assertFalse($role->checkDeletePolicy($deal, UserHelper::me()), $role::NAME.' delete deal');
            $this->assertFalse($role->checkDeletePolicy($note, UserHelper::me()), $role::NAME.' delete note');
            $this->assertFalse($role->checkDeletePolicy($quote, UserHelper::me()), $role::NAME.' delete quote');

            // A deal that is not on an assigned pipeline stays out of reach.
            $this->assertFalse($role->checkUpdatePolicy($this->find(new Opportunities, 102), UserHelper::me()), $role::NAME.' other deal');
        }

        // A granted note can not be moved into another account.
        $note = $this->find(new Notes, 900);
        $note->iam_account_id = self::OTHER_ACCOUNT;
        $this->assertFalse(PipelineAccessHelper::grants($note));
    }

    public function test_the_pipeline_grant_does_not_cross_accounts(): void
    {
        // The responsible person of a pipeline of another account gets nothing in the current account from it.
        $this->actAs(self::RESPONSIBLE);
        $this->assertNotContains(103, $this->visibleIds(new Opportunities));

        $this->userHelperStatic('account', (new Accounts)->forceFill(['id' => self::OTHER_ACCOUNT]));
        $this->assertSame([103], $this->visibleIds(new Opportunities));
        $this->assertSame([503], $this->visibleIds(new CrmAccounts));
    }

    private function actAs(int $userId): void
    {
        $this->userHelperStatic('user', (new Users)->forceFill(['id' => $userId]));
    }

    /**
     * @return int[]
     */
    private function visibleIds(Model $model): array
    {
        $builder = $model->newQueryWithoutScopes();
        (new SalesPersonRole)->apply($builder, $model);

        return $builder->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function find(Model $model, int $id): Model
    {
        return $model->newQueryWithoutScopes()->where('id', $id)->firstOrFail();
    }

    private function createTables(): void
    {
        $tables = [
            'flow_pipelines' => ['iam_account_id', 'responsible_iam_user_id', 'crm_sales_team_id'],
            'flow_items' => ['flow_pipeline_id', 'object_id', 'iam_account_id'],
            'crm_sales_teams' => ['lead_iam_user_id', 'iam_account_id'],
            'crm_sales_team_members' => ['crm_sales_team_id', 'member_iam_user_id', 'iam_account_id'],
            'crm_opportunities' => ['iam_account_id', 'iam_user_id', 'crm_account_id'],
            'crm_accounts' => ['iam_account_id', 'iam_user_id'],
            'crm_account_managers' => ['crm_account_id', 'iam_user_id', 'iam_account_id'],
            'crm_notes' => ['crm_account_id', 'iam_user_id', 'iam_account_id'],
            'crm_quotes' => ['crm_opportunity_id', 'iam_user_id', 'iam_account_id'],
        ];

        foreach ($tables as $table => $columns) {
            Schema::create($table, function (Blueprint $blueprint) use ($table, $columns) {
                $blueprint->bigIncrements('id');

                foreach ($columns as $column) {
                    $blueprint->bigInteger($column)->nullable();
                }

                if ($table === 'flow_items') {
                    $blueprint->string('object_type')->nullable();
                }

                $blueprint->timestamp('deleted_at')->nullable();
            });
        }
    }

    private function seedRows(): void
    {
        $type = PipelineAccessHelper::OPPORTUNITY_OBJECT_TYPE;

        DB::table('crm_sales_teams')->insert(['id' => 3, 'lead_iam_user_id' => self::TEAM_LEAD, 'iam_account_id' => self::ACCOUNT]);
        DB::table('crm_sales_team_members')->insert(['crm_sales_team_id' => 3, 'member_iam_user_id' => self::TEAM_MEMBER, 'iam_account_id' => self::ACCOUNT]);

        DB::table('flow_pipelines')->insert([
            ['id' => 1, 'iam_account_id' => self::ACCOUNT, 'responsible_iam_user_id' => self::RESPONSIBLE, 'crm_sales_team_id' => null],
            ['id' => 2, 'iam_account_id' => self::ACCOUNT, 'responsible_iam_user_id' => null, 'crm_sales_team_id' => 3],
            ['id' => 9, 'iam_account_id' => self::OTHER_ACCOUNT, 'responsible_iam_user_id' => self::RESPONSIBLE, 'crm_sales_team_id' => null],
        ]);

        // Every deal is owned by OWNER; 102 is on no pipeline, 103 belongs to another account.
        DB::table('crm_opportunities')->insert([
            ['id' => 100, 'iam_account_id' => self::ACCOUNT, 'iam_user_id' => self::OWNER, 'crm_account_id' => 500],
            ['id' => 101, 'iam_account_id' => self::ACCOUNT, 'iam_user_id' => self::OWNER, 'crm_account_id' => 501],
            ['id' => 102, 'iam_account_id' => self::ACCOUNT, 'iam_user_id' => self::OWNER, 'crm_account_id' => 502],
            ['id' => 103, 'iam_account_id' => self::OTHER_ACCOUNT, 'iam_user_id' => self::OWNER, 'crm_account_id' => 503],
        ]);

        DB::table('flow_items')->insert([
            ['flow_pipeline_id' => 1, 'object_type' => $type, 'object_id' => 100, 'iam_account_id' => self::ACCOUNT],
            ['flow_pipeline_id' => 2, 'object_type' => $type, 'object_id' => 101, 'iam_account_id' => self::ACCOUNT],
            ['flow_pipeline_id' => 9, 'object_type' => $type, 'object_id' => 103, 'iam_account_id' => self::OTHER_ACCOUNT],
        ]);

        foreach ([500, 501, 502, 503] as $id) {
            DB::table('crm_accounts')->insert(['id' => $id]);
        }

        DB::table('crm_notes')->insert([
            ['id' => 900, 'crm_account_id' => 500, 'iam_user_id' => self::OWNER, 'iam_account_id' => self::ACCOUNT],
            ['id' => 901, 'crm_account_id' => 502, 'iam_user_id' => self::OWNER, 'iam_account_id' => self::ACCOUNT],
            ['id' => 902, 'crm_account_id' => 500, 'iam_user_id' => self::OWNER, 'iam_account_id' => self::OTHER_ACCOUNT],
        ]);

        DB::table('crm_quotes')->insert([
            ['id' => 700, 'crm_opportunity_id' => 100, 'iam_user_id' => self::OWNER, 'iam_account_id' => self::ACCOUNT],
            ['id' => 701, 'crm_opportunity_id' => 102, 'iam_user_id' => self::OWNER, 'iam_account_id' => self::ACCOUNT],
        ]);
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
