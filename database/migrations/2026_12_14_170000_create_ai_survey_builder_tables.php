<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('survey_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title')->default('Nouvelle conversation');
            $table->json('draft_data')->nullable();
            $table->unsignedBigInteger('draft_revision')->default(0);
            $table->longText('summary')->nullable();
            $table->uuid('summarized_through_message')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')
                ->constrained('ai_conversations')
                ->cascadeOnDelete();
            $table->string('role', 20);
            $table->longText('content');
            $table->json('operation')->nullable();
            $table->string('status', 20)->default('completed');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });

        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->foreign('summarized_through_message')
                ->references('id')
                ->on('ai_messages')
                ->nullOnDelete();
        });

        Schema::create('ai_conversation_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')
                ->constrained('ai_conversations')
                ->cascadeOnDelete();
            $table->foreignUuid('message_id')
                ->nullable()
                ->constrained('ai_messages')
                ->nullOnDelete();
            $table->string('original_name');
            $table->string('mime_type', 150);
            $table->unsignedBigInteger('size');
            $table->string('disk')->default('local');
            $table->string('path');
            $table->string('processing_status', 20)->default('pending');
            $table->longText('extracted_text')->nullable();
            $table->longText('summary')->nullable();
            $table->unsignedInteger('chunk_count')->default(0);
            $table->text('processing_error')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'processing_status']);
        });

        Schema::create('survey_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')
                ->constrained('ai_conversations')
                ->cascadeOnDelete();
            $table->foreignUuid('survey_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('message_id')
                ->nullable()
                ->constrained('ai_messages')
                ->nullOnDelete();
            $table->foreignUuid('created_by')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('version_number');
            $table->string('description');
            $table->json('data');
            $table->timestamps();

            $table->unique(['conversation_id', 'version_number']);
        });

        Schema::create('ai_token_usages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('conversation_id')
                ->constrained('ai_conversations')
                ->cascadeOnDelete();
            $table->foreignUuid('message_id')
                ->nullable()
                ->constrained('ai_messages')
                ->nullOnDelete();
            $table->string('request_type', 50);
            $table->string('model');
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cached_input_tokens')->default(0);
            $table->decimal('estimated_cost', 12, 8)->nullable();
            $table->string('status', 20);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['conversation_id', 'request_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_token_usages');
        Schema::dropIfExists('survey_versions');
        Schema::dropIfExists('ai_conversation_files');
        Schema::table('ai_conversations', function (Blueprint $table) {
            $table->dropForeign(['summarized_through_message']);
        });
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
