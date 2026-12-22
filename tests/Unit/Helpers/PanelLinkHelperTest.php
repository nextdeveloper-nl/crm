<?php

namespace NextDeveloper\CRM\Tests\Unit\Helpers;

use NextDeveloper\CRM\Helpers\PanelLinkHelper;
use PHPUnit\Framework\TestCase;

/**
 * Panel links in CRM emails carry the account that owns the record (leo4#1570).
 */
class PanelLinkHelperTest extends TestCase
{
    public function test_the_owning_account_is_added_as_a_query_parameter(): void
    {
        $this->assertSame(
            'https://cloud.plusclouds.com/crm/opportunity/opp-uuid?account=acc-uuid',
            PanelLinkHelper::build('https://cloud.plusclouds.com/', '/crm/opportunity/opp-uuid', 'acc-uuid')
        );
    }

    public function test_an_existing_query_string_is_kept(): void
    {
        $this->assertSame(
            'https://panel.test/crm/opportunity/opp-uuid?quote=q1&account=acc-uuid',
            PanelLinkHelper::build('https://panel.test', 'crm/opportunity/opp-uuid?quote=q1', 'acc-uuid')
        );
    }

    public function test_without_an_account_the_link_is_left_as_is(): void
    {
        $this->assertSame(
            'https://panel.test/crm/opportunity/opp-uuid',
            PanelLinkHelper::build('https://panel.test', 'crm/opportunity/opp-uuid', null)
        );
    }
}
