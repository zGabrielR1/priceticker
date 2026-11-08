<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_alert_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('watch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('offer_id')->constrained('discovery_offers')->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->timestamp('alerted_at');
            $table->unique(['watch_id', 'offer_id']);
        });
        Schema::table('alert_deliveries', function (Blueprint $table) {
            $table->text('offer_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('alert_deliveries', fn (Blueprint $table) => $table->dropColumn('offer_url'));
        Schema::dropIfExists('discovery_alert_states');
    }
};
