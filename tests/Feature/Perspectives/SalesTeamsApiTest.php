<?php

namespace NextDeveloper\CRM\Tests\Feature\Perspectives;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use NextDeveloper\CRM\Database\Models\SalesTeamMembers;
use NextDeveloper\CRM\Database\Models\SalesTeams;
use NextDeveloper\CRM\Services\SalesTeamMembersService;
use NextDeveloper\CRM\Services\SalesTeamsService;
use Tests\TestCase;

/**
 * CRM sales teams service rules: only the manager manages teams, the alias is unique per account, a user sits in
 * one team only, deleting a team removes its members, and nothing crosses tenants.
 */
class SalesTeamsApiTest extends TestCase
{
    use DatabaseTransactions;
    use TwoTenantFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootTwoTenants();
    }

    private function failsToCreateTeam(array $data): bool
    {
        try {
            SalesTeamsService::create($data);
        } catch (\Throwable $e) {
            return true;
        }

        return false;
    }

    public function test_manager_manages_teams_and_members_person_only_reads(): void
    {
        $this->actAsRole('A', 'manager');

        $team = SalesTeamsService::create([
            'name' => 'Enterprise', 'alias' => 'ent', 'description' => 'big accounts',
            'lead_iam_user_id' => $this->user['A']['manager']->uuid,
        ]);
        $this->assertSame('ent', $team->alias);
        $this->assertEquals($this->account['A']->id, $team->iam_account_id);

        // alias is unique per account, case insensitive
        $this->assertTrue($this->failsToCreateTeam(['name' => 'Other', 'alias' => 'ENT']));

        // add the person; the same person can not be added twice
        $membership = SalesTeamMembersService::create([
            'crm_sales_team_id' => $team->uuid, 'member_iam_user_id' => $this->user['A']['person']->uuid,
        ]);
        $this->assertEquals($this->user['A']['person']->id, $membership->member_iam_user_id);

        $twice = false;
        try {
            SalesTeamMembersService::create([
                'crm_sales_team_id' => $team->uuid, 'member_iam_user_id' => $this->user['A']['person']->uuid,
            ]);
        } catch (\Throwable $e) {
            $twice = true;
        }
        $this->assertTrue($twice);

        // the person reads the team but can not create or delete
        $this->actAsRole('A', 'person');
        $this->assertTrue($this->sees(SalesTeams::class, $team->id));
        $this->assertTrue($this->sees(SalesTeamMembers::class, $membership->id));
        $this->assertTrue($this->failsToCreateTeam(['name' => 'Sneaky', 'alias' => 'sn']));

        // another tenant never sees it
        $this->actAsRole('B', 'manager');
        $this->assertFalse($this->sees(SalesTeams::class, $team->id));
        $this->assertFalse($this->sees(SalesTeamMembers::class, $membership->id));
    }

    public function test_lead_must_be_a_user_of_the_account(): void
    {
        $this->actAsRole('A', 'manager');

        $this->assertTrue($this->failsToCreateTeam([
            'name' => 'Foreign lead', 'lead_iam_user_id' => $this->user['B']['manager']->uuid,
        ]));
    }

    public function test_foreign_user_can_not_be_a_member(): void
    {
        $this->actAsRole('A', 'manager');
        $team = SalesTeamsService::create(['name' => 'Team', 'alias' => 'tm']);

        $failed = false;
        try {
            SalesTeamMembersService::create([
                'crm_sales_team_id' => $team->uuid, 'member_iam_user_id' => $this->user['B']['person']->uuid,
            ]);
        } catch (\Throwable $e) {
            $failed = true;
        }
        $this->assertTrue($failed);
    }

    public function test_deleting_a_team_removes_its_members(): void
    {
        $this->actAsRole('A', 'manager');
        $team = SalesTeamsService::create(['name' => 'Gone', 'alias' => 'gone']);
        $membership = SalesTeamMembersService::create([
            'crm_sales_team_id' => $team->uuid, 'member_iam_user_id' => $this->user['A']['person']->uuid,
        ]);

        SalesTeamsService::delete($team->uuid);

        $this->assertNotNull(SalesTeams::withoutGlobalScopes()->withTrashed()->find($team->id)->deleted_at);
        $this->assertNotNull(SalesTeamMembers::withoutGlobalScopes()->withTrashed()->find($membership->id)->deleted_at);
    }
}
