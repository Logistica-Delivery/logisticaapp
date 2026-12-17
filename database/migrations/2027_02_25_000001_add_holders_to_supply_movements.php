<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Magasin, dotations : un mouvement garde l'autre emplacement d'une remise ou d'un retour (du magasin vers une
 * personne, ou l'inverse) et la panne sur laquelle une pièce a été utilisée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_movements', function (Blueprint $table) {
            $table->foreignId('counterpart_location_id')->nullable()->after('supply_location_id')->constrained('supply_locations')->nullOnDelete();
            $table->foreignId('repair_id')->nullable()->after('counterpart_location_id')->constrained()->nullOnDelete();
            $table->index(['supply_location_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('supply_movements', function (Blueprint $table) {
            $table->dropIndex(['supply_location_id', 'created_at']);
            $table->dropConstrainedForeignId('repair_id');
            $table->dropConstrainedForeignId('counterpart_location_id');
        });
    }
};
