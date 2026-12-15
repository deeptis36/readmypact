<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SubscriptionMasterSeeder extends Seeder
{
    public function run(): void
    {
        $prices = [
            'pdf' => ['daily' => 10, 'monthly' => 100, 'yearly' => 1000],
            'image' => ['daily' => 200, 'monthly' => 2000, 'yearly' => 20000],
        ];

        $now = now();
        $plans = [];
        foreach ($prices as $type => $cycles) {
            foreach ($cycles as $cycle => $price) {
                $plans[] = [
                    'document_type' => $type,
                    'billing_cycle' => $cycle,
                    'price' => $price,
                    'currency' => 'INR',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('subscription_master')->upsert(
            $plans,
            ['document_type', 'billing_cycle'],
            ['price', 'currency', 'updated_at']
        );
    }
}
