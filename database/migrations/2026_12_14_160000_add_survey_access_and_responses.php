<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surveys', function (Blueprint $table) {
            $table->string('access_mode')->default('public')->after('data');
            $table->boolean('is_published')->default(false)->after('access_mode');
            $table->boolean('single_use')->default(false)->after('is_published');
        });

        if (Schema::hasColumn('surveys', 'require_auth')) {
            DB::table('surveys')->where('require_auth', true)->update([
                'access_mode' => 'protected',
                'single_use' => true,
            ]);
        }

        Schema::create('survey_participants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->text('access_code');
            $table->string('access_code_hash', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->unique(['survey_id', 'email']);
        });

        Schema::create('survey_submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('survey_participant_id')
                ->nullable()
                ->constrained('survey_participants')
                ->nullOnDelete();
            $table->json('answers');
            $table->char('session_id_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['survey_id', 'session_id_hash']);
        });

        Schema::table('surveys', function (Blueprint $table) {
            $table->dropColumn('require_auth');
        });
    }

    public function down(): void
    {
        Schema::table('surveys', function (Blueprint $table) {
            $table->boolean('require_auth')->default(false);
        });

        DB::table('surveys')->where('access_mode', 'protected')->update(['require_auth' => true]);

        Schema::dropIfExists('survey_submissions');
        Schema::dropIfExists('survey_participants');

        Schema::table('surveys', function (Blueprint $table) {
            $table->dropColumn(['access_mode', 'is_published', 'single_use']);
        });
    }
};
