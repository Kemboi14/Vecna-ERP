<?php

namespace Modules\Core\Payments;

use InvalidArgumentException;

class BillingManager
{
    /**
     * @var array<string, BillingProvider>
     */
    protected array $providers = [];

    /**
     * @param  array<int, BillingProvider>  $providers
     */
    public function __construct(array $providers = [])
    {
        foreach ($providers as $provider) {
            $this->providers[$provider->providerKey()] = $provider;
        }
    }

    public function provider(string $key): BillingProvider
    {
        if (! isset($this->providers[$key])) {
            throw new InvalidArgumentException("Billing provider '{$key}' is not registered.");
        }

        return $this->providers[$key];
    }

    /**
     * @return array<string, BillingProvider>
     */
    public function all(): array
    {
        return $this->providers;
    }
}
