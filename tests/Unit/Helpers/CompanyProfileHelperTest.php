<?php

namespace NextDeveloper\CRM\Tests\Unit\Helpers;

use Carbon\Carbon;
use NextDeveloper\CRM\Helpers\CompanyProfileHelper;
use PHPUnit\Framework\TestCase;

/**
 * The company profile stored on crm_accounts.company_profile (leo4#1470).
 */
class CompanyProfileHelperTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_panel_payload_is_kept_as_sent(): void
    {
        $profile = [
            'industry' => ['Cloud Computing', 'AI'],
            'sector_focus' => ['Information Technology'],
            'is_startup' => true,
            'target_markets' => ['Growing companies'],
            'services' => ['Scalable infrastructure'],
            'enriched_at' => '2026-12-15T10:00:00.000Z',
            'enriched_by' => ['helper' => 'crm/accounts/analyze-customer', 'model' => 'company-analyzer'],
        ];

        $this->assertSame($profile, CompanyProfileHelper::normalize($profile));
    }

    public function test_helper_output_is_normalised(): void
    {
        Carbon::setTestNow('2026-12-15 12:00:00');

        $profile = CompanyProfileHelper::normalize([
            'industry' => [' Cloud ', 'cloud', '', null, 'AI'],
            'sector_focus' => 'Information Technology',
            'is_startup' => 'yes',
            'services' => ['x' => ['nested']],
            'enriched_by' => ['source' => 'leadocean', 'api_key' => 'secret'],
            'office_cities' => ['Istanbul'],
        ]);

        $this->assertSame(['Cloud', 'AI'], $profile['industry']);
        $this->assertSame(['Information Technology'], $profile['sector_focus']);
        $this->assertTrue($profile['is_startup']);
        $this->assertSame([], $profile['target_markets']);
        $this->assertSame([], $profile['services']);
        $this->assertSame(['source' => 'leadocean'], $profile['enriched_by']);
        $this->assertSame('2026-12-15T12:00:00+00:00', $profile['enriched_at']);
        $this->assertArrayNotHasKey('office_cities', $profile);
    }

    public function test_is_startup_answers(): void
    {
        $this->assertFalse(CompanyProfileHelper::normalize(['is_startup' => 'no'])['is_startup']);
        $this->assertFalse(CompanyProfileHelper::normalize(['is_startup' => false])['is_startup']);
        $this->assertNull(CompanyProfileHelper::normalize(['is_startup' => 'maybe'])['is_startup']);
        $this->assertNull(CompanyProfileHelper::normalize([])['is_startup']);
    }

    public function test_json_strings_are_decoded_and_null_clears_the_profile(): void
    {
        $this->assertSame(['AI'], CompanyProfileHelper::normalize('{"industry":["AI"]}')['industry']);
        $this->assertNull(CompanyProfileHelper::normalize(null));
        $this->assertNull(CompanyProfileHelper::normalize('not json'));
    }
}
