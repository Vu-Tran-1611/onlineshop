<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Hoodie sizes were all entered as "M"
    private const HOODIE_SIZES = [
        'M: 35kg-45kg' => 'S: 35kg-45kg',
        'M: 46kg-55kg' => 'M: 46kg-55kg',
        'M: 56kg-65kg' => 'L: 56kg-65kg',
        'M: 66kg-75kg' => 'XL: 66kg-75kg',
    ];

    // iPhone 17 Pro color photos that are committed to Git (production pointed at uploads wiped by a deploy)
    private const IPHONE17_IMAGES = [
        'blue' => 'uploads/2026-04-28_1777402403_69f1022369a01_Blue.webp',
        'orange' => 'uploads/2026-04-28_1777402443_69f1024b446d7_orange.webp',
    ];

    public function up(): void
    {
        $this->renameHoodieSizes(self::HOODIE_SIZES);

        $iphone = DB::table('products')->where('slug', 'apple-iphone-17-pro-smartphone')->value('id');
        if ($iphone) {
            foreach (self::IPHONE17_IMAGES as $color => $image) {
                DB::table('product_image_galleries')
                    ->where('product_id', $iphone)
                    ->whereRaw('LOWER(name) = ?', [$color])
                    ->update(['image' => $image]);
            }
            // Use the same variant name everywhere
            DB::table('product_variants')->where('product_id', $iphone)->whereIn('name', ['Colors', 'colors'])->update(['name' => 'Color']);
            // The product page caches its image list for an hour
            Cache::forget("product_{$iphone}_all_images");
        }
    }

    public function down(): void
    {
        $this->renameHoodieSizes(array_flip(array_slice(self::HOODIE_SIZES, 0, 1, true) + array_slice(self::HOODIE_SIZES, 2, null, true)));
    }

    // Rename the hoodie's size options by their current names
    private function renameHoodieSizes(array $names): void
    {
        $hoodie = DB::table('products')->where('slug', 'under-armour-hoodie-with-cap')->value('id');
        $size = DB::table('product_variants')->where('product_id', $hoodie)->where('name', 'size')->value('id');
        if (!$size) {
            return;
        }

        foreach ($names as $from => $to) {
            DB::table('product_variant_items')->where('product_variant_id', $size)->where('name', $from)->update(['name' => $to]);
        }
    }
};
