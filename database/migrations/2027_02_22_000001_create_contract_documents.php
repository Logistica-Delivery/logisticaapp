<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Papiers d'un contrat créé dans l'application : contrat signé, avenant, bon de commande, résiliation… pour un
 * contrat de distribution ou de MAD, un contrat de stockage ou une location de véhicule. Plusieurs par contrat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // billing_plan (distribution, MAD), storage, lease
            $table->string('contract_type', 20);
            $table->unsignedBigInteger('contract_id');
            // signed, amendment, order, termination, other
            $table->string('kind', 20)->default('signed');
            $table->string('label', 80)->nullable();
            $table->date('signed_on')->nullable();
            // Montré au client dans son espace (contrats de distribution, de MAD et de stockage)
            $table->boolean('client_visible')->default(true);
            $table->string('file_path');
            $table->string('file_mime', 100)->nullable();
            $table->string('original_path')->nullable();
            $table->json('file_meta')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['contract_type', 'contract_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_documents');
    }
};
