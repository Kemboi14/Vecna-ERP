# M-Pesa Integration Guide for Vecna ERP

## Overview

M-Pesa is the most widely used mobile money platform in Kenya (used by 90%+ of the population). Integration is **CRITICAL** for success in the Kenyan market.

## What You'll Need

### 1. Safaricom Daraja API Access
- Register at: https://developer.safaricom.co.ke/
- Complete KYC verification
- Obtain API credentials:
  - Consumer Key
  - Consumer Secret
  - Passkey (for STK Push)
  - Shortcode

### 2. Business Requirements
- Registered Kenyan business
- M-Pesa Paybill or Till Number
- Valid KRA PIN
- Business permit

## Integration Types Needed

### 1. STK Push (Lipa Na M-Pesa Online) - PRIORITY 1
**Use Case**: Customer makes payment for POS sale

**Flow**:
1. Customer completes POS transaction
2. System prompts for M-Pesa number
3. STK Push sent to customer's phone
4. Customer enters M-Pesa PIN
5. Payment confirmed instantly
6. Receipt generated

**Benefits**:
- No manual M-Pesa code entry
- Instant confirmation
- Better user experience

### 2. C2B (Customer to Business) - PRIORITY 2
**Use Case**: Customer pays manually via Paybill

**Flow**:
1. Customer pays to your Paybill/Till
2. M-Pesa sends callback to your system
3. System matches payment to invoice
4. Receipt auto-generated

**Benefits**:
- No customer app needed
- Works with any M-Pesa account
- Automatic reconciliation

### 3. B2C (Business to Customer) - PRIORITY 3
**Use Case**: Salary disbursements to employees

**Flow**:
1. Payroll processed
2. System sends B2C requests
3. Money sent to employee M-Pesa
4. Instant salary receipt

**Benefits**:
- No need for bank accounts
- Instant salary payments
- Lower transaction costs
- Preferred by employees

## Recommended Package

### Laravel M-Pesa Package
```bash
composer require smartmobilestudio/laravel-mpesa
```

**Features**:
- STK Push
- C2B Register URLs
- B2C payments
- Transaction status queries
- Built-in validation
- Laravel-friendly

## Implementation Plan

### Phase 1: Setup (Week 1-2)

#### Step 1: Get Credentials
1. Visit https://developer.safaricom.co.ke/
2. Create account
3. Create new app
4. Note down credentials

#### Step 2: Install Package
```bash
composer require smartmobilestudio/laravel-mpesa
php artisan vendor:publish --tag=mpesa-config
```

#### Step 3: Configure Environment
Add to `.env`:
```env
MPESA_ENV=sandbox  # Change to 'production' when ready
MPESA_CONSUMER_KEY=your_consumer_key
MPESA_CONSUMER_SECRET=your_consumer_secret
MPESA_PASSKEY=your_passkey
MPESA_SHORTCODE=your_shortcode
MPESA_INITIATOR_NAME=your_initiator_name
MPESA_INITIATOR_PASSWORD=your_initiator_password

# Callback URLs (update with your domain)
MPESA_STK_CALLBACK_URL=https://yourdomain.com/api/mpesa/stk-callback
MPESA_C2B_VALIDATION_URL=https://yourdomain.com/api/mpesa/validation
MPESA_C2B_CONFIRMATION_URL=https://yourdomain.com/api/mpesa/confirmation
MPESA_B2C_RESULT_URL=https://yourdomain.com/api/mpesa/b2c-result
MPESA_B2C_TIMEOUT_URL=https://yourdomain.com/api/mpesa/b2c-timeout
```

### Phase 2: STK Push Implementation (Week 2-3)

#### Create Migration for M-Pesa Transactions
```php
// database/migrations/xxxx_create_mpesa_transactions_table.php
Schema::create('mpesa_transactions', function (Blueprint $table) {
    $table->id();
    $table->string('merchant_request_id')->unique();
    $table->string('checkout_request_id')->unique();
    $table->string('transaction_type'); // STK, C2B, B2C
    $table->string('phone_number');
    $table->decimal('amount', 10, 2);
    $table->string('mpesa_receipt_number')->nullable();
    $table->string('transaction_date')->nullable();
    $table->string('status')->default('pending'); // pending, completed, failed
    $table->foreignId('sale_id')->nullable()->constrained('sales');
    $table->foreignId('employee_id')->nullable()->constrained('employees');
    $table->text('callback_data')->nullable();
    $table->text('error_message')->nullable();
    $table->timestamps();
    
    $table->index(['status', 'transaction_type']);
    $table->index('mpesa_receipt_number');
});
```

#### Create MpesaTransaction Model
```php
// modules/POS/Models/MpesaTransaction.php
namespace Modules\POS\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MpesaTransaction extends Model
{
    protected $fillable = [
        'merchant_request_id',
        'checkout_request_id',
        'transaction_type',
        'phone_number',
        'amount',
        'mpesa_receipt_number',
        'transaction_date',
        'status',
        'sale_id',
        'employee_id',
        'callback_data',
        'error_message',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'callback_data' => 'array',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
```

#### Create M-Pesa Service
```php
// modules/POS/Services/MpesaService.php
namespace Modules\POS\Services;

use SmartMobileStudio\Mpesa\Facades\STK;
use Modules\POS\Models\MpesaTransaction;
use Modules\POS\Models\Sale;

class MpesaService
{
    /**
     * Initiate STK Push for POS sale
     */
    public function initiateStkPush(Sale $sale, string $phoneNumber): array
    {
        // Format phone number (254XXXXXXXXX)
        $phone = $this->formatPhoneNumber($phoneNumber);
        
        // Initiate STK Push
        $response = STK::push(
            amount: $sale->total_amount,
            phone: $phone,
            reference: 'SALE-' . $sale->id,
            description: 'Payment for Sale #' . $sale->id
        );

        // Save transaction record
        $transaction = MpesaTransaction::create([
            'merchant_request_id' => $response['MerchantRequestID'],
            'checkout_request_id' => $response['CheckoutRequestID'],
            'transaction_type' => 'STK',
            'phone_number' => $phone,
            'amount' => $sale->total_amount,
            'sale_id' => $sale->id,
            'status' => 'pending',
        ]);

        return [
            'success' => true,
            'message' => 'Payment request sent. Check your phone.',
            'transaction' => $transaction,
        ];
    }

    /**
     * Handle STK Push callback
     */
    public function handleStkCallback(array $data): void
    {
        $checkoutRequestId = $data['Body']['stkCallback']['CheckoutRequestID'];
        $resultCode = $data['Body']['stkCallback']['ResultCode'];
        
        $transaction = MpesaTransaction::where('checkout_request_id', $checkoutRequestId)
            ->firstOrFail();

        if ($resultCode == 0) {
            // Payment successful
            $callbackMetadata = $data['Body']['stkCallback']['CallbackMetadata']['Item'];
            
            $transaction->update([
                'status' => 'completed',
                'mpesa_receipt_number' => $this->getMetadataValue($callbackMetadata, 'MpesaReceiptNumber'),
                'transaction_date' => $this->getMetadataValue($callbackMetadata, 'TransactionDate'),
                'callback_data' => $data,
            ]);

            // Update sale payment status
            if ($transaction->sale) {
                $transaction->sale->update([
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                ]);
                
                // Create sale payment record
                $transaction->sale->payments()->create([
                    'amount' => $transaction->amount,
                    'payment_method' => 'mpesa',
                    'reference_number' => $transaction->mpesa_receipt_number,
                    'payment_date' => now(),
                ]);
            }
        } else {
            // Payment failed
            $transaction->update([
                'status' => 'failed',
                'error_message' => $data['Body']['stkCallback']['ResultDesc'],
                'callback_data' => $data,
            ]);
        }
    }

    /**
     * Format phone number to Kenya format
     */
    protected function formatPhoneNumber(string $phone): string
    {
        // Remove spaces, dashes, plus
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Convert to 254 format
        if (substr($phone, 0, 1) === '0') {
            $phone = '254' . substr($phone, 1);
        } elseif (substr($phone, 0, 1) === '+') {
            $phone = substr($phone, 1);
        }
        
        return $phone;
    }

    /**
     * Get value from callback metadata
     */
    protected function getMetadataValue(array $metadata, string $key): ?string
    {
        foreach ($metadata as $item) {
            if ($item['Name'] === $key) {
                return $item['Value'] ?? null;
            }
        }
        return null;
    }
}
```

#### Create Controller for Callbacks
```php
// modules/POS/Http/Controllers/MpesaCallbackController.php
namespace Modules\POS\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Modules\POS\Services\MpesaService;

class MpesaCallbackController extends Controller
{
    public function __construct(
        protected MpesaService $mpesaService
    ) {}

    /**
     * Handle STK Push callback
     */
    public function stkCallback(Request $request): JsonResponse
    {
        try {
            $this->mpesaService->handleStkCallback($request->all());
            
            return response()->json([
                'ResultCode' => 0,
                'ResultDesc' => 'Success',
            ]);
        } catch (\Exception $e) {
            \Log::error('M-Pesa STK Callback Error: ' . $e->getMessage());
            
            return response()->json([
                'ResultCode' => 1,
                'ResultDesc' => 'Failed',
            ]);
        }
    }
}
```

#### Add Routes
```php
// routes/api.php
use Modules\POS\Http\Controllers\MpesaCallbackController;

Route::prefix('mpesa')->group(function () {
    Route::post('stk-callback', [MpesaCallbackController::class, 'stkCallback']);
    // Add other callback routes
});
```

### Phase 3: Add to POS UI (Week 3)

#### Update Sale Resource to Include M-Pesa
```php
// In Sale creation form, add M-Pesa payment option
Forms\Components\Select::make('payment_method')
    ->options([
        'cash' => 'Cash',
        'mpesa' => 'M-Pesa',
        'card' => 'Card',
        'bank' => 'Bank Transfer',
    ])
    ->reactive(),

Forms\Components\TextInput::make('mpesa_number')
    ->label('M-Pesa Number')
    ->tel()
    ->placeholder('0712345678')
    ->visible(fn ($get) => $get('payment_method') === 'mpesa')
    ->required(fn ($get) => $get('payment_method') === 'mpesa'),
```

## Testing Strategy

### Sandbox Testing
1. Use Safaricom sandbox credentials
2. Test phone number: 254708374149
3. Test all scenarios:
   - Successful payment
   - Failed payment (wrong PIN)
   - Timeout
   - Cancelled by user

### Production Checklist
- [ ] All callbacks working
- [ ] SSL certificate installed
- [ ] Callback URLs accessible from internet
- [ ] Error logging configured
- [ ] Transaction reconciliation tested
- [ ] Refund process tested

## Common Issues & Solutions

### Issue 1: "Request rejected"
**Cause**: Invalid credentials or IP not whitelisted
**Solution**: Check credentials, whitelist server IP in Daraja portal

### Issue 2: "Callback not received"
**Cause**: Callback URL not accessible
**Solution**: Ensure HTTPS, public URL, no firewall blocking

### Issue 3: "Invalid phone number"
**Cause**: Wrong format
**Solution**: Use 254XXXXXXXXX format (12 digits)

## Cost Structure

### Daraja API Costs (Approximate)
- **Registration**: FREE
- **STK Push**: ~KES 1-2 per transaction
- **C2B**: Standard M-Pesa rates apply
- **B2C**: ~KES 15-30 per transaction

### Development Costs
- **Integration Time**: 2-3 weeks
- **Initial Setup**: KES 50,000 (if outsourced)
- **Testing**: 1 week

## Security Best Practices

1. **Never expose credentials** - Use .env, never commit
2. **Validate callbacks** - Verify source is Safaricom
3. **Log everything** - All requests and responses
4. **Handle failures gracefully** - User-friendly error messages
5. **Reconcile daily** - Match transactions with M-Pesa statements

## Support Resources

- **Daraja Portal**: https://developer.safaricom.co.ke/
- **Documentation**: https://developer.safaricom.co.ke/Documentation
- **Support Email**: apisupport@safaricom.co.ke
- **Laravel Package**: https://github.com/smartmobilestudio/laravel-mpesa

## Next Steps

1. ✅ Read this guide
2. ⬜ Register on Daraja portal
3. ⬜ Get sandbox credentials
4. ⬜ Install laravel-mpesa package
5. ⬜ Create migration and model
6. ⬜ Implement STK Push
7. ⬜ Test in sandbox
8. ⬜ Move to production

---

**Priority**: CRITICAL for Kenya market
**Timeline**: 2-3 weeks for full implementation
**ROI**: Increased sales, better customer experience, lower payment costs
