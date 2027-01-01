<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clés de l'API de direction (application Logistica Direction) : à part des clés des clients, qui sont
 * toujours liées à un client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('direction_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('key_prefix', 8)->unique();
            $table->string('key_hash', 64);
            // Seule écriture possible : fixer les objectifs
            $table->boolean('can_write_objectives')->default(false);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('direction_keys');
    }
};
