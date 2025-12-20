<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegistrationRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Core\Models\SubscriptionPlan;
use Modules\Core\Models\Tenant;

class RegisteredUserController extends Controller
{
    /**
     * Display registration view.
     */
    public function create(Request $request)
    {
        try {
            $plans = SubscriptionPlan::where('is_active', true)->get();
            
            // Ensure subscription plans exist before allowing registration
            if ($plans->isEmpty()) {
                \Log::error('No active subscription plans found. Run: php artisan db:seed');
                abort(500, 'Service unavailable. No subscription plans are currently active. Please contact support or run database seeders.');
            }
            
            $selectedPlan = $request->get('plan');
            
            return view('auth.register', [
                'plans' => $plans,
                'selectedPlan' => $selectedPlan,
            ]);
        } catch (\Throwable $e) {
            \Log::error('Registration view error: ' . $e->getMessage());
            abort(500, 'Registration page error: ' . $e->getMessage());
        }
    }

    /**
     * Handle an incoming registration request.
     */
    public function store(RegistrationRequest $request)
    {
        try {
            DB::beginTransaction();

            // Create tenant
            $tenant = Tenant::create([
                'id' => Str::uuid(),
                'name' => $request->business_name,
                'plan_id' => $request->plan_id,
                'is_active' => true,
                'data' => [
                    'industry' => $request->industry,
                    'phone' => $request->phone,
                    'address' => $request->address ?? null,
                ],
            ]);

            // Create domain for tenant
            $subdomain = $this->generateSubdomain($request->business_name);
            $tenant->domains()->create([
                'domain' => $subdomain . '.vecna.test',
            ]);

            // Create user
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            // Assign user to tenant with admin role
            $user->tenants()->attach($tenant->id, ['role' => 'admin']);
            $user->assignRole('tenant-owner');

            // Initialize tenant database
            tenancy()->initialize($tenant);

            // Run tenant migrations
            artisan('tenants:migrate', [
                '--tenants' => $tenant->id,
            ]);

            // Seed tenant data
            artisan('tenants:seed', [
                '--tenants' => $tenant->id,
            ]);

            // End tenancy context
            tenancy()->end();

            DB::commit();

            event(new Registered($user));

            Auth::login($user);

                // Use current host and port for redirect
                $host = $request->getHost();
                $port = $request->getPort();
                $url = "http://{$host}" . ($port && $port != 80 && $port != 443 ? ":{$port}" : "") . "/dashboard";
                return redirect()->to($url)
                    ->with('success', 'Welcome to Vecna ERP! Your account has been created successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            
            return redirect()->back()
                ->withInput()
                ->with('error', 'Registration failed. Please try again. Error: ' . $e->getMessage());
        }
    }

    /**
     * Generate a unique subdomain from business name.
     */
    private function generateSubdomain($businessName)
    {
        $subdomain = Str::lower(Str::slug($businessName));
        $originalSubdomain = $subdomain;
        $counter = 1;

        // Ensure subdomain is unique
        while (DB::table('domains')->where('domain', $subdomain . '.vecna.test')->exists()) {
            $subdomain = $originalSubdomain . $counter;
            $counter++;
        }

        return $subdomain;
    }
}
