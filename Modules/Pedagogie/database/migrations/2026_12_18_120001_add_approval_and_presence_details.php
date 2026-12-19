<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes', function (Blueprint $table): void {
            $table->string('statut', 20)->default('en_attente')->index();
            $table->foreignId('valide_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('valide_le')->nullable();
        });
        DB::table('notes')->update([
            'statut' => 'valide',
            'valide_le' => DB::raw('created_at'),
        ]);

        Schema::table('presences', function (Blueprint $table): void {
            $table->time('heure')->nullable();
            $table->text('justification')->nullable();
            $table->text('observation')->nullable();
        });

        Schema::table('bulletins', function (Blueprint $table): void {
            $table->text('appreciation')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bulletins', function (Blueprint $table): void {
            $table->dropColumn('appreciation');
        });

        Schema::table('presences', function (Blueprint $table): void {
            $table->dropColumn(['heure', 'justification', 'observation']);
        });

        Schema::table('notes', function (Blueprint $table): void {
            $table->dropForeign(['valide_par_id']);
            $table->dropIndex(['statut']);
            $table->dropColumn(['statut', 'valide_par_id', 'valide_le']);
        });
    }
};
