<?php

namespace Modules\HR\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Statutory leave types (Employment Act 2007) from config('kenya.leave').
 * Idempotent: only inserts codes that do not exist, so HR's edits are preserved.
 */
class LeaveTypeSeeder extends Seeder
{
    /** Per-code extras on top of config/kenya.php. */
    protected const EXTRAS = [
        'annual' => ['accrues_monthly' => true, 'allow_carry_forward' => true,
            'description' => 'Employment Act s.28: 21 working days per year of service, accruing at 1.75 days per completed month.'],
        'sick' => ['description' => 'Employment Act s.30: 7 days on full pay after two months of service, on a medical certificate.'],
        'sick_half' => ['description' => 'Employment Act s.30: a further 7 days on half pay.'],
        'maternity' => ['gender' => 'female', 'description' => 'Employment Act s.29: three months on full pay.'],
        'paternity' => ['gender' => 'male', 'description' => 'Employment Act s.29(8): two weeks on full pay.'],
        'pre_adoptive' => ['description' => 'Employment Act s.29A: one month on full pay.'],
        'compassionate' => ['description' => 'Company policy for bereavement.'],
        'unpaid' => ['description' => 'Leave without pay, by agreement.'],
    ];

    public function run(): void
    {
        if (! Schema::hasTable('leave_types')) {
            return;
        }

        $now = now();

        foreach ((array) config('kenya.leave', []) as $code => $definition) {
            if (DB::table('leave_types')->where('code', $code)->exists()) {
                continue;
            }

            $extras = self::EXTRAS[$code] ?? [];
            $days = (float) ($definition['days'] ?? 0);
            $accrues = (bool) ($extras['accrues_monthly'] ?? false);

            DB::table('leave_types')->insert([
                'code' => $code,
                'name' => $definition['name'] ?? ucfirst(str_replace('_', ' ', $code)),
                'days_per_year' => $days,
                'basis' => $definition['basis'] ?? 'working',
                'is_paid' => (bool) ($definition['paid'] ?? true),
                'accrues_monthly' => $accrues,
                'monthly_accrual' => $accrues ? round($days / 12, 2) : null,
                'allow_carry_forward' => (bool) ($extras['allow_carry_forward'] ?? false),
                'gender' => $extras['gender'] ?? null,
                'description' => $extras['description'] ?? null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
