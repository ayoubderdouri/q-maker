<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surveys', function (Blueprint $table) {
            $table->string('openai_conversation_id')->nullable()->after('single_use');
        });

        Schema::create('survey_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('data');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['survey_id', 'version']);
        });

        Schema::create('survey_ai_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->longText('content');
            $table->timestamps();
            $table->index(['survey_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_ai_messages');
        Schema::dropIfExists('survey_versions');

        Schema::table('surveys', function (Blueprint $table) {
            $table->dropColumn('openai_conversation_id');
        });
    }
};
