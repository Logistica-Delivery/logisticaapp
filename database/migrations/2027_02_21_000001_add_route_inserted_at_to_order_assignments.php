<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Itinéraire du livreur : mission placée toute seule dans un itinéraire déjà organisé (nouvelle mission insérée là où
 * elle rallonge le moins le trajet). Vide dès que le livreur réorganise ou change l'ordre à la main.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_assignments', fn (Blueprint $table) => $table->timestamp('route_inserted_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('order_assignments', fn (Blueprint $table) => $table->dropColumn('route_inserted_at'));
    }
};
