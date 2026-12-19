<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('niveau_id')->nullable()->constrained('niveaux')->nullOnDelete();
            $table->string('libelle', 180);
            $table->string('type', 40);
            $table->date('date_debut');
            $table->date('date_fin');
            $table->decimal('moyenne_admission', 5, 2)->default(10);
            $table->string('statut', 20)->default('planifie');
            $table->text('description')->nullable();
            $table->foreignId('cree_par_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('publie_le')->nullable();
            $table->timestamps();
        });

        Schema::create('examen_epreuves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examens')->cascadeOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->date('date_epreuve');
            $table->time('heure_debut');
            $table->time('heure_fin');
            $table->decimal('coefficient', 6, 2)->default(1);
            $table->decimal('bareme', 8, 2)->default(20);
            $table->timestamps();

            $table->unique(['examen_id', 'matiere_id']);
        });

        Schema::create('examen_surveillants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('epreuve_id')->constrained('examen_epreuves')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('salle_id')->nullable()->constrained('salles')->nullOnDelete();
            $table->timestamps();

            $table->unique(['epreuve_id', 'user_id']);
        });

        Schema::create('examen_candidats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examen_id')->constrained('examens')->cascadeOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('salle_id')->nullable()->constrained('salles')->nullOnDelete();
            $table->string('numero', 40)->nullable();
            $table->decimal('moyenne', 6, 2)->nullable();
            $table->unsignedInteger('rang')->nullable();
            $table->string('decision', 30)->nullable();
            $table->string('mention', 40)->nullable();
            $table->timestamps();

            $table->unique(['examen_id', 'eleve_id']);
        });

        Schema::create('examen_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('epreuve_id')->constrained('examen_epreuves')->cascadeOnDelete();
            $table->foreignId('candidat_id')->constrained('examen_candidats')->cascadeOnDelete();
            $table->decimal('note', 8, 2)->nullable();
            $table->boolean('absent')->default(false);
            $table->foreignId('saisi_par_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['epreuve_id', 'candidat_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examen_notes');
        Schema::dropIfExists('examen_candidats');
        Schema::dropIfExists('examen_surveillants');
        Schema::dropIfExists('examen_epreuves');
        Schema::dropIfExists('examens');
    }
};
