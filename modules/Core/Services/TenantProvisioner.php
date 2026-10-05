<?php

namespace Modules\Core\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;
use Modules\Core\Models\TenantUser;
use Modules\Core\Support\Permissions;

/**
 * Creates a fully working workspace: tenant record, domain, database (migrated and
 * seeded by the TenantCreated pipeline), company profile and owner account.
 */
class TenantProvisioner
{
    public const RESERVED_SLUGS = [
        'www', 'admin', 'app', 'api', 'mail', 'smtp', 'ftp', 'static', 'assets', 'cdn',
        'billing', 'support', 'help', 'docs', 'status', 'vecna', 'dashboard', 'login', 'register',
    ];

    /**
     * @param array{
     *     name: string, owner_name: string, owner_email: string, owner_password: string,
     *     slug?: string|null, domain?: string|null, plan_id?: int|null, status?: string|null,
     *     phone?: string|null, industry?: string|null, kra_pin?: string|null, address?: string|null,
     * } $data
     */
    public function provision(array $data): Tenant
    {
        $slug = $this->resolveSlug($data['slug'] ?? null, $data['name']);
        $domain = strtolower($data['domain'] ?? ($slug . '.' . config('tenancy.tenant_domain_suffix')));

        if (\Stancl\Tenancy\Database\Models\Domain::query()->where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['domain' => "The domain {$domain} is already in use."]);
        }

        $planId = $data['plan_id'] ?? SubscriptionPlan::active()->ordered()->value('id');
        $status = $data['status'] ?? Tenant::STATUS_TRIALING;

        /** @var Tenant $tenant */
        $tenant = Tenant::create([
            'id' => $slug,
            'name' => $data['name'],
            'plan_id' => $planId,
            'is_active' => true,
            'subscription_status' => $status,
            'trial_ends_at' => $status === Tenant::STATUS_TRIALING ? now()->addDays((int) config('vecna.trial_days', 14)) : null,
            'industry' => $data['industry'] ?? null,
            'phone' => $data['phone'] ?? null,
        ]);

        try {
            $tenant->domains()->create(['domain' => $domain]);

            $tenant->run(function () use ($data) {
                $settings = app(Settings::class);
                $settings->flush();
                $settings->setMany(array_filter([
                    'company.name' => $data['name'],
                    'company.legal_name' => $data['name'],
                    'company.email' => strtolower($data['owner_email']),
                    'company.phone' => $data['phone'] ?? null,
                    'company.kra_pin' => isset($data['kra_pin']) ? strtoupper($data['kra_pin']) : null,
                    'company.address' => $data['address'] ?? null,
                ], fn ($value) => $value !== null));

                Permissions::sync();

                $owner = User::create([
                    'name' => $data['owner_name'],
                    'email' => strtolower($data['owner_email']),
                    'password' => Hash::make($data['owner_password']),
                    'email_verified_at' => now(),
                    'is_active' => true,
                ]);

                $owner->assignRole(Permissions::ROLE_OWNER);
            });

            TenantUser::record($tenant->id, $data['owner_email'], 'owner');
        } catch (\Throwable $e) {
            report($e);
            $tenant->delete();

            throw $e;
        }

        return $tenant->fresh(['domains']);
    }

    public function resolveSlug(?string $requested, string $name): string
    {
        $base = Str::slug($requested ?: $name);
        $base = trim(substr($base, 0, 40), '-') ?: 'workspace';

        if ($requested) {
            if (in_array($base, self::RESERVED_SLUGS, true)) {
                throw ValidationException::withMessages(['slug' => 'This workspace address is reserved.']);
            }

            if (Tenant::query()->whereKey($base)->exists()) {
                throw ValidationException::withMessages(['slug' => 'This workspace address is already taken.']);
            }

            return $base;
        }

        $slug = $base;
        $counter = 2;

        while (in_array($slug, self::RESERVED_SLUGS, true) || Tenant::query()->whereKey($slug)->exists()) {
            $slug = $base . '-' . $counter++;
        }

        return $slug;
    }
}
