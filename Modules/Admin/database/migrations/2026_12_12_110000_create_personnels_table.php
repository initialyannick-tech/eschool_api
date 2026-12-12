<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personnels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->string('matricule', 60)->nullable()->unique();
            $table->string('nom', 100);
            $table->string('prenom', 100);
            $table->string('email')->nullable();
            $table->string('telephone', 30)->nullable();
            $table->text('adresse')->nullable();
            $table->string('fonction', 120);
            $table->string('service', 120)->nullable();
            $table->string('statut', 30)->nullable();
            $table->string('specialite', 120)->nullable();
            $table->date('date_embauche')->nullable();
            $table->text('informations_contrat')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->index(['type', 'actif']);
        });

        $roleId = DB::table('roles')->where('code', 'enseignant')->value('id');
        if ($roleId) {
            $enseignants = DB::table('users')->where('role_id', $roleId)->get();
            foreach ($enseignants as $enseignant) {
                DB::table('personnels')->insert([
                    'utilisateur_id' => $enseignant->id,
                    'type' => 'enseignant',
                    'nom' => $enseignant->nom,
                    'prenom' => $enseignant->prenom,
                    'email' => $enseignant->email,
                    'fonction' => 'Enseignant',
                    'actif' => $enseignant->status === 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('personnels');
    }
};
