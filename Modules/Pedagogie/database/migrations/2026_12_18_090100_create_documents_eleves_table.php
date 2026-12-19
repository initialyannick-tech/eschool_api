<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents_eleves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained('eleves')->cascadeOnDelete();
            $table->foreignId('annee_scolaire_id')->nullable()->constrained('annees_scolaires')->nullOnDelete();
            $table->string('categorie', 40);
            $table->string('libelle', 180);
            $table->string('fichier_chemin');
            $table->string('fichier_nom');
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('taille')->default(0);
            $table->boolean('archive')->default(false);
            $table->timestamp('archive_le')->nullable();
            $table->foreignId('depose_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['eleve_id', 'categorie', 'archive']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents_eleves');
    }
};
