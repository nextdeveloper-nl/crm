<?php

namespace NextDeveloper\CRM\Jobs\Quotes;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Commons\Helpers\ExchangeRateHelper;
use NextDeveloper\Commons\Services\CurrenciesService;
use NextDeveloper\CRM\Database\Models\QuoteItems;
use NextDeveloper\CRM\Database\Models\Quotes;
use NextDeveloper\CRM\Services\OpportunitiesService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;
use NextDeveloper\Marketplace\Database\Models\ProductCatalogsPerspective;
use NextDeveloper\Marketplace\Database\Models\ProductsPerspective;

/**
 * This Job, recalculates quote totals based on its items.
 */
class RecalculateQuote Implements ShouldQueue
{

    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var Quotes
     */
    private $model;

    /**
     * @var bool
     */
    private $syncEmptyTotal;

    /**
     * This Job takes a quote object and recalculates its totals based on its items.
     *
     * @param Quotes $quote
     * @param bool $syncEmptyTotal Also write a 0 total to the opportunity. Set after a line was removed, so removing
     *                             the last product sets the opportunity value to 0 instead of leaving the old sum.
     */
    public function __construct(Quotes $quote, bool $syncEmptyTotal = false)
    {
        $this->model = $quote;
        $this->syncEmptyTotal = $syncEmptyTotal;
    }

    public function handle()
    {
        // The recalculation needs admin rights (prices, currencies, the whole quote), but QuoteItemsService also calls
        // this synchronously INSIDE the user's request. setAdminAsCurrentUser() was never reverted, so the rest of that
        // request ran as the system user of the platform account: wrong tenant for every lookup after it, and admin
        // rights for whatever followed. runAsAdmin() restores the caller afterwards.
        UserHelper::runAsAdmin(fn () => $this->recalculate());
    }

    private function recalculate()
    {
        //  Every line of the quote, whoever added it: the role scope of the admin identity can filter lines by their
        //  iam_user_id (seen with a system user whose role applies an owner filter), which made the total 0
        //  (leo4#1533). withoutGlobalScopes() also drops the soft-delete and 20-row limit scopes, hence the filter.
        $items = QuoteItems::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('crm_quote_id', $this->model->id)
            ->get();

        $detailedAmount = [];

        foreach ($items as $item) {

            $productCatalog = ProductCatalogsPerspective::withoutGlobalScope(AuthorizationScope::class)
                ->where('id', $item->marketplace_product_catalog_id)
                ->first();

            $product = ProductsPerspective::withoutGlobalScope(AuthorizationScope::class)
                ->where('id', $productCatalog->marketplace_product_id)
                ->first();

            $currency = CurrenciesService::getCurrecyByCode($product->currency_code);

            if(!$productCatalog) {
                $item->delete();
            }

            if (config('leo.debug.crm.quotes', false))
            {

                Log::info(__METHOD__ . '| Calculating item id: ' . $item->id);

                Log::info(__METHOD__ . '| Price of product is: ' . $productCatalog->price . $currency->code);

                //  Updating item
                Log::info(__METHOD__ . '| Product catalog price: ' . $productCatalog->price);
            }

            //  Trying to avoid unnecessary trigger of update events.
            if($item->unit_price != $productCatalog->price) {
                $item->update([
                    'unit_price'    =>  $productCatalog->price
                ]);
            }

            $item = $item->fresh();

            $discountMultiplier = 1 - ($item->discount / 100);

            if (config('leo.debug.crm.quotes', false))
            {
                Log::info(__METHOD__ . '| Discount multiplier is: ' . $discountMultiplier);
                Log::info(__METHOD__ . '| Unit price is: ' . $item->unit_price);
            }


            //  Calculation
            $price = [
                'avg_discount'  =>  1 - $discountMultiplier,
                'original_price'    =>  $item->unit_price * $item->quantity,
                'price' =>  $item->unit_price * $discountMultiplier * $item->quantity,
                'currency_code' =>  $currency->code
            ];

            //  Trying to avoid unnecessary trigger of update events.
            $item->update([
                'total_price'   =>  $price['price'],
            ]);

            if (config('leo.debug.crm.quotes', false)) {
                Log::info(__METHOD__ . '| Price is: ' . $price['price']);
            }

            //  If this is null, then we add and continue
            if(!$detailedAmount) {
                $detailedAmount = [ $currency->code => $price ];
                continue;
            }

            $detailedAmount[$currency->code]['original_price'] += $price['original_price'];
            $detailedAmount[$currency->code]['price'] += $price['price'];
            $detailedAmount[$currency->code]['avg_discount'] = round(1 - ($detailedAmount[$currency->code]['price'] / $detailedAmount[$currency->code]['original_price']), 2);

            if (config('leo.debug.crm.quotes', false)) {
                Log::info(__METHOD__ . '| Currency: ' . $currency->code . ' | ' . $detailedAmount[$currency->code]['price']);
            }

        }

        $this->model->update([
            'detailed_amount' => $detailedAmount,
            'approval_level'    =>  'draft'
        ]);

        //  Saving the quote value with the given company currency code
        $codes = array_keys($detailedAmount);

        $totalAmount = 0;

        $accountCurrency = CurrenciesService::getCurrencyOfAccount(
            account: UserHelper::getAccountById($this->model->iam_account_id)
        );

        foreach ($codes as $code) {
            $totalAmount += ExchangeRateHelper::convert(
                fromCurrencyCode: $code,
                toCurrencyCode: $accountCurrency->code,
                amount: $detailedAmount[$code]['price']
            );
        }

        $this->model->update([
            'total_amount'  =>  $totalAmount,
            'common_currency_id'    =>  $accountCurrency->id
        ]);

        //  Keeping the related opportunity's income in sync with the recalculated quote total.
        //  Do not overwrite the opportunity's income with an empty quote: a 0 total (no items yet) would wipe a
        //  value that was entered manually on the opportunity. After a line was removed the 0 is the real sum.
        //  Only the opportunity's latest quote drives its income (leo4#1395): its lines are the opportunity's
        //  products, and it is the quote the perspective and the pipeline cards show. Editing an older quote of the
        //  same opportunity no longer overwrites the value.
        //  The written income is the quote total converted to the account currency, stored on the quote above.
        //  syncIncomeFromQuote() is not subject to the "no hand-typed income with products" rule of
        //  OpportunitiesService::update (which since leo4#1533 also applies to system admins) and looks the
        //  opportunity up unscoped.
        OpportunitiesService::syncIncomeFromQuote($this->model, $this->syncEmptyTotal);
    }
}
