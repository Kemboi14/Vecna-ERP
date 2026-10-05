<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    /**
     * Short, stable names stored in polymorphic columns (journal source/party, VAT register,
     * stock movement references). Never rename an alias once data exists.
     */
    public const MORPH_MAP = [
        'user' => \App\Models\User::class,
        'customer' => \Modules\CRM\Models\Customer::class,
        'supplier' => \Modules\CRM\Models\Supplier::class,
        'lead' => \Modules\CRM\Models\Lead::class,
        'product' => \Modules\Inventory\Models\Product::class,
        'stock_adjustment' => \Modules\Inventory\Models\StockAdjustment::class,
        'stock_transfer' => \Modules\Inventory\Models\StockTransfer::class,
        'journal_entry' => \Modules\Finance\Models\JournalEntry::class,
        'expense' => \Modules\Finance\Models\Expense::class,
        'mpesa_transaction' => \Modules\Finance\Models\MpesaTransaction::class,
        'pos_sale' => \Modules\POS\Models\Sale::class,
        'pos_shift' => \Modules\POS\Models\PosShift::class,
        'pos_refund' => \Modules\POS\Models\PosRefund::class,
        'quotation' => \Modules\Sales\Models\Quotation::class,
        'sales_order' => \Modules\Sales\Models\Order::class,
        'invoice' => \Modules\Sales\Models\Invoice::class,
        'credit_note' => \Modules\Sales\Models\CreditNote::class,
        'customer_payment' => \Modules\Sales\Models\Receipt::class,
        'purchase_order' => \Modules\Purchasing\Models\PurchaseOrder::class,
        'goods_received' => \Modules\Purchasing\Models\GoodsReceived::class,
        'bill' => \Modules\Purchasing\Models\Bill::class,
        'supplier_payment' => \Modules\Purchasing\Models\BillPayment::class,
        'employee' => \Modules\HR\Models\Employee::class,
        'payroll_run' => \Modules\HR\Models\PayrollRun::class,
        'leave_request' => \Modules\HR\Models\LeaveRequest::class,
        // Accounting extensions (Oct 2026)
        'accounting_period' => \Modules\Finance\Models\AccountingPeriod::class,
        'opening_balance' => \Modules\Finance\Models\OpeningBalance::class,
        'recurring_journal' => \Modules\Finance\Models\RecurringJournal::class,
        'bank_transfer' => \Modules\Finance\Models\BankTransfer::class,
        'tax_computation' => \Modules\Finance\Models\TaxComputation::class,
        'fixed_asset' => \Modules\Assets\Models\FixedAsset::class,
        'depreciation_run' => \Modules\Assets\Models\DepreciationRun::class,
        'asset_disposal' => \Modules\Assets\Models\AssetDisposal::class,
        'bad_debt_write_off' => \Modules\Sales\Models\BadDebtWriteOff::class,
        'credit_loss_provision' => \Modules\Sales\Models\CreditLossProvision::class,
        'customer_refund' => \Modules\Sales\Models\CustomerRefund::class,
        'debit_note' => \Modules\Purchasing\Models\DebitNote::class,
    ];

    public function boot(): void
    {
        Relation::morphMap(self::MORPH_MAP);

        // Catch mass-assignment mistakes (writing columns that are not fillable) during development and tests.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Gate::before(function ($user, $ability) {
            if (! tenancy()->initialized && $user instanceof User && $user->hasRole(User::SUPER_ADMIN)) {
                return true;
            }

            return null;
        });

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')) . '|' . $request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(5)->by($request->ip()));

        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            if (tenancy()->initialized && $event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }
}
