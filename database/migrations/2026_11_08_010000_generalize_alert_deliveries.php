<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('alert_email_deliveries', 'alert_deliveries');
        Schema::table('alert_deliveries', function (Blueprint $table) {
            $table->string('channel')->default('mail')->index();
        });
    }

    public function down(): void
    {
        Schema::table('alert_deliveries', fn (Blueprint $table) => $table->dropColumn('channel'));
        Schema::rename('alert_deliveries', 'alert_email_deliveries');
    }
};
