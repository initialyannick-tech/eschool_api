<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('niveaux', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('libelle', 120);
            $table->unsignedSmallInteger('ordre')->default(1);
            $table->foreignId('cycle_id')->nullable()->constrained('cycles')->nullOnDelete();
            $table->string('palier_orientation', 20)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        if (! Schema::hasColumn('classes', 'niveau_id')) {
            Schema::table('classes', function (Blueprint $table): void {
                $table->foreignId('niveau_id')->nullable()->after('cycle_id')->constrained('niveaux')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('classes', 'niveau_id')) {
            Schema::table('classes', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('niveau_id');
            });
        }
        Schema::dropIfExists('niveaux');
    }
};
