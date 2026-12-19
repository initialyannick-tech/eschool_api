<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evenements_disciplinaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->nullable()->constrained('annees_scolaires')->nullOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->string('type', 30);
            $table->date('date_evenement');
            $table->string('titre', 180);
            $table->text('description')->nullable();
            $table->string('gravite', 20)->nullable();
            $table->string('sanction', 30)->nullable();
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            $table->dateTime('date_convocation')->nullable();
            $table->string('lieu', 180)->nullable();
            $table->text('decision')->nullable();
            $table->string('statut', 20)->default('ouvert');
            $table->boolean('parent_notifie')->default(false);
            $table->foreignId('signale_par_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('cloture_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cloture_le')->nullable();
            $table->timestamps();

            $table->index(['eleve_id', 'type', 'date_evenement']);
            $table->index(['annee_scolaire_id', 'classe_id', 'statut'], 'idx_ev_disc_annee_classe_statut');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('evenements_disciplinaires');
    }
};
