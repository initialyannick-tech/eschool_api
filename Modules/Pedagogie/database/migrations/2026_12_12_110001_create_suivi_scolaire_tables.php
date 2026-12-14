<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('matieres', 'coefficient')) {
            Schema::table('matieres', function (Blueprint $table): void {
                $table->decimal('coefficient', 6, 2)->default(1)->after('description');
            });
        }

        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('cree_par_id')->constrained('users')->restrictOnDelete();
            $table->string('libelle', 160);
            $table->string('type', 40);
            $table->string('periode', 80);
            $table->date('date_evaluation');
            $table->decimal('bareme', 8, 2)->default(20);
            $table->decimal('coefficient', 6, 2)->default(1);
            $table->timestamps();

            $table->index(['classe_id', 'annee_scolaire_id', 'periode']);
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained('evaluations')->cascadeOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->decimal('valeur', 8, 2);
            $table->text('observation')->nullable();
            $table->foreignId('saisi_par_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['evaluation_id', 'eleve_id']);
            $table->index(['eleve_id', 'created_at']);
        });

        Schema::create('historique_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained('notes')->cascadeOnDelete();
            $table->decimal('valeur_ancienne', 8, 2);
            $table->decimal('valeur_nouvelle', 8, 2);
            $table->text('motif');
            $table->foreignId('modifie_par_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('emploi_du_temps_id')->constrained('emplois_du_temps')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('matiere_id')->constrained('matieres')->restrictOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->date('date');
            $table->string('statut', 30);
            $table->unsignedSmallInteger('minutes_retard')->nullable();
            $table->text('motif')->nullable();
            $table->foreignId('saisi_par_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['emploi_du_temps_id', 'eleve_id', 'date']);
            $table->index(['eleve_id', 'date', 'statut']);
            $table->index(['classe_id', 'annee_scolaire_id', 'date']);
        });

        Schema::create('bulletins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('classe_id')->constrained('classes')->restrictOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->string('periode', 80);
            $table->date('date_debut');
            $table->date('date_fin');
            $table->decimal('moyenne_generale', 6, 2)->nullable();
            $table->unsignedInteger('rang')->nullable();
            $table->string('decision', 40)->nullable();
            $table->json('donnees');
            $table->string('statut', 20)->default('brouillon');
            $table->foreignId('cree_par_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('valide_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('valide_le')->nullable();
            $table->timestamps();

            $table->unique(['annee_scolaire_id', 'eleve_id', 'periode']);
            $table->index(['classe_id', 'annee_scolaire_id', 'periode', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulletins');
        Schema::dropIfExists('presences');
        Schema::dropIfExists('historique_notes');
        Schema::dropIfExists('notes');
        Schema::dropIfExists('evaluations');

        if (Schema::hasColumn('matieres', 'coefficient')) {
            Schema::table('matieres', function (Blueprint $table): void {
                $table->dropColumn('coefficient');
            });
        }
    }
};
