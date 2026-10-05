<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;
use Modules\Core\Payments\Daraja;
use Modules\Core\Services\TenantProvisioner;

/**
 * Self-service sign-up: creates a workspace on a free trial and signs the owner in.
 */
class RegisteredUserController extends Controller
{
    public function create(Request $request): View
    {
        $plans = SubscriptionPlan::query()->active()->ordered()->get();

        return view('auth.register', [
            'plans' => $plans,
            'selectedPlan' => $request->query('plan', $plans->firstWhere('is_featured', true)?->slug ?? $plans->first()?->slug),
        ]);
    }

    public function store(Request $request, TenantProvisioner $provisioner): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['required', 'string', 'max:20', function ($attribute, $value, $fail) {
                try {
                    Daraja::normalizePhone((string) $value);
                } catch (\Throwable) {
                    $fail('Enter a valid Kenyan mobile number, e.g. 0712 345 678.');
                }
            }],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'plan' => ['nullable', 'string', 'exists:central.subscription_plans,slug'],
            'industry' => ['nullable', 'string', 'max:100'],
            'terms' => ['accepted'],
        ], [
            'slug.regex' => 'Use lowercase letters, numbers and single dashes only.',
            'terms.accepted' => 'Please accept the terms to continue.',
        ]);

        $plan = SubscriptionPlan::query()->active()->where('slug', $data['plan'] ?? '')->first()
            ?? SubscriptionPlan::query()->active()->ordered()->first();

        try {
            $tenant = $provisioner->provision([
                'name' => $data['company_name'],
                'slug' => $data['slug'] ?? null,
                'owner_name' => $data['name'],
                'owner_email' => $data['email'],
                'owner_password' => $data['password'],
                'phone' => $data['phone'],
                'industry' => $data['industry'] ?? null,
                'plan_id' => $plan?->id,
                'status' => Tenant::STATUS_TRIALING,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['company_name' => 'We could not create your workspace right now. Please try again or contact support.']);
        }

        return redirect()->away(self::welcomeUrl($tenant, $data['email']));
    }

    /**
     * Single-use signed link that signs the owner into the new workspace (valid 10 minutes).
     */
    public static function welcomeUrl(Tenant $tenant, string $email): string
    {
        $userId = $tenant->run(fn () => User::query()->where('email', strtolower($email))->value('id'));

        URL::forceRootUrl(rtrim($tenant->url('/'), '/'));

        try {
            return URL::temporarySignedRoute('tenant.welcome', now()->addMinutes(10), [
                'user' => $userId,
                'nonce' => Str::random(32),
            ]);
        } finally {
            URL::forceRootUrl(null);
        }
    }
}
