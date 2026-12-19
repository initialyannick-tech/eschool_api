<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('echeances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained('factures')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('libelle', 120);
            $table->date('date_echeance');
            $table->unsignedBigInteger('montant');
            $table->timestamp('derniere_relance_le')->nullable();
            $table->timestamps();

            $table->index(['date_echeance']);
        });

        Schema::create('bourses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->string('libelle', 180);
            $table->text('description')->nullable();
            $table->string('type_avantage', 20)->default('montant');
            $table->unsignedBigInteger('valeur');
            $table->json('criteres')->nullable();
            $table->unsignedInteger('nombre_places')->nullable();
            $table->string('statut', 20)->default('ouverte');
            $table->foreignId('cree_par_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('bourse_beneficiaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bourse_id')->constrained('bourses')->cascadeOnDelete();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->decimal('moyenne_reference', 6, 2)->nullable();
            $table->text('critere_social')->nullable();
            $table->string('statut', 20)->default('propose');
            $table->unsignedBigInteger('montant_accorde')->nullable();
            $table->text('motif')->nullable();
            $table->foreignId('valide_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('valide_le')->nullable();
            $table->timestamps();

            $table->unique(['bourse_id', 'eleve_id']);
        });

        Schema::create('vacations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('matiere_id')->nullable()->constrained('matieres')->nullOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->string('periode', 7);
            $table->decimal('nombre_heures', 7, 2);
            $table->unsignedBigInteger('taux_horaire');
            $table->unsignedBigInteger('montant');
            $table->string('statut', 20)->default('saisie');
            $table->date('date_paiement')->nullable();
            $table->string('mode_paiement', 40)->nullable();
            $table->string('reference', 120)->nullable();
            $table->text('observation')->nullable();
            $table->foreignId('depense_id')->nullable()->constrained('depenses')->nullOnDelete();
            $table->foreignId('saisi_par_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('valide_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['personnel_id', 'periode']);
        });

        Schema::create('fiches_salaire', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_id')->constrained('personnels')->restrictOnDelete();
            $table->string('periode', 7);
            $table->unsignedBigInteger('salaire_base');
            $table->json('primes')->nullable();
            $table->json('retenues')->nullable();
            $table->unsignedBigInteger('total_primes')->default(0);
            $table->unsignedBigInteger('total_retenues')->default(0);
            $table->bigInteger('salaire_net');
            $table->string('statut', 20)->default('brouillon');
            $table->date('date_paiement')->nullable();
            $table->string('mode_paiement', 40)->nullable();
            $table->string('reference', 120)->nullable();
            $table->foreignId('depense_id')->nullable()->constrained('depenses')->nullOnDelete();
            $table->foreignId('cree_par_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('valide_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['personnel_id', 'periode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiches_salaire');
        Schema::dropIfExists('vacations');
        Schema::dropIfExists('bourse_beneficiaires');
        Schema::dropIfExists('bourses');
        Schema::dropIfExists('echeances');
    }
};
