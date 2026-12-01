<?php

namespace NextDeveloper\CRM\Tests\Feature\Perspectives;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use NextDeveloper\CRM\Authorization\Roles\SalesManagerRole;
use NextDeveloper\CRM\Authorization\Roles\SalesPersonRole;
use NextDeveloper\CRM\Authorization\Roles\SalesTeamLeadRole;
use NextDeveloper\CRM\Authorization\Roles\SeniorSalesPersonRole;
use NextDeveloper\CRM\Database\Models\Accounts;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\CRM\Services\SalesTeamsService;
use NextDeveloper\IAM\Helpers\UserHelper;
use NextDeveloper\IAM\Services\RolesService;
use NextDeveloper\IAM\Services\UsersService;
use Tests\TestCase;

/**
 * senior-sales-person (140) and sales-team-lead (135): the ladder between sales-person and sales-manager.
 * A senior sees only its own records; a team lead also sees the records of the members of the teams it leads, and
 * nobody outside the team or in another tenant.
 */
class SalesTeamLeadPerspectiveTest extends TestCase
{
    use DatabaseTransactions;
    use TwoTenantFixture;

    private $senior;
    private $lead;
    private $member;      // in the lead's team
    private $outsider;    // same tenant, other team / no team
    private array $opp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTwoTenants();

        $account = $this->account['A'];
        $this->actAs($this->user['A']['admin'], $account);

        $this->senior = UsersService::createWithEmail(fake()->unique()->safeEmail());
        $this->lead = UsersService::createWithEmail(fake()->unique()->safeEmail());
        $this->member = UsersService::createWithEmail(fake()->unique()->safeEmail());
        $this->outsider = UsersService::createWithEmail(fake()->unique()->safeEmail());

        foreach ([$this->senior, $this->lead, $this->member, $this->outsider] as $u) {
            RolesService::assignDefaultRoles($u, $account);
        }

        RolesService::assignUserToRole($this->senior, RolesService::getRole(new SeniorSalesPersonRole()), $account);
        RolesService::assignUserToRole($this->lead, RolesService::getRole(new SalesTeamLeadRole()), $account);
        RolesService::assignUserToRole($this->member, RolesService::getRole(new SalesPersonRole()), $account);
        RolesService::assignUserToRole($this->outsider, RolesService::getRole(new SalesPersonRole()), $account);

        // team led by $lead with $member in it (rows inserted like the fixture does for managers)
        $teamId = \DB::table('crm_sales_teams')->insertGetId([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'team-a', 'alias' => 'ta', 'description' => 'test team',
            'lead_iam_user_id' => $this->lead->id,
            'iam_account_id' => $account->id, 'iam_user_id' => $this->user['A']['admin']->id,
        ]);
        \DB::table('crm_sales_team_members')->insert([
            'uuid' => (string) \Illuminate\Support\Str::uuid(),
            'crm_sales_team_id' => $teamId, 'member_iam_user_id' => $this->member->id,
            'iam_account_id' => $account->id, 'iam_user_id' => $this->user['A']['admin']->id,
        ]);

        $crmAccountId = $this->crmAccount['A']['id'];
        foreach (['senior', 'lead', 'member', 'outsider'] as $who) {
            $this->opp[$who] = $this->opportunityRow($account->id, $this->{$who}->id, $crmAccountId, "opp-$who");
        }

        // the member manages the first customer record, the outsider the second
        \DB::table('crm_account_managers')->insert([
            'crm_account_id' => $this->crmAccount['A']['id'], 'iam_user_id' => $this->member->id,
            'iam_account_id' => $account->id,
        ]);
        \DB::table('crm_account_managers')->insert([
            'crm_account_id' => $this->crmAccountOther['A']['id'], 'iam_user_id' => $this->outsider->id,
            'iam_account_id' => $account->id,
        ]);
    }

    private function actAsUser($user): void
    {
        $this->actAs($user, $this->account['A']);
    }

    // ---------------------------------------------------------------- the ladder

    public function test_permission_ladder_is_a_superset_chain(): void
    {
        $person = (new SalesPersonRole())->allowedOperations();
        $senior = (new SeniorSalesPersonRole())->allowedOperations();
        $lead = (new SalesTeamLeadRole())->allowedOperations();
        $manager = (new SalesManagerRole())->allowedOperations();

        $this->assertEmpty(array_diff($person, $senior));
        $this->assertEmpty(array_diff($senior, $lead));
        // the manager may lack some operations of the lead on purpose, but must keep the destructive ones
        $this->assertContains('crm_quotes:delete', $manager);
        $this->assertContains('crm_quotes:delete', $senior);
        $this->assertNotContains('crm_quotes:delete', $person);
    }

    public function test_levels_sit_between_person_and_manager(): void
    {
        $this->assertSame(140, SeniorSalesPersonRole::LEVEL);
        $this->assertSame(135, SalesTeamLeadRole::LEVEL);
        $this->assertTrue(SalesManagerRole::LEVEL < SalesTeamLeadRole::LEVEL);
        $this->assertTrue(SeniorSalesPersonRole::LEVEL < SalesPersonRole::LEVEL);
    }

    public function test_role_names(): void
    {
        $this->assertSame('senior-sales-person', (new SeniorSalesPersonRole())->getName());
        $this->assertSame('sales-team-lead', (new SalesTeamLeadRole())->getName());
        $this->assertSame(135, (new SalesTeamLeadRole())->getLevel());
    }

    // ---------------------------------------------------------------- team ids

    public function test_team_member_ids(): void
    {
        $ids = SalesTeamsService::getTeamMemberIds($this->lead->id, $this->account['A']->id);

        $this->assertContains((int) $this->lead->id, $ids);
        $this->assertContains((int) $this->member->id, $ids);
        $this->assertNotContains((int) $this->outsider->id, $ids);
    }

    public function test_removed_member_and_deleted_team_grant_nothing(): void
    {
        // soft deleted membership: the member is out of the team
        \DB::table('crm_sales_team_members')->where('member_iam_user_id', $this->member->id)
            ->update(['deleted_at' => now()]);
        $this->assertNotContains(
            (int) $this->member->id,
            SalesTeamsService::getTeamMemberIds($this->lead->id, $this->account['A']->id)
        );

        // soft deleted team: nothing but the lead itself
        \DB::table('crm_sales_team_members')->where('member_iam_user_id', $this->member->id)
            ->update(['deleted_at' => null]);
        \DB::table('crm_sales_teams')->where('lead_iam_user_id', $this->lead->id)->update(['deleted_at' => now()]);
        $this->assertSame(
            [(int) $this->lead->id],
            SalesTeamsService::getTeamMemberIds($this->lead->id, $this->account['A']->id)
        );

        // the lead no longer sees the former member's opportunity
        $this->actAsUser($this->lead);
        $this->assertFalse($this->sees(Opportunities::class, $this->opp['member']['id']));
    }

    public function test_lead_without_team_gets_only_itself(): void
    {
        $this->assertSame(
            [(int) $this->senior->id],
            SalesTeamsService::getTeamMemberIds($this->senior->id, $this->account['A']->id)
        );
    }

    // ---------------------------------------------------------------- visibility

    public function test_senior_sees_only_own_opportunity(): void
    {
        $this->actAsUser($this->senior);

        $this->assertTrue($this->sees(Opportunities::class, $this->opp['senior']['id']));
        $this->assertFalse($this->sees(Opportunities::class, $this->opp['member']['id']));
        $this->assertFalse($this->sees(Opportunities::class, $this->opp['lead']['id']));
    }

    public function test_lead_sees_own_and_team_opportunities_not_outsiders(): void
    {
        $this->actAsUser($this->lead);

        $this->assertTrue($this->sees(Opportunities::class, $this->opp['lead']['id']));
        $this->assertTrue($this->sees(Opportunities::class, $this->opp['member']['id']));
        $this->assertFalse($this->sees(Opportunities::class, $this->opp['outsider']['id']));
        $this->assertFalse($this->sees(Opportunities::class, $this->opp['senior']['id']));
    }

    public function test_lead_never_reads_another_tenants_opportunity(): void
    {
        $this->actAsUser($this->lead);

        $this->assertFalse($this->sees(Opportunities::class, $this->opportunity['B']['person']['id']));
    }

    public function test_lead_sees_accounts_managed_by_team_not_by_outsiders(): void
    {
        $this->actAsUser($this->lead);

        $this->assertTrue($this->sees(Accounts::class, $this->crmAccount['A']['id']));        // managed by member
        $this->assertFalse($this->sees(Accounts::class, $this->crmAccountOther['A']['id'])); // managed by outsider
        $this->assertFalse($this->sees(Accounts::class, $this->crmAccount['B']['id']));
    }

    // ---------------------------------------------------------------- update policy

    public function test_lead_may_update_team_opportunity_but_not_outsiders(): void
    {
        $this->actAsUser($this->lead);
        $role = new SalesTeamLeadRole();
        $me = UserHelper::me();

        $memberOpp = Opportunities::withoutGlobalScopes()->find($this->opp['member']['id']);
        $outsiderOpp = Opportunities::withoutGlobalScopes()->find($this->opp['outsider']['id']);

        $this->assertTrue($role->checkUpdatePolicy($memberOpp, $me));
        $this->assertFalse($role->checkUpdatePolicy($outsiderOpp, $me));
    }

    public function test_senior_cannot_update_a_colleagues_opportunity(): void
    {
        $this->actAsUser($this->senior);
        $role = new SeniorSalesPersonRole();

        $memberOpp = Opportunities::withoutGlobalScopes()->find($this->opp['member']['id']);

        $this->assertFalse($role->checkUpdatePolicy($memberOpp, UserHelper::me()));
    }

    public function test_lead_cannot_move_a_team_opportunity_to_an_outsider(): void
    {
        $this->actAsUser($this->lead);
        $role = new SalesTeamLeadRole();

        $memberOpp = Opportunities::withoutGlobalScopes()->find($this->opp['member']['id']);
        $memberOpp->iam_user_id = $this->outsider->id;

        $this->assertFalse($role->checkUpdatePolicy($memberOpp, UserHelper::me()));
    }
}
