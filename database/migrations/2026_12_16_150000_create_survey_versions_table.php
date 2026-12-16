<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survey_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('survey_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('data');
            $table->text('prompt')->nullable();
            $table->string('source_type', 30);
            $table->timestamps();

            $table->unique(['survey_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_versions');
    }
};
