<?php

namespace NextDeveloper\CRM\Tests\Unit\Authorization;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use NextDeveloper\CRM\Database\Models\Accounts as CrmAccounts;
use NextDeveloper\CRM\Database\Models\Notes;
use NextDeveloper\CRM\Database\Scopes\TenantScope;
use NextDeveloper\CRM\Helpers\TenantHelper;
use NextDeveloper\IAM\Database\Models\Accounts;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Helpers\UserHelper;
use Tests\TestCase;

/**
 * leo4#1543: a tenant sees the customer of its own deals even when another tenant owns that customer's CRM record.
 * Unrelated customers of other tenants stay hidden, the other tenant's notes stay hidden, and only the owning tenant
 * may change or delete the customer record.
 *
 * Runs the real TenantScope SQL on an in-memory SQLite database (never the configured one).
 */
class OwnDealCustomerAcrossTenantsTest extends TestCase
{
    private const PLATFORM = 1;

    private const TENANT = 7;

    private const OTHER_TENANT = 8;

    private const USER = 41;

    private ?string $previousConnection = null;

    private ?Users $previousUser = null;

    private ?Accounts $previousAccount = null;

    private mixed $previousBypass = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousConnection = DB::getDefaultConnection();
        $this->previousUser = $this->userHelperStatic('user');
        $this->previousAccount = $this->userHelperStatic('account');
        $this->previousBypass = $this->userHelperStatic('isBypassRolesCheck');

        config(['database.connections.crm_own_deal_customer_test' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);
        DB::setDefaultConnection('crm_own_deal_customer_test');
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        config([
            'crm.tenant_isolation.enabled' => true,
            'crm.tenant_isolation.platform_account_id' => self::PLATFORM,
        ]);

        $this->createTables();
        $this->seedRows();

        $this->userHelperStatic('isBypassRolesCheck', false);
        $this->userHelperStatic('user', (new Users)->forceFill(['id' => self::USER]));
        $this->actIn(self::TENANT);
    }

    protected function tearDown(): void
    {
        DB::purge('crm_own_deal_customer_test');
        DB::setDefaultConnection($this->previousConnection);
        $this->userHelperStatic('user', $this->previousUser);
        $this->userHelperStatic('account', $this->previousAccount);
        $this->userHelperStatic('isBypassRolesCheck', $this->previousBypass);

        parent::tearDown();
    }

    public function test_the_customer_of_an_own_deal_is_visible_when_another_tenant_owns_it(): void
    {
        // 600: other tenant's customer of our deal; 602: our own customer.
        $this->assertSame([600, 602], $this->visibleIds(new CrmAccounts));
    }

    public function test_unrelated_customers_of_other_tenants_stay_hidden(): void
    {
        // 601 has no deal of ours, 603 only a deleted one, 604 only another tenant's deal.
        $visible = $this->visibleIds(new CrmAccounts);

        $this->assertNotContains(601, $visible);
        $this->assertNotContains(603, $visible);
        $this->assertNotContains(604, $visible);

        // The other tenant still sees its own customers and not ours.
        $this->actIn(self::OTHER_TENANT);
        $this->assertSame([600, 601, 603, 604], $this->visibleIds(new CrmAccounts));
    }

    public function test_the_other_tenants_notes_on_that_customer_stay_hidden(): void
    {
        $this->assertSame([910], $this->visibleIds(new Notes));

        $this->actIn(self::OTHER_TENANT);
        $this->assertSame([911], $this->visibleIds(new Notes));
    }

    public function test_only_the_owning_tenant_may_change_the_customer_record(): void
    {
        $foreign = $this->find(600);
        $own = $this->find(602);

        $this->assertFalse(TenantHelper::mayWriteCrmAccount($foreign));
        $this->assertTrue(TenantHelper::mayWriteCrmAccount($own));

        // Setting the owner on the model does not help: the stored owner decides.
        $foreign->owner_iam_account_id = self::TENANT;
        $this->assertFalse(TenantHelper::mayWriteCrmAccount($foreign));

        // The owning tenant and the platform account may.
        $this->actIn(self::OTHER_TENANT);
        $this->assertTrue(TenantHelper::mayWriteCrmAccount($this->find(600)));
        $this->actIn(self::PLATFORM);
        $this->assertTrue(TenantHelper::mayWriteCrmAccount($this->find(600)));
    }

    public function test_deleting_the_deal_removes_the_access(): void
    {
        DB::table('crm_opportunities')->where('id', 200)->update(['deleted_at' => '2026-12-16 10:00:00']);

        $this->assertSame([602], $this->visibleIds(new CrmAccounts));
    }

    private function actIn(int $accountId): void
    {
        $this->userHelperStatic('account', (new Accounts)->forceFill(['id' => $accountId]));
    }

    /**
     * @return int[]
     */
    private function visibleIds(Model $model): array
    {
        $builder = $model->newQueryWithoutScopes();
        (new TenantScope)->apply($builder, $model);

        return $builder->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function find(int $id): CrmAccounts
    {
        return (new CrmAccounts)->newQueryWithoutScopes()->where('id', $id)->firstOrFail();
    }

    private function createTables(): void
    {
        $tables = [
            'crm_accounts' => ['owner_iam_account_id', 'iam_account_id'],
            'crm_opportunities' => ['iam_account_id', 'iam_user_id', 'crm_account_id'],
            'crm_notes' => ['crm_account_id', 'iam_user_id', 'iam_account_id'],
        ];

        foreach ($tables as $table => $columns) {
            Schema::create($table, function (Blueprint $blueprint) use ($columns) {
                $blueprint->bigIncrements('id');

                foreach ($columns as $column) {
                    $blueprint->bigInteger($column)->nullable();
                }

                $blueprint->timestamp('deleted_at')->nullable();
            });
        }

        // Read by UserHelper::bypassRolesCheck() (system-admin check); empty, so nobody is a system admin.
        Schema::create('iam_user_roles', function (Blueprint $blueprint) {
            $blueprint->bigIncrements('id');
            $blueprint->bigInteger('iam_user_id')->nullable();
            $blueprint->bigInteger('iam_account_id')->nullable();
            $blueprint->bigInteger('level')->nullable();
            $blueprint->boolean('is_active')->default(true);
            $blueprint->string('name')->nullable();
            $blueprint->timestamp('deleted_at')->nullable();
        });
    }

    private function seedRows(): void
    {
        DB::table('crm_accounts')->insert([
            ['id' => 600, 'owner_iam_account_id' => self::OTHER_TENANT],
            ['id' => 601, 'owner_iam_account_id' => self::OTHER_TENANT],
            ['id' => 602, 'owner_iam_account_id' => self::TENANT],
            ['id' => 603, 'owner_iam_account_id' => self::OTHER_TENANT],
            ['id' => 604, 'owner_iam_account_id' => self::OTHER_TENANT],
        ]);

        DB::table('crm_opportunities')->insert([
            ['id' => 200, 'iam_account_id' => self::TENANT, 'iam_user_id' => self::USER, 'crm_account_id' => 600, 'deleted_at' => null],
            ['id' => 201, 'iam_account_id' => self::TENANT, 'iam_user_id' => self::USER, 'crm_account_id' => 603, 'deleted_at' => '2026-12-01 10:00:00'],
            ['id' => 202, 'iam_account_id' => self::TENANT, 'iam_user_id' => self::USER, 'crm_account_id' => 602, 'deleted_at' => null],
            ['id' => 203, 'iam_account_id' => self::OTHER_TENANT, 'iam_user_id' => 99, 'crm_account_id' => 604, 'deleted_at' => null],
        ]);

        DB::table('crm_notes')->insert([
            ['id' => 910, 'crm_account_id' => 600, 'iam_user_id' => self::USER, 'iam_account_id' => self::TENANT],
            ['id' => 911, 'crm_account_id' => 600, 'iam_user_id' => 99, 'iam_account_id' => self::OTHER_TENANT],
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
