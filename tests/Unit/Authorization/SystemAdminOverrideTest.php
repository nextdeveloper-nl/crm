<?php

namespace NextDeveloper\CRM\Tests\Unit\Authorization;

use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\CRM\Actions\Concerns\RequiresSalesManager;
use NextDeveloper\CRM\Authorization\Roles\BusinessDevelopmentRepresentative;
use NextDeveloper\CRM\Authorization\Roles\MarketingManagerRole;
use NextDeveloper\CRM\Authorization\Roles\PlusCloudsSalesManagerRole;
use NextDeveloper\CRM\Authorization\Roles\SalesAdminRole;
use NextDeveloper\CRM\Authorization\Roles\SalesDevelopmentRepresentative;
use NextDeveloper\CRM\Authorization\Roles\SalesManagerRole;
use NextDeveloper\CRM\Authorization\Roles\SalesPersonRole;
use NextDeveloper\CRM\Authorization\Roles\SalesTeamLeadRole;
use NextDeveloper\CRM\Authorization\Roles\SeniorSalesPersonRole;
use NextDeveloper\CRM\Helpers\CrmRoleGate;
use NextDeveloper\IAM\Authorization\Roles\SystemAdminRole;
use Tests\TestCase;

/**
 * leo4#1536: system-admin may change any customer or opportunity, also when it is not on the account team.
 * DB-free: role names are faked through CrmRoleGate::fakeRoleNames().
 */
class SystemAdminOverrideTest extends TestCase
{
    protected function tearDown(): void
    {
        CrmRoleGate::fakeRoleNames(null);

        parent::tearDown();
    }

    /**
     * Row scope: IAM picks the first role (by level, ascending) whose canBeApplied() accepts the table, both for the
     * AuthorizationScope apply() and for UserHelper::can(). system-admin must come before every CRM role, so a system
     * admin that also holds e.g. sales-person is never limited to "own" customers or opportunities.
     */
    public function test_system_admin_comes_before_every_crm_role_for_crm_tables(): void
    {
        $crmRoles = [
            SalesAdminRole::class, SalesManagerRole::class, PlusCloudsSalesManagerRole::class, MarketingManagerRole::class,
            BusinessDevelopmentRepresentative::class, SalesDevelopmentRepresentative::class, SalesTeamLeadRole::class,
            SeniorSalesPersonRole::class, SalesPersonRole::class,
        ];

        $systemAdmin = new SystemAdminRole();

        foreach (['crm_accounts', 'crm_accounts_perspective', 'crm_opportunities', 'crm_opportunities_perspective', 'crm_account_managers'] as $table) {
            $this->assertTrue($systemAdmin->canBeApplied($table), $table);
        }

        foreach ($crmRoles as $role) {
            $this->assertLessThan($role::LEVEL, SystemAdminRole::LEVEL, $role);
        }
    }

    public function test_the_gate_lists_add_system_admin_and_never_sales_person(): void
    {
        $this->assertSame(['sales-manager', 'sales-admin', 'system-admin'], CrmRoleGate::SALES_MANAGER_ROLES);
        $this->assertSame(['sales-admin', 'system-admin'], CrmRoleGate::SALES_ADMIN_ROLES);

        foreach ([CrmRoleGate::SALES_MANAGER_ROLES, CrmRoleGate::SALES_ADMIN_ROLES] as $list) {
            $this->assertNotContains('sales-person', $list);
            $this->assertNotContains('sales-team-lead', $list);
        }
    }

    public function test_holds_any_and_admin_override(): void
    {
        $allowed = CrmRoleGate::SALES_MANAGER_ROLES;

        $this->assertTrue(CrmRoleGate::holdsAny($allowed, ['sales-person', 'system-admin']));
        $this->assertTrue(CrmRoleGate::holdsAny($allowed, ['sales-manager']));
        $this->assertFalse(CrmRoleGate::holdsAny($allowed, ['sales-person', 'senior-sales-person', 'sales-team-lead']));
        $this->assertFalse(CrmRoleGate::holdsAny($allowed, []));

        // Override = passes only through system-admin.
        $this->assertTrue(CrmRoleGate::isAdminOverride($allowed, ['sales-person', 'system-admin']));
        $this->assertFalse(CrmRoleGate::isAdminOverride($allowed, ['sales-manager', 'system-admin']));
        $this->assertFalse(CrmRoleGate::isAdminOverride($allowed, ['sales-manager']));
        $this->assertFalse(CrmRoleGate::isAdminOverride($allowed, ['sales-person']));
    }

    public function test_sales_manager_actions_accept_system_admin_and_keep_refusing_sales_people(): void
    {
        $gate = $this->gate();

        foreach ([['system-admin'], ['sales-person', 'system-admin'], ['sales-manager'], ['sales-admin']] as $roles) {
            CrmRoleGate::fakeRoleNames($roles);
            $gate->salesManager();
            $this->addToAssertionCount(1);
        }

        foreach ([['sales-person'], ['sales-person', 'senior-sales-person', 'sales-team-lead'], ['iam-admin'], []] as $roles) {
            CrmRoleGate::fakeRoleNames($roles);

            try {
                $gate->salesManager();
                $this->fail('Refused roles passed: '.implode(',', $roles));
            } catch (NotAllowedException $exception) {
                $this->assertStringContainsString('Only a sales manager can run this action.', $exception->getMessage());
            }
        }
    }

    public function test_suspend_actions_accept_system_admin_but_not_sales_managers(): void
    {
        $gate = $this->gate();

        foreach ([['system-admin'], ['sales-admin']] as $roles) {
            CrmRoleGate::fakeRoleNames($roles);
            $gate->salesAdmin();
            $this->addToAssertionCount(1);
        }

        foreach ([['sales-manager'], ['sales-person'], ['plusclouds-sales-manager']] as $roles) {
            CrmRoleGate::fakeRoleNames($roles);

            try {
                $gate->salesAdmin();
                $this->fail('Refused roles passed: '.implode(',', $roles));
            } catch (NotAllowedException $exception) {
                $this->assertStringContainsString('sales admin', $exception->getMessage());
            }
        }
    }

    public function test_only_the_override_is_logged(): void
    {
        Log::spy();

        CrmRoleGate::fakeRoleNames(['sales-manager']);
        $this->gate()->salesManager();
        Log::shouldNotHaveReceived('info');

        CrmRoleGate::fakeRoleNames(['sales-person', 'system-admin']);
        $this->gate()->salesManager();
        Log::shouldHaveReceived('info')
            ->withArgs(fn ($message, $context) => $message === '[CRM] system-admin override'
                && str_contains($context['action'], 'class@anonymous'))
            ->once();
    }

    private function gate(): object
    {
        return new class {
            use RequiresSalesManager;

            public function salesManager(): void
            {
                $this->requireSalesManager();
            }

            public function salesAdmin(): void
            {
                $this->requireSalesAdmin();
            }
        };
    }
}
