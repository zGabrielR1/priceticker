<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_posts', function (Blueprint $table) {
            $table->id();
            // The row without a product marks that the group was greeted.
            $table->foreignId('product_id')->nullable()->unique()->constrained('catalog_products')->cascadeOnDelete();
            $table->decimal('price', 12, 2)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->decimal('candidate_price', 12, 2)->nullable();
            $table->timestamp('candidate_since')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_posts');
    }
};
