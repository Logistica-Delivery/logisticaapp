<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deux numéros WhatsApp reliés par QR code : celui des alertes des administrateurs (« alerts ») et
 * celui des messages ordinaires aux clients et destinataires (« messages »), chacun dans son conteneur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_qr_sessions', function (Blueprint $table) {
            $table->string('line', 16)->default('alerts');
        });

        Schema::table('whatsapp_qr_sessions', function (Blueprint $table) {
            $table->dropUnique(['company_id']);
            $table->unique(['company_id', 'line']);
        });
    }

    public function down(): void
    {
        DB::table('whatsapp_qr_sessions')->where('line', '!=', 'alerts')->delete();

        Schema::table('whatsapp_qr_sessions', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'line']);
            $table->unique(['company_id']);
        });

        Schema::table('whatsapp_qr_sessions', function (Blueprint $table) {
            $table->dropColumn('line');
        });
    }
};
