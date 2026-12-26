<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_products', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            // Category and manufacturer part number. Null when the title has none, so
            // the product then stays on its own instead of being merged by guesswork.
            $table->string('match_key', 120)->nullable()->unique();
            $table->string('title');
            // The title in lower case without accents, for search.
            $table->text('search_text');
            $table->string('category', 40);
            $table->string('brand', 80)->nullable();
            $table->string('ean', 20)->nullable()->index();
            $table->text('image_url')->nullable();
            $table->json('specs')->nullable();
            // Aggregates of the current offers, rebuilt after every price check.
            $table->decimal('best_price', 12, 2)->nullable();
            $table->decimal('highest_price', 12, 2)->nullable();
            $table->string('best_store', 40)->nullable();
            $table->unsignedInteger('stores_count')->default(0);
            $table->decimal('median_price', 12, 2)->nullable();
            $table->decimal('lowest_price', 12, 2)->nullable();
            $table->unsignedInteger('history_days')->default(0);
            $table->decimal('drop_percent', 5, 1)->default(0);
            $table->unsignedBigInteger('views')->default(0);
            $table->timestamp('best_checked_at')->nullable();
            $table->timestamp('checked_at')->nullable()->index();
            $table->timestamps();
            $table->index(['category', 'best_price']);
            $table->index('drop_percent');
        });

        Schema::table('discovery_offers', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->constrained('catalog_products')->nullOnDelete();
            $table->string('store', 40)->nullable();
            $table->string('seller')->nullable();
            $table->text('image_url')->nullable();
            $table->decimal('card_price', 12, 2)->nullable();
            $table->string('installments', 80)->nullable();
        });

        Schema::create('price_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained('discovery_offers')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('catalog_products')->cascadeOnDelete();
            $table->string('type', 10);
            $table->decimal('old_price', 12, 2)->nullable();
            $table->decimal('new_price', 12, 2);
            $table->timestamp('created_at')->index();
        });

        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->boolean('alerts_enabled')->default(true);
            $table->unsignedTinyInteger('min_drop_percent')->default(20);
            // A drop alerts only after a second check still sees it.
            $table->decimal('candidate_price', 12, 2)->nullable();
            $table->timestamp('candidate_since')->nullable();
            $table->decimal('last_alert_price', 12, 2)->nullable();
            $table->timestamp('last_alerted_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('price_events');
        Schema::table('discovery_offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn(['store', 'seller', 'image_url', 'card_price', 'installments']);
        });
        Schema::dropIfExists('catalog_products');
    }
};
