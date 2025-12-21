<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KenyaTestDataSeeder extends Seeder
{
    public function run()
    {
        // Create customers
        $customers = [
            ['company_name' => 'Naivas Supermarket Ltd', 'email' => 'accounts@naivas.co.ke', 'phone' => '0712345678', 'address' => 'Westlands, Nairobi'],
            ['company_name' => 'Tuskys Retail Chain', 'email' => 'sales@tuskys.com', 'phone' => '0723456789', 'address' => 'Nakuru'],
            ['company_name' => 'Chandarana Foodplus', 'email' => 'info@chandarana.co.ke', 'phone' => '0734567890', 'address' => 'Lavington, Nairobi'],
            ['company_name' => 'Quickmart Supermarket', 'email' => 'orders@quickmart.co.ke', 'phone' => '0745678901', 'address' => 'Eldoret'],
            ['company_name' => 'Walk-In Customer', 'email' => 'walkin@store.local', 'phone' => '0700000000', 'address' => 'N/A'],
        ];

        foreach ($customers as $cust) {
            DB::table('customers')->insertOrIgnore([
                'company_name' => $cust['company_name'],
                'email' => $cust['email'],
                'phone' => $cust['phone'],
                'address' => $cust['address'],
                'is_active' => true,
                'loyalty_points' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Create suppliers
        $suppliers = [
            ['company_name' => 'Unga Group Ltd', 'email' => 'sales@unga.co.ke', 'phone' => '0722111222', 'address' => 'Industrial Area, Nairobi'],
            ['company_name' => 'Kenyan Farmers Cooperative', 'email' => 'info@kenfarmers.co.ke', 'phone' => '0733222333', 'address' => 'Nakuru'],
            ['company_name' => 'East African Breweries Ltd', 'email' => 'orders@eabl.co.ke', 'phone' => '0744333444', 'address' => 'Ruaraka, Nairobi'],
            ['company_name' => 'Mumias Sugar Company', 'email' => 'sales@mumias.co.ke', 'phone' => '0755444555', 'address' => 'Mumias, Western Kenya'],
        ];

        foreach ($suppliers as $supp) {
            DB::table('suppliers')->insertOrIgnore([
                'company_name' => $supp['company_name'],
                'email' => $supp['email'],
                'phone' => $supp['phone'],
                'address' => $supp['address'],
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->command->info('Kenya test data seeded successfully!');
    }
}
