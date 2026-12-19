<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('etablissements', function (Blueprint $table): void {
            $table->string('mode_seuil_paiement', 30)->default('aucun');
            $table->unsignedInteger('valeur_seuil_paiement')->default(0);
            $table->unsignedSmallInteger('expiration_session_minutes')->default(120);
        });

    }

    public function down(): void
    {
        Schema::table('etablissements', function (Blueprint $table): void {
            $table->dropColumn(['mode_seuil_paiement', 'valeur_seuil_paiement', 'expiration_session_minutes']);
        });
    }
};
