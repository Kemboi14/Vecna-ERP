<?php

namespace Modules\Finance\Services;

use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\Account;

/**
 * Resolves ledger accounts by system key (e.g. "vat_output") for automatic postings.
 */
class Ledger
{
    /** @var array<string, Account> */
    protected array $cache = [];

    public function account(string $systemKey): Account
    {
        if (isset($this->cache[$systemKey])) {
            return $this->cache[$systemKey];
        }

        $account = Account::query()->where('system_key', $systemKey)->first();

        if (! $account) {
            throw new AccountingException("Ledger account \"{$systemKey}\" is missing from the chart of accounts. Run the chart-of-accounts setup.");
        }

        return $this->cache[$systemKey] = $account;
    }

    /** Ledger account that receives money for a payment method (cash, mpesa, bank, card, cheque). */
    public function paymentAccount(string $method): Account
    {
        $key = config("vecna.payment_methods.{$method}.account");

        if (! $key) {
            throw new AccountingException("Unknown payment method \"{$method}\".");
        }

        return $this->account($key);
    }

    public function flush(): void
    {
        $this->cache = [];
    }
}
