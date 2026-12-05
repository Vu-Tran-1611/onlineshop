<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Expected deliveries of products, one row per delivery
    public function up(): void
    {
        Schema::create('product_restocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->date('expected_date');
            // Units expected in this delivery
            $table->unsignedInteger('quantity');
            // scheduled, received or cancelled; only scheduled deliveries are shown to shoppers
            $table->string('status', 20)->default('scheduled');
            $table->timestamps();

            $table->index(['product_id', 'status', 'expected_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_restocks');
    }
};
