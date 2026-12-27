<?php

use App\Services\Comparator\HardwareClassifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_products', function (Blueprint $table) {
            // What versions of different makers have in common, such as "RTX 5060".
            $table->string('model', 80)->nullable();
            $table->string('model_slug', 90)->nullable();
            $table->index(['category', 'model_slug']);
        });

        $classifier = new HardwareClassifier;
        DB::table('catalog_products')->select(['id', 'slug', 'title', 'category', 'search_text'])->chunkById(500, function (Collection $products) use ($classifier): void {
            // One statement for each batch: the database is far from the server.
            DB::table('catalog_products')->upsert($products->map(function (object $product) use ($classifier): array {
                $model = $classifier->model($product->title, $product->category);

                return (array) $product + ['specs' => json_encode($classifier->specs($product->title, $product->category), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'model' => $model, 'model_slug' => $model === null ? null : Str::slug($model)];
            })->all(), ['id'], ['specs', 'model', 'model_slug']);
        });
    }

    public function down(): void
    {
        Schema::table('catalog_products', function (Blueprint $table) {
            $table->dropIndex(['category', 'model_slug']);
            $table->dropColumn(['model', 'model_slug']);
        });
    }
};
