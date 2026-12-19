<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orientation_campagnes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->string('palier', 20);
            $table->string('libelle', 180);
            $table->date('date_ouverture')->nullable();
            $table->date('date_cloture')->nullable();
            $table->json('filieres')->nullable();
            $table->unsignedTinyInteger('nombre_choix')->default(3);
            $table->text('description')->nullable();
            $table->string('statut', 20)->default('preparation');
            $table->foreignId('cree_par_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['annee_scolaire_id', 'palier']);
        });

        Schema::create('orientations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campagne_id')->constrained('orientation_campagnes')->cascadeOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->decimal('moyenne_annuelle', 6, 2)->nullable();
            $table->json('resultats')->nullable();
            $table->string('proposition', 180)->nullable();
            $table->string('avis_conseil', 30)->nullable();
            $table->text('motivation_conseil')->nullable();
            $table->string('avis_famille', 20)->nullable();
            $table->text('commentaire_famille')->nullable();
            $table->string('decision_finale', 180)->nullable();
            $table->foreignId('decide_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decide_le')->nullable();
            $table->string('statut', 20)->default('en_attente');
            $table->text('observations')->nullable();
            $table->timestamps();

            $table->unique(['campagne_id', 'eleve_id']);
        });

        Schema::create('orientation_choix', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orientation_id')->constrained('orientations')->cascadeOnDelete();
            $table->unsignedTinyInteger('rang');
            $table->string('filiere', 180);
            $table->string('parcours', 180)->nullable();
            $table->foreignId('saisi_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['orientation_id', 'rang']);
        });

        Schema::create('reorientations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('orientation_id')->nullable()->constrained('orientations')->nullOnDelete();
            $table->string('orientation_initiale', 180);
            $table->string('nouvelle_orientation', 180);
            $table->text('motif');
            $table->date('date_reorientation');
            $table->string('decision', 20)->default('en_attente');
            $table->foreignId('responsable_id')->constrained('users')->restrictOnDelete();
            $table->text('observations')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reorientations');
        Schema::dropIfExists('orientation_choix');
        Schema::dropIfExists('orientations');
        Schema::dropIfExists('orientation_campagnes');
    }
};
