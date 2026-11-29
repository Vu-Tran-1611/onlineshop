<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Create the cart table and drop the old logout backup table
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Store sorted variant item ids, e.g. "12,30" ("" when the product has no variants)
            $table->string('variant_item_ids')->default('');
            $table->unsignedInteger('quantity');
            // Mark items ticked on the cart page for checkout
            $table->boolean('is_selected')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'product_id', 'variant_item_ids']);
        });

        Schema::dropIfExists('user_carts');
    }

    // Restore the old table and drop the cart table
    public function down(): void
    {
        Schema::dropIfExists('cart_items');

        Schema::create('user_carts', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id')->unique();
            $table->longText('cart_data');
            $table->timestamps();
        });
    }
};
