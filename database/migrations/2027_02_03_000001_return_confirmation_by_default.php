<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Retours regroupés par client : la remise se fait toujours en une fois, confirmée par le client (QR code,
 * « retour » au WhatsApp de l'agence, application) ou remise de secours vérifiée par l'agence. La confirmation
 * devient la règle (réglage gardé). Les bons de retour restent possibles : leurs colis se remettent de la même façon.
 * Aucune colonne ajoutée ni retirée : la version précédente fonctionne avec cette base.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('companies')->update(['return_confirmation' => true]);

        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('return_confirmation')->default(true)->change();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('return_confirmation')->default(false)->change();
        });
    }
};
