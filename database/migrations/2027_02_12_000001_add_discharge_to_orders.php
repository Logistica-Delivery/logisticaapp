<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bon de remise des décharges : décharges signées d'un client, rapportées ensemble par un livreur
        Schema::create('discharge_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('courier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 30)->unique();
            $table->string('status', 20)->default('open'); // open, handed, cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('handed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handed_at')->nullable();
            $table->string('received_by_name', 120)->nullable();
            $table->string('signature_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['courier_id', 'status']);
        });

        // Distribution, MAD : décharge fournie par le client au ramassage, signée par le destinataire, photographiée
        // par le livreur à la remise puis rendue au client (bon de remise des décharges)
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('requires_discharge')->default(false)->after('is_express');
            $table->string('discharge_note', 255)->nullable()->after('requires_discharge');
            $table->foreignId('discharge_slip_id')->nullable()->after('discharge_note')->constrained()->nullOnDelete();
            $table->timestamp('discharge_returned_at')->nullable()->after('discharge_slip_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discharge_slip_id');
            $table->dropColumn(['requires_discharge', 'discharge_note', 'discharge_returned_at']);
        });
        Schema::dropIfExists('discharge_slips');
    }
};
