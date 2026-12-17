<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Secteurs d'activité de l'annuaire (liste déroulante des fiches) ; vide = liste par défaut
        Schema::table('companies', function (Blueprint $table) {
            $table->json('destination_sectors')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('destination_sectors');
        });
    }
};
