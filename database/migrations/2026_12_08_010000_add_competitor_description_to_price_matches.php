<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Keep a short description of the competitor's listing for its chat card
    public function up(): void
    {
        Schema::table('price_matches', function (Blueprint $table) {
            $table->string('competitor_description', 300)->nullable()->after('competitor_title');
        });
    }

    public function down(): void
    {
        Schema::table('price_matches', function (Blueprint $table) {
            $table->dropColumn('competitor_description');
        });
    }
};
