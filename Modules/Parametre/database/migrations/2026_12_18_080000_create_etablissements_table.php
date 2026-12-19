<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('etablissements', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 180);
            $table->string('sigle', 40)->nullable();
            $table->string('logo_chemin')->nullable();
            $table->string('adresse')->nullable();
            $table->string('ville', 120)->nullable();
            $table->string('pays', 120)->default('Gabon');
            $table->string('telephone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('site_web')->nullable();
            $table->string('directeur', 180)->nullable();
            $table->string('devise', 180)->nullable();
            $table->string('monnaie', 10)->default('FCFA');
            $table->string('statut', 30)->default('prive_reconnu');
            $table->text('informations_administratives')->nullable();
            $table->text('informations_contact')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('etablissements');
    }
};
