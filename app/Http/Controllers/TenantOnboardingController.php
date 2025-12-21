<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\SaasBillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TenantOnboardingController extends Controller
{
    protected $billingService;

    public function __construct(SaasBillingService $billingService)
    {
        $this->billingService = $billingService;
    }

    /**
     * Show the registration form
     */
    public function showRegistrationForm()
    {
        return view('onboarding.register', [
            'plans' => SaasBillingService::SUBSCRIPTION_PRICING,
            'features' => SaasBillingService::PLAN_FEATURES,
        ]);
    }

    /**
     * Handle registration submission
     */
    public function register(Request $request)
    {
        $validated = $request->validate([
            'business_name' => 'required|string|max:255',
            'business_type' => 'required|in:supermarket,pharmacy,veterinary,wholesale,retail_store,hardware,electronics,clothing,restaurant,other',
            'business_registration_number' => 'nullable|string|max:255',
            'kra_pin' => 'nullable|string|max:11',
            'owner_name' => 'required|string|max:255',
            'owner_email' => 'required|email|max:255|unique:users,email',
            'owner_phone' => 'required|string|max:20',
            'owner_password' => 'required|string|min:8|confirmed',
            'business_address' => 'nullable|string',
            'business_city' => 'nullable|string|max:255',
            'business_county' => 'nullable|string|max:255',
            'subscription_plan' => 'required|in:trial,bronze,silver,gold',
            'subscription_frequency' => 'required|in:monthly,quarterly,annually',
            'terms_accepted' => 'required|accepted',
        ]);

        try {
            DB::transaction(function () use ($validated, $request) {
                // Create tenant ID from business name
                $tenantId = Str::slug($validated['business_name']);
                
                // Ensure uniqueness
                $counter = 1;
                $originalId = $tenantId;
                while (Tenant::where('id', $tenantId)->exists()) {
                    $tenantId = $originalId . '-' . $counter;
                    $counter++;
                }

                // Create tenant
                $tenant = Tenant::create([
                    'id' => $tenantId,
                    'business_name' => $validated['business_name'],
                    'business_type' => $validated['business_type'],
                    'business_registration_number' => $validated['business_registration_number'],
                    'kra_pin' => $validated['kra_pin'],
                    'owner_name' => $validated['owner_name'],
                    'owner_email' => $validated['owner_email'],
                    'owner_phone' => $validated['owner_phone'],
                    'business_address' => $validated['business_address'],
                    'business_city' => $validated['business_city'],
                    'business_county' => $validated['business_county'],
                    'business_country' => 'Kenya',
                ]);

                // Subscribe tenant to selected plan
                $this->billingService->subscribeTenant(
                    $tenant,
                    $validated['subscription_plan'],
                    $validated['subscription_frequency']
                );

                // Store tenant ID in session for next step
                $request->session()->put('onboarding_tenant_id', $tenant->id);
            });

            return redirect()->route('onboarding.payment')
                ->with('success', 'Registration successful! Please complete payment to activate your account.');

        } catch (\Exception $e) {
            return back()
                ->withInput()
                ->withErrors(['error' => 'Registration failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Show payment page
     */
    public function showPaymentForm(Request $request)
    {
        $tenantId = $request->session()->get('onboarding_tenant_id');
        
        if (!$tenantId) {
            return redirect()->route('onboarding.register')
                ->withErrors(['error' => 'Session expired. Please register again.']);
        }

        $tenant = Tenant::find($tenantId);
        
        if (!$tenant) {
            return redirect()->route('onboarding.register')
                ->withErrors(['error' => 'Tenant not found.']);
        }

        // Get latest unpaid invoice
        $invoice = $tenant->saasInvoices()
            ->where('status', 'pending')
            ->latest()
            ->first();

        return view('onboarding.payment', [
            'tenant' => $tenant,
            'invoice' => $invoice,
        ]);
    }

    /**
     * Process payment
     */
    public function processPayment(Request $request)
    {
        $validated = $request->validate([
            'invoice_id' => 'required|exists:saas_invoices,id',
            'payment_method' => 'required|in:mpesa,card,bank_transfer',
            'phone_number' => 'required_if:payment_method,mpesa|string|max:20',
        ]);

        $invoice = \App\Models\SaasInvoice::findOrFail($validated['invoice_id']);

        try {
            if ($validated['payment_method'] === 'mpesa') {
                $mpesaService = app(\App\Services\MpesaService::class);
                $result = $mpesaService->payInvoice($invoice, $validated['phone_number']);

                if ($result['success']) {
                    return response()->json([
                        'success' => true,
                        'message' => 'Payment request sent to your phone. Please enter your M-Pesa PIN.',
                        'payment_id' => $result['payment_id'],
                    ]);
                } else {
                    return response()->json([
                        'success' => false,
                        'message' => $result['message'],
                    ], 400);
                }
            } else {
                // Handle other payment methods
                return response()->json([
                    'success' => false,
                    'message' => 'Payment method not yet implemented',
                ], 400);
            }

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Payment failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Complete onboarding
     */
    public function complete(Request $request)
    {
        $tenantId = $request->session()->get('onboarding_tenant_id');
        
        if (!$tenantId) {
            return redirect()->route('onboarding.register');
        }

        $tenant = Tenant::find($tenantId);

        // Clear session
        $request->session()->forget('onboarding_tenant_id');

        return view('onboarding.complete', [
            'tenant' => $tenant,
        ]);
    }
}
