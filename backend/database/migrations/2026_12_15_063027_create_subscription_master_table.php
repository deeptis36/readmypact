<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('subscription_master', function (Blueprint $table) {
            $table->id();
            $table->enum('document_type', ['pdf', 'image']);
            $table->enum('billing_cycle', ['daily', 'monthly', 'yearly']);
            $table->decimal('price', 10, 2);
            $table->char('currency', 3)->default('INR');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['document_type', 'billing_cycle']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_master');
    }
};
