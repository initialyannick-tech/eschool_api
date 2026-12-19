<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table): void {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (Schema::hasTable('personal_access_tokens') && Schema::hasColumn('personal_access_tokens', 'expires_at')) {
            $expirationMinutes = (int) (DB::table('etablissements')->value('expiration_session_minutes') ?? 120);
            DB::table('personal_access_tokens')
                ->whereNull('expires_at')
                ->whereNotNull('created_at')
                ->orderBy('id')
                ->chunkById(500, function ($tokens) use ($expirationMinutes): void {
                    foreach ($tokens as $token) {
                        DB::table('personal_access_tokens')
                            ->where('id', $token->id)
                            ->update(['expires_at' => Carbon::parse($token->created_at)->addMinutes($expirationMinutes)]);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
    }
};
