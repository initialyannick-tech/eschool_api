<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('preinscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 40)->unique()->nullable();
            $table->foreignId('eleve_id')->constrained('eleves')->restrictOnDelete();
            $table->foreignId('annee_scolaire_id')->constrained('annees_scolaires')->restrictOnDelete();
            $table->foreignId('classe_souhaitee_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('niveau_souhaite_id')->nullable()->constrained('niveaux')->nullOnDelete();
            $table->string('etablissement_origine', 180)->nullable();
            $table->string('statut', 30)->default('preinscrite');
            $table->json('pieces')->nullable();
            $table->text('observation')->nullable();
            $table->text('motif_rejet')->nullable();
            $table->foreignId('inscription_id')->nullable()->constrained('inscriptions')->nullOnDelete();
            $table->foreignId('cree_par_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('verifie_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verifie_le')->nullable();
            $table->foreignId('decide_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decide_le')->nullable();
            $table->timestamps();

            $table->index(['annee_scolaire_id', 'statut']);
        });

        Schema::table('inscriptions', function (Blueprint $table): void {
            if (! Schema::hasColumn('inscriptions', 'numero')) {
                $table->string('numero', 40)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('inscriptions', 'type')) {
                $table->string('type', 20)->default('inscription')->after('statut');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preinscriptions');
        Schema::table('inscriptions', function (Blueprint $table): void {
            if (Schema::hasColumn('inscriptions', 'numero')) {
                $table->dropUnique(['numero']);
                $table->dropColumn('numero');
            }
            if (Schema::hasColumn('inscriptions', 'type')) {
                $table->dropColumn('type');
            }
        });
    }
};
