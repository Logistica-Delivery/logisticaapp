<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Numéros de course simples : une lettre par activité (E, D, M) et un compteur (E-000427).
 * Le lien de suivi public garde une clé aléatoire à part (tracking_token) ; les anciennes
 * courses (LV-XXXX-XXXX) n'en ont pas et restent suivies par leur code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('tracking_token', 20)->nullable()->unique();
        });

        Schema::create('order_number_counters', function (Blueprint $table) {
            $table->string('activity', 20)->primary();
            $table->unsignedBigInteger('last_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_number_counters');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['tracking_token']);
            $table->dropColumn('tracking_token');
        });
    }
};
