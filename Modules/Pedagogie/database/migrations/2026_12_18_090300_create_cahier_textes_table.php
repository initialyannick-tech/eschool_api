<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cahier_textes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('enseignant_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('emploi_du_temps_id')->nullable()->constrained('emplois_du_temps')->nullOnDelete();
            $table->date('date_seance');
            $table->time('heure_debut')->nullable();
            $table->time('heure_fin')->nullable();
            $table->string('chapitre', 180);
            $table->string('theme', 180)->nullable();
            $table->text('contenu');
            $table->text('objectifs')->nullable();
            $table->text('devoirs')->nullable();
            $table->date('date_remise_devoirs')->nullable();
            $table->text('exercices')->nullable();
            $table->text('observations')->nullable();
            $table->foreignId('vise_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('vise_le')->nullable();
            $table->text('commentaire_direction')->nullable();
            $table->timestamps();

            $table->index(['classe_id', 'matiere_id', 'date_seance']);
            $table->index(['enseignant_id', 'date_seance']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cahier_textes');
    }
};
