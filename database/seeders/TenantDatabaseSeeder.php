<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\Permissions;
use Modules\Finance\Support\ChartOfAccounts;

/**
 * Baseline data for every new workspace. Idempotent: safe to run again after upgrades.
 */
class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Permissions::sync();
        ChartOfAccounts::install();

        $now = now();

        foreach ([
            ['Piece', 'pc', false], ['Kilogram', 'kg', true], ['Gram', 'g', true], ['Litre', 'l', true],
            ['Millilitre', 'ml', true], ['Metre', 'm', true], ['Box', 'box', false], ['Carton', 'ctn', false],
            ['Packet', 'pkt', false], ['Dozen', 'doz', false], ['Bag', 'bag', false], ['Hour', 'hr', true],
        ] as [$name, $short, $decimal]) {
            DB::table('units')->insertOrIgnore([
                'name' => $name, 'short_name' => $short, 'allow_decimal' => $decimal,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        if (! DB::table('locations')->exists()) {
            DB::table('locations')->insert([
                'name' => 'Main Branch', 'code' => 'MAIN', 'type' => 'branch', 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Module seeders (leave types, etc.) register themselves here.
        foreach (config('vecna.tenant_seeders', []) as $seeder) {
            if (class_exists($seeder)) {
                $this->call($seeder);
            }
        }
    }
}
