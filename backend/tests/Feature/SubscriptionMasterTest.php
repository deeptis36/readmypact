<?php

namespace Tests\Feature;

use Database\Seeders\SubscriptionMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SubscriptionMasterTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seeding_creates_six_unique_inr_plans(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('subscription_master', 6);
        foreach ([
            ['pdf', 'daily', 10],
            ['pdf', 'monthly', 100],
            ['pdf', 'yearly', 1000],
            ['image', 'daily', 200],
            ['image', 'monthly', 2000],
            ['image', 'yearly', 20000],
        ] as [$type, $cycle, $price]) {
            $this->assertDatabaseHas('subscription_master', [
                'document_type' => $type,
                'billing_cycle' => $cycle,
                'price' => $price,
                'currency' => 'INR',
                'is_active' => true,
            ]);
        }
    }

    public function test_reseeding_corrects_prices_without_reactivating_a_disabled_plan(): void
    {
        $this->seed(SubscriptionMasterSeeder::class);
        $plan = DB::table('subscription_master')->where('document_type', 'image')->where('billing_cycle', 'monthly');
        $id = $plan->value('id');
        $plan->update(['is_active' => false, 'price' => 1]);

        $this->seed(SubscriptionMasterSeeder::class);

        $this->assertDatabaseHas('subscription_master', ['id' => $id, 'price' => 2000, 'is_active' => false]);
        $this->assertDatabaseCount('users', 0);
    }
}
