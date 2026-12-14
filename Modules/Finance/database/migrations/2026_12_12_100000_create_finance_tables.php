<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_frais', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 120)->unique();
            $table->text('description')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('tarifs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('type_frais_id')->constrained('types_frais')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('classe_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('cycle_id')->nullable()->constrained('cycles')->nullOnDelete();
            $table->foreignId('serie_id')->nullable()->constrained('series')->nullOnDelete();
            $table->unsignedBigInteger('montant');
            $table->boolean('actif')->default(true);
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            $table->timestamps();

            $table->index(['annee_scolaire_id', 'classe_id', 'actif']);
        });

        Schema::create('factures', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 40)->unique()->nullable();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('parents')->nullOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->date('date_facture');
            $table->date('date_echeance')->nullable();
            $table->unsignedBigInteger('montant_total')->default(0);
            $table->unsignedBigInteger('montant_paye')->default(0);
            $table->string('statut', 30)->default('impayee');
            $table->foreignId('cree_par_id')->constrained('users')->restrictOnDelete();
            $table->text('observation')->nullable();
            $table->timestamps();

            $table->index(['eleve_id', 'annee_scolaire_id', 'statut']);
        });

        Schema::create('facture_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facture_id')->constrained('factures')->cascadeOnDelete();
            $table->foreignId('tarif_id')->nullable()->constrained('tarifs')->nullOnDelete();
            $table->string('libelle', 180);
            $table->unsignedInteger('quantite')->default(1);
            $table->unsignedBigInteger('prix_unitaire');
            $table->unsignedBigInteger('montant');
            $table->timestamps();
        });

        Schema::create('paiements', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 40)->unique()->nullable();
            $table->foreignId('facture_id')->constrained('factures')->restrictOnDelete();
            $table->unsignedBigInteger('montant');
            $table->date('date_paiement');
            $table->string('mode_paiement', 40);
            $table->string('reference', 120)->nullable();
            $table->string('payeur', 180);
            $table->unsignedBigInteger('solde_apres');
            $table->foreignId('utilisateur_id')->constrained('users')->restrictOnDelete();
            $table->text('observation')->nullable();
            $table->string('statut', 20)->default('valide');
            $table->timestamps();

            $table->index(['facture_id', 'date_paiement', 'statut']);
        });

        Schema::create('categories_depenses', function (Blueprint $table) {
            $table->id();
            $table->string('libelle', 120)->unique();
            $table->text('description')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('depenses', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 40)->unique()->nullable();
            $table->foreignId('categorie_depense_id')->constrained('categories_depenses')->restrictOnDelete();
            $table->string('beneficiaire', 180);
            $table->unsignedBigInteger('montant');
            $table->date('date_depense');
            $table->string('mode_paiement', 40);
            $table->text('motif');
            $table->string('justificatif_chemin')->nullable();
            $table->string('justificatif_nom')->nullable();
            $table->foreignId('utilisateur_id')->constrained('users')->restrictOnDelete();
            $table->string('statut', 20)->default('valide');
            $table->timestamps();

            $table->index(['date_depense', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('depenses');
        Schema::dropIfExists('categories_depenses');
        Schema::dropIfExists('paiements');
        Schema::dropIfExists('facture_lignes');
        Schema::dropIfExists('factures');
        Schema::dropIfExists('tarifs');
        Schema::dropIfExists('types_frais');
    }
};
