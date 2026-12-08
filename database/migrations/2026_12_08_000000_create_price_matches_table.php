<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Store each price-match decision; an approved one sets the product's price for one order
    public function up(): void
    {
        Schema::create('price_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('store_price', 10, 2);
            $table->decimal('competitor_price', 10, 2);
            $table->decimal('approved_price', 10, 2)->nullable();
            $table->string('retailer');
            $table->string('retailer_url', 2048);
            $table->string('competitor_title');
            $table->string('competitor_condition')->nullable();
            $table->string('competitor_image_url', 2048)->nullable();
            $table->string('status', 20); // approved or refused
            $table->string('reason', 40);
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'product_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_matches');
    }
};
