<?php

namespace NextDeveloper\CRM\Tests\Unit;

use NextDeveloper\CRM\Actions\Quotes\ConvertQuoteToInvoice;
use NextDeveloper\CRM\Database\Models\Quotes;
use NextDeveloper\CRM\Exceptions\NotReadyException;
use NextDeveloper\CRM\Services\QuotesService;
use Tests\TestCase;

/**
 * leo4#1517: which quotes can be converted to an invoice. DB-free.
 *
 *  approvals ON  (crm.quote_approval_enabled = true):  approved only
 *  approvals OFF (default):                            approved or draft (NULL = draft)
 *  never: pending-approval, rejected, cancelled, other levels, already converted
 */
class QuoteConversionRulesTest extends TestCase
{
    public function test_with_approvals_off_draft_and_approved_quotes_convert(): void
    {
        config(['crm.quote_approval_enabled' => false]);

        $this->assertFalse(QuotesService::conversionRequiresApproval());
        $this->assertSame(['approved', 'draft'], QuotesService::convertibleApprovalLevels());

        $this->assertTrue(QuotesService::isConvertible($this->quote('draft')));
        $this->assertTrue(QuotesService::isConvertible($this->quote(null)));
        $this->assertTrue(QuotesService::isConvertible($this->quote('approved')));
    }

    public function test_with_approvals_on_only_approved_quotes_convert(): void
    {
        config(['crm.quote_approval_enabled' => true]);

        $this->assertTrue(QuotesService::conversionRequiresApproval());
        $this->assertSame(['approved'], QuotesService::convertibleApprovalLevels());

        $this->assertTrue(QuotesService::isConvertible($this->quote('approved')));
        $this->assertFalse(QuotesService::isConvertible($this->quote('draft')));
        $this->assertFalse(QuotesService::isConvertible($this->quote(null)));
    }

    public function test_rejected_cancelled_pending_and_converted_quotes_never_convert(): void
    {
        foreach ([false, true] as $approvalsOn) {
            config(['crm.quote_approval_enabled' => $approvalsOn]);

            foreach (['pending-approval', 'rejected', 'cancelled', 'declined', ''] as $level) {
                $this->assertFalse(QuotesService::isConvertible($this->quote($level)), "{$level} / approvals ".($approvalsOn ? 'on' : 'off'));
            }

            $this->assertFalse(QuotesService::isConvertible($this->quote('approved', true)));
            $this->assertFalse(QuotesService::isConvertible($this->quote('draft', true)));
        }
    }

    public function test_the_action_and_the_service_refuse_a_quote_that_cannot_convert(): void
    {
        config(['crm.quote_approval_enabled' => true]);

        try {
            new ConvertQuoteToInvoice($this->quote('draft'));
            $this->fail('A draft quote must not convert while approvals are on.');
        } catch (NotReadyException $exception) {
            $this->assertStringContainsString('approved', $exception->getMessage());
        }

        $this->expectException(\RuntimeException::class);
        QuotesService::convertToInvoice($this->quote('rejected'));
    }

    private function quote(?string $level, bool $converted = false): Quotes
    {
        return (new Quotes())->forceFill(['id' => 1, 'approval_level' => $level, 'is_converted' => $converted]);
    }
}
