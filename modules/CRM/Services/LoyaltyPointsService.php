<?php

namespace Modules\CRM\Services;

use Modules\CRM\Models\Customer;
use Modules\CRM\Models\LoyaltyPointsTransaction;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class LoyaltyPointsService
{
    /**
     * Loyalty configuration - Kenyan standard: KES 100 = 1 point
     */
    const POINTS_PER_KES_100 = 1; // 1 point per KES 100 spent (Kenyan standard)
    const POINTS_EXPIRY_MONTHS = 12;

    /**
     * Tier thresholds based on lifetime points earned
     * Kenya Example: Bronze (0-99 pts = KES 0-9,900), Silver (100+ pts = KES 10K+), etc.
     */
    const TIER_THRESHOLDS = [
        'bronze' => 0,      // KES 0+ lifetime spending
        'silver' => 100,    // KES 10,000+ lifetime spending (100 points)
        'gold' => 500,      // KES 50,000+ lifetime spending (500 points)
        'platinum' => 1000, // KES 100,000+ lifetime spending (1000 points)
    ];

    /**
     * Tier benefits - automatic discount percentage
     * Kenyan supermarket style
     */
    const TIER_DISCOUNTS = [
        'bronze' => 0,
        'silver' => 2,    // 2% discount (common in Kenya)
        'gold' => 5,      // 5% discount
        'platinum' => 10, // 10% discount (VIP customers)
    ];

    /**
     * Check if customer is eligible for loyalty points
     */
    public function isEligible(Customer $customer): bool
    {
        return $customer->customer_category === 'retail' && $customer->status === 'active';
    }

    /**
     * Calculate points earned from a sale
     * Kenyan Standard: KES 100 spent = 1 point
     * Example: KES 550 spent = 5.5 points (rounded to 5 or 6 based on tenant settings)
     */
    public function calculatePointsEarned(float $saleAmount): float
    {
        return round($saleAmount / 100 * self::POINTS_PER_KES_100, 0); // Round to whole points
    }

    /**
     * Award points for a sale
     */
    public function awardPoints(Customer $customer, float $saleAmount, $saleId = null): ?LoyaltyPointsTransaction
    {
        if (!$this->isEligible($customer)) {
            return null;
        }

        $points = $this->calculatePointsEarned($saleAmount);
        
        return DB::transaction(function () use ($customer, $points, $saleAmount, $saleId) {
            // Update customer points
            $customer->loyalty_points += $points;
            $customer->lifetime_points += $points;
            $customer->last_points_earned_at = now();
            
            // Check and update tier
            $this->updateCustomerTier($customer);
            
            $customer->save();

            // Create transaction record
            $transaction = LoyaltyPointsTransaction::create([
                'customer_id' => $customer->id,
                'sale_id' => $saleId,
                'transaction_type' => 'earned',
                'points' => $points,
                'balance_after' => $customer->loyalty_points,
                'description' => "Points earned from purchase of KES " . number_format($saleAmount, 2),
                'sale_amount' => $saleAmount,
                'expiry_date' => now()->addMonths(self::POINTS_EXPIRY_MONTHS),
                'processed_by' => auth()->id(),
            ]);

            return $transaction;
        });
    }

    /**
     * Redeem points (convert to discount)
     */
    public function redeemPoints(Customer $customer, float $pointsToRedeem): ?LoyaltyPointsTransaction
    {
        if (!$this->isEligible($customer)) {
            throw new \Exception('Customer is not eligible for loyalty points');
        }

        if ($pointsToRedeem > $customer->loyalty_points) {
            throw new \Exception('Insufficient loyalty points. Available: ' . $customer->loyalty_points);
        }

        if ($pointsToRedeem <= 0) {
            throw new \Exception('Points to redeem must be greater than zero');
        }

        return DB::transaction(function () use ($customer, $pointsToRedeem) {
            // Deduct points
            $customer->loyalty_points -= $pointsToRedeem;
            $customer->save();

            // Create transaction record
            $transaction = LoyaltyPointsTransaction::create([
                'customer_id' => $customer->id,
                'transaction_type' => 'redeemed',
                'points' => -$pointsToRedeem,
                'balance_after' => $customer->loyalty_points,
                'description' => "Points redeemed for KES " . number_format($pointsToRedeem, 2) . " discount",
                'processed_by' => auth()->id(),
            ]);

            return $transaction;
        });
    }

    /**
     * Update customer tier based on lifetime points
     */
    public function updateCustomerTier(Customer $customer): void
    {
        $lifetimePoints = $customer->lifetime_points;
        $currentTier = $customer->loyalty_tier;
        $newTier = 'bronze';

        foreach (self::TIER_THRESHOLDS as $tier => $threshold) {
            if ($lifetimePoints >= $threshold) {
                $newTier = $tier;
            }
        }

        // Update tier if changed
        if ($newTier !== $currentTier) {
            $customer->loyalty_tier = $newTier;
            $customer->tier_discount_percentage = self::TIER_DISCOUNTS[$newTier];
            $customer->tier_achieved_at = now();
        }
    }

    /**
     * Get points value in KES
     * Kenyan Standard: 1 point = KES 1 discount value
     * (You spend KES 100 to earn 1 point, but 1 point = KES 1 discount)
     */
    public function getPointsValue(float $points): float
    {
        return $points; // 1 point = KES 1 discount (common in Kenya)
    }

    /**
     * Expire old points (run via scheduled job)
     */
    public function expireOldPoints(): int
    {
        $expiredTransactions = LoyaltyPointsTransaction::where('transaction_type', 'earned')
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<=', now())
            ->whereDoesntHave('expiredTransaction')
            ->get();

        $count = 0;

        foreach ($expiredTransactions as $transaction) {
            DB::transaction(function () use ($transaction, &$count) {
                $customer = $transaction->customer;
                $pointsToExpire = $transaction->points;

                // Only expire if customer still has these points
                if ($customer->loyalty_points >= $pointsToExpire) {
                    $customer->loyalty_points -= $pointsToExpire;
                    $customer->save();

                    // Create expiry transaction
                    LoyaltyPointsTransaction::create([
                        'customer_id' => $customer->id,
                        'transaction_type' => 'expired',
                        'points' => -$pointsToExpire,
                        'balance_after' => $customer->loyalty_points,
                        'description' => 'Points expired after ' . self::POINTS_EXPIRY_MONTHS . ' months',
                    ]);

                    $count++;
                }
            });
        }

        return $count;
    }

    /**
     * Get customer loyalty summary
     */
    public function getLoyaltySummary(Customer $customer): array
    {
        return [
            'eligible' => $this->isEligible($customer),
            'current_points' => $customer->loyalty_points,
            'lifetime_points' => $customer->lifetime_points,
            'points_value_kes' => $this->getPointsValue($customer->loyalty_points),
            'tier' => $customer->loyalty_tier ?? 'bronze',
            'tier_discount' => $customer->tier_discount_percentage ?? 0,
            'next_tier' => $this->getNextTier($customer),
            'points_to_next_tier' => $this->getPointsToNextTier($customer),
        ];
    }

    /**
     * Get next tier information
     */
    protected function getNextTier(Customer $customer): ?string
    {
        $currentTier = $customer->loyalty_tier ?? 'bronze';
        $tiers = ['bronze', 'silver', 'gold', 'platinum'];
        $currentIndex = array_search($currentTier, $tiers);
        
        return $currentIndex < count($tiers) - 1 ? $tiers[$currentIndex + 1] : null;
    }

    /**
     * Get points needed to reach next tier
     */
    protected function getPointsToNextTier(Customer $customer): ?float
    {
        $nextTier = $this->getNextTier($customer);
        
        if (!$nextTier) {
            return null; // Already at highest tier
        }

        $nextTierThreshold = self::TIER_THRESHOLDS[$nextTier];
        $pointsNeeded = $nextTierThreshold - $customer->lifetime_points;
        
        return max(0, $pointsNeeded);
    }

    /**
     * Award bonus points (for promotions, etc.)
     */
    public function awardBonusPoints(Customer $customer, float $points, string $reason): ?LoyaltyPointsTransaction
    {
        if (!$this->isEligible($customer)) {
            return null;
        }

        return DB::transaction(function () use ($customer, $points, $reason) {
            $customer->loyalty_points += $points;
            $customer->lifetime_points += $points;
            $customer->save();

            return LoyaltyPointsTransaction::create([
                'customer_id' => $customer->id,
                'transaction_type' => 'bonus',
                'points' => $points,
                'balance_after' => $customer->loyalty_points,
                'description' => $reason,
                'expiry_date' => now()->addMonths(self::POINTS_EXPIRY_MONTHS),
                'processed_by' => auth()->id(),
            ]);
        });
    }
}
