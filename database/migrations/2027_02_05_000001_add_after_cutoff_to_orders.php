<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Course prévue aujourd'hui malgré l'heure limite (ou la journée fermée par le dispatch), sur décision
 * de l'administrateur ou du dispatch : marquée pour le dispatch au lieu d'être reportée au lendemain.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('after_cutoff')->default(false)->after('first_delivery_date');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('after_cutoff');
        });
    }
};
