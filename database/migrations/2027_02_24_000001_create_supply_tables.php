<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Magasin (moyens généraux) : pièces et consommables de l'atelier, équipements remis aux livreurs (casques, sacs de
 * livraison, téléphones, tenues), outillage. Articles, emplacements (le magasin ; plus tard la dotation d'un
 * mécanicien ou d'un livreur), niveaux (cache recalculable) et journal immuable des mouvements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // part, consumable, equipment, device, tool, other
            $table->string('category', 20);
            $table->string('name', 120);
            $table->string('reference', 60)->nullable();
            $table->string('unit', 20)->default('pièce');
            // Prix d'achat moyen pondéré, mis à jour à chaque entrée chiffrée
            $table->unsignedInteger('unit_cost')->default(0);
            $table->unsignedInteger('low_stock_threshold')->nullable();
            $table->string('notes', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'category']);
        });

        Schema::create('supply_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // store : le magasin ; holder : la dotation d'une personne (mécanicien, livreur)
            $table->string('kind', 12)->default('store');
            $table->string('name', 80)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'kind']);
        });

        // Cache des quantités, recalculable depuis supply_movements
        Schema::create('supply_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supply_location_id')->constrained()->cascadeOnDelete();
            $table->integer('quantity')->default(0);
            $table->timestamps();

            $table->unique(['supply_item_id', 'supply_location_id']);
        });

        // Journal immuable des mouvements
        Schema::create('supply_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supply_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supply_location_id')->constrained()->cascadeOnDelete();
            // receipt | issue | adjustment | loss
            $table->string('type', 20);
            $table->integer('quantity_change');
            $table->integer('quantity_after');
            // Entrée : prix d'achat à l'unité, fournisseur, photo de la facture ; sortie : prix moyen du moment
            $table->unsignedInteger('unit_cost')->nullable();
            $table->string('supplier', 120)->nullable();
            $table->string('receipt_path')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['supply_item_id', 'created_at']);
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_movements');
        Schema::dropIfExists('supply_levels');
        Schema::dropIfExists('supply_locations');
        Schema::dropIfExists('supply_items');
    }
};
