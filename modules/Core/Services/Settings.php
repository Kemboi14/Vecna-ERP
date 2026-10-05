<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\Crypt;
use Modules\Core\Models\Setting;

/**
 * Tenant settings with sensible defaults. Values are cached per request.
 *
 * Usage: app(Settings::class)->get('company.kra_pin')
 */
class Settings
{
    /** Keys whose values are encrypted at rest. */
    public const ENCRYPTED = [
        'mpesa.consumer_secret',
        'mpesa.passkey',
    ];

    public const DEFAULTS = [
        'company.name' => null,
        'company.legal_name' => null,
        'company.kra_pin' => null,
        'company.vat_registered' => true,
        'company.email' => null,
        'company.phone' => null,
        'company.address' => null,
        'company.city' => 'Nairobi',
        'company.country' => 'Kenya',
        'company.logo_path' => null,
        'company.website' => null,
        'company.bank_name' => null,
        'company.bank_branch' => null,
        'company.bank_account_name' => null,
        'company.bank_account_number' => null,
        'finance.currency' => 'KES',
        'finance.fiscal_year_start_month' => 1,
        'finance.books_locked_until' => null,
        'finance.prices_include_vat' => true,
        'sales.invoice_terms_days' => 30,
        'sales.invoice_footer' => 'Thank you for your business.',
        'sales.payment_instructions' => null,
        'sales.quotation_validity_days' => 30,
        'pos.allow_negative_stock' => false,
        'pos.receipt_footer' => 'Thank you for shopping with us!',
        'pos.max_discount_percent' => 10,
        'pos.mpesa_callback_token' => null,
        'inventory.allow_negative_stock' => false,
        'purchasing.approval_threshold' => null,
        'purchasing.receipt_tolerance_percent' => 0,
        'purchasing.payment_terms_days' => 30,
        'purchasing.order_terms' => null,
        'mpesa.environment' => 'sandbox',
        'mpesa.shortcode' => null,
        'mpesa.shortcode_type' => 'paybill',
        'mpesa.consumer_key' => null,
        'mpesa.consumer_secret' => null,
        'mpesa.passkey' => null,
        'mpesa.c2b_token' => null,
        'etims.enabled' => false,
        'etims.device_serial' => null,
        'payroll.pay_day' => 28,
        'hr.leave_carry_forward_max' => 5,
        'hr.leave_allow_advance' => false,
    ];

    /** @var array<string, mixed>|null */
    protected ?array $cache = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        if (array_key_exists($key, $all) && $all[$key] !== null) {
            return $all[$key];
        }

        return $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public function set(string $key, mixed $value): void
    {
        $encrypted = in_array($key, self::ENCRYPTED, true) && $value !== null && $value !== '';

        Setting::updateOrCreate(
            ['key' => $key],
            ['value' => ['v' => $encrypted ? Crypt::encryptString((string) $value) : $value], 'is_encrypted' => $encrypted],
        );

        $this->cache = null;
    }

    /** @param array<string, mixed> $values */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value);
        }
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $values = self::DEFAULTS;

        foreach (Setting::query()->get() as $row) {
            $value = $row->value['v'] ?? null;

            if ($row->is_encrypted && is_string($value)) {
                try {
                    $value = Crypt::decryptString($value);
                } catch (\Throwable) {
                    $value = null;
                }
            }

            $values[$row->key] = $value;
        }

        return $this->cache = $values;
    }

    public function flush(): void
    {
        $this->cache = null;
    }

    public function companyName(): string
    {
        return (string) ($this->get('company.name') ?: (tenant()?->name ?? config('app.name')));
    }

    public function booksLockedUntil(): ?string
    {
        return $this->get('finance.books_locked_until');
    }
}
