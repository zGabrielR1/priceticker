<?php

use App\Services\Comparator\HardwareClassifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Products keep the specs read when they were first seen, so they need the new
     * storage types and brand names once.
     */
    public function up(): void
    {
        $classifier = new HardwareClassifier;
        DB::table('catalog_products')->select(['id', 'title', 'category', 'brand', 'specs'])->chunkById(500, function (Collection $products) use ($classifier): void {
            foreach ($products as $product) {
                $specs = $classifier->specs($product->title, $product->category);
                $brand = $classifier->brand($product->title, $product->brand);
                if ($specs != json_decode((string) $product->specs, true) || $brand !== $product->brand) {
                    DB::table('catalog_products')->where('id', $product->id)->update([
                        'brand' => $brand, 'specs' => json_encode($specs, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    ]);
                }
            }
        });
    }

    /** The specs are derived from the title, so there is nothing to restore. */
    public function down(): void {}
};
