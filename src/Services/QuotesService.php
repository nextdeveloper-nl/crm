<?php

namespace NextDeveloper\CRM\Services;

use App\Envelopes\Accounting\QuoteConvertedToInvoiceEnvelope;
use NextDeveloper\Commons\Database\Models\Currencies;
use NextDeveloper\CRM\Services\AbstractServices\AbstractQuotesService;
use Carbon\Carbon;
use Helpers\InvoiceHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Accounting\Helpers\AccountingHelper;
use NextDeveloper\Accounting\Services\InvoiceItemsService;
use NextDeveloper\Accounting\Services\InvoicesService;
use NextDeveloper\Communication\Helpers\Communicate;
use NextDeveloper\CRM\Database\Models\Accounts;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\CRM\Database\Models\QuoteItems;
use NextDeveloper\CRM\Database\Models\Quotes;
use NextDeveloper\Events\Services\Events;
use NextDeveloper\IAM\Helpers\UserHelper;
use NextDeveloper\Marketplace\Database\Models\ProductCatalogs;

/**
 * This class is responsible from managing the data for Quotes
 *
 * Class QuotesService.
 *
 * @package NextDeveloper\CRM\Database\Models
 */
class QuotesService extends AbstractQuotesService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Workflow fields only the approval actions (and trusted server code) may write. A client that could PATCH
     * approval_level could approve its own discount and then convert the quote to an invoice.
     */
    private const WORKFLOW_FIELDS = ['approval_level', 'is_converted', 'accounting_invoice_id'];

    private static function withoutWorkflowFields(array $data): array
    {
        return UserHelper::bypassRolesCheck() ? $data : array_diff_key($data, array_flip(self::WORKFLOW_FIELDS));
    }

    public static function create($data)
    {
        $data = self::withoutWorkflowFields(\NextDeveloper\CRM\Helpers\TenantHelper::guardWrite($data));

        // The quote belongs to the account that owns its opportunity, not to whichever account the caller acts in
        // (guardWrite drops a client-chosen iam_account_id). They differ only for callers that can see several
        // tenants, e.g. the platform account; deriving it keeps the quote visible to the tenant it is for.
        // The opportunity lookup is scoped, and guardWrite has already proven it is visible.
        if (!empty($data['crm_opportunity_id'])) {
            $opportunity = Opportunities::query()
                ->when(is_numeric($data['crm_opportunity_id']),
                    fn ($q) => $q->where('id', (int) $data['crm_opportunity_id']),
                    fn ($q) => $q->where('uuid', $data['crm_opportunity_id']))
                ->first();

            if ($opportunity) {
                $data['iam_account_id'] = $opportunity->iam_account_id;

                // A quote sent without a currency gets the currency of the customer's accounting account; before,
                // it had none and showed "-". Stays empty when the chain cannot be resolved.
                if (empty($data['common_currency_id'])) {
                    $currencyUuid = self::getDefaultCurrencyUuid($opportunity);

                    if ($currencyUuid) {
                        $data['common_currency_id'] = $currencyUuid;
                    }
                }
            }
        }

        return parent::create($data);
    }

    public static function update($id, $data)
    {
        return parent::update($id, self::withoutWorkflowFields(\NextDeveloper\CRM\Helpers\TenantHelper::guardWrite($data)));
    }

    /**
     * Uuid of the currency of the accounting account that belongs to the opportunity's customer
     * (accounting_accounts.iam_account_id = crm_accounts.iam_account_id), or null when the customer, the accounting
     * account or its currency cannot be found.
     */
    private static function getDefaultCurrencyUuid(Opportunities $opportunity): ?string
    {
        $crmAccount = Accounts::withoutGlobalScopes()->where('id', $opportunity->crm_account_id)->first();

        $accountingAccount = $crmAccount ? AccountingHelper::getAccountFromCrmAccount($crmAccount) : null;

        if (!$accountingAccount || !$accountingAccount->common_currency_id) {
            return null;
        }

        $currency = Currencies::withoutGlobalScopes()->where('id', $accountingAccount->common_currency_id)->first();

        return $currency ? $currency->uuid : null;
    }

    /**
     * Whether a quote has to be approved before it can become an invoice. True only while the
     * approval flow is on (config crm.quote_approval_enabled); with it off no quote can ever be
     * approved, so draft quotes convert too (leo4#1517).
     */
    public static function conversionRequiresApproval(): bool
    {
        return (bool) config('crm.quote_approval_enabled', false);
    }

    /**
     * The approval levels a quote may be in to be converted to an invoice:
     * approvals on → 'approved' only; approvals off → 'approved' or 'draft' (NULL counts as draft,
     * the column default). Pending, rejected, cancelled or any other level never converts.
     *
     * @return array<int, string>
     */
    public static function convertibleApprovalLevels(): array
    {
        return self::conversionRequiresApproval() ? ['approved'] : ['approved', 'draft'];
    }

    /**
     * Whether the quote can be converted to an invoice now: not converted yet and in a convertible
     * approval level (see convertibleApprovalLevels()).
     */
    public static function isConvertible(Quotes $quote): bool
    {
        if ($quote->is_converted) {
            return false;
        }

        $level = $quote->approval_level ?? 'draft';

        return in_array($level, self::convertibleApprovalLevels(), true);
    }

    /**
     * Convert a given quote into an invoice with items, idempotently.
     * Returns the created invoice model.
     *
     * @throws \Throwable
     */
    public static function convertToInvoice(Quotes $quote)
    {
        // Guard: not converted yet, and approved (or a draft while the approval flow is off)
        if (!self::isConvertible($quote)) {
            throw new \RuntimeException(self::conversionRequiresApproval()
                ? 'Quote must be approved and not converted.'
                : 'Only draft or approved quotes that are not converted yet can be converted.');
        }

        // Resolve CRM account via opportunity
        if (!$quote->crm_opportunity_id) {
            throw new \RuntimeException('Cannot find CRM opportunity for the quote.');
        }

        $opportunity = Opportunities::withoutGlobalScopes()
            ->where('id', $quote->crm_opportunity_id)
            ->first();

        if (!$opportunity) {
            throw new \RuntimeException('Cannot find CRM opportunity for the quote.');
        }

        $crmAccount = Accounts::withoutGlobalScopes()
            ->where('id', $opportunity->crm_account_id)
            ->first();

        if (!$crmAccount) {
            throw new \RuntimeException('Cannot find CRM account for the quote.');
        }

        $accountingAccount = AccountingHelper::getAccountFromCrmAccount($crmAccount);

        DB::beginTransaction();
        try {
            // Lock the quote row to ensure idempotency
            $lockedQuote = Quotes::withoutGlobalScopes()
                ->lockForUpdate()
                ->find($quote->id);

            if (!$lockedQuote) {
                throw new \RuntimeException('Quote not found during conversion.');
            }

            if ($lockedQuote->is_converted) {
                // Already converted;
                DB::commit();
                return $lockedQuote->invoice ?? (object) ['id' => $lockedQuote->accounting_invoice_id];
            }

            $invoiceData = [
                'accounting_account_id' => $accountingAccount->id,
                'amount' => 0,
                'common_currency_id' => self::defaultCurrencyId(),
                'vat' => 0,
                'is_paid' => false,
                'is_refund' => false,
                'is_payable' => true,
                'is_sealed' => true,
                'due_date' => Carbon::now()->addDays(30),
                'iam_account_id' => $quote->iam_account_id,
                'iam_user_id' => $quote->iam_user_id,
                'term_year' => Carbon::now()->year,
                'term_month' => Carbon::now()->month,
                'is_cancelled' => false,
                'note' => 'Generated from quote: ' . $quote->name . ' (' . ($quote->uuid ?? 'no-uuid') . ')',
            ];

            $invoice = InvoicesService::create($invoiceData);

            Log::info('Converting quote to invoice', [
                'quote_id' => $quote->id,
                'quote_uuid' => $quote->uuid ?? null,
                'invoice_id' => $invoice->id,
                'iam_account_id' => $quote->iam_account_id,
            ]);

            // Create invoice items from quote items
            $quoteItems = QuoteItems::where('crm_quote_id', $quote->id)->get();
            foreach ($quoteItems as $quoteItem) {
                $itemCurrencyId = self::resolveItemCurrency($quoteItem);

                $invoiceItemData = [
                    'accounting_invoice_id' => $invoice->id,
                    'object_type' => 'NextDeveloper\\Marketplace\\Database\\Models\\ProductCatalogs',
                    'object_id' => $quoteItem->marketplace_product_catalog_id,
                    'quantity' => $quoteItem->quantity,
                    'unit_price' => $quoteItem->unit_price * $quoteItem->quantity,
                    'common_currency_id' => $itemCurrencyId,
                    'iam_account_id' => $quote->iam_account_id,
                    'accounting_account_id' => $accountingAccount->id,
                    'details' => [
                        'quote_item_id' => $quoteItem->id,
                        'marketplace_product_id' => $quoteItem->marketplace_product_id,
                        'discount' => $quoteItem->discount ?? 0,
                        'source' => 'crm.quote',
                        'source_quote_id' => $quote->id,
                        'source_quote_uuid' => $quote->uuid ?? null,
                        'original_total_price' => $quoteItem->total_price ?? null,
                    ],
                ];

                InvoiceItemsService::create($invoiceItemData);
            }

            // Mark quote as converted and link invoice
            $quote->updateQuietly([
                'is_converted' => true,
                'accounting_invoice_id' => $invoice->id,
            ]);

            // Update invoice totals
            InvoiceHelper::updateInvoiceAmount($invoice);

            DB::commit();

            Events::fire('converted:NextDeveloper\CRM\Quotes', $quote);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error converting quote to invoice', [
                'quote_id' => $quote->id,
                'quote_uuid' => $quote->uuid ?? null,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        // Notify accounting admins (outside transaction)
        try {
            $admins = UserHelper::getUsersWithRole('accounting-admin');
            foreach ($admins as $admin) {
                (new Communicate($admin))->sendEnvelope(
                    new QuoteConvertedToInvoiceEnvelope(
                        $quote->name,
                        $invoice->uuid
                    )
                );
            }
        } catch (\Throwable $ex) {
            Log::error('Failed to notify accounting admins: ' . $ex->getMessage());
        }

        return $invoice;
    }

    private static function resolveItemCurrency($item): int
    {
        $catalogue = ProductCatalogs::withoutGlobalScopes()
            ->where('id', $item->marketplace_product_catalog_id)
            ->first();

        if (!$catalogue) {
            throw new \RuntimeException('Product catalog not found for quote item ID: ' . $item->id);
        }

        if (!$catalogue->common_currency_id) {
            throw new \RuntimeException('Product catalog (ID: ' . $catalogue->id . ') does not have a currency set.');
        }

        return $catalogue->common_currency_id;
    }

    private static function defaultCurrencyId(): int
    {
        return Currencies::withoutGlobalScopes()
            ->where('code', 'USD')
            ->first()?->id;
    }

}
