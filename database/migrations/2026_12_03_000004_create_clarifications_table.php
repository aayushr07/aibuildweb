<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clarifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('website_sources')->nullOnDelete();
            $table->string('type', 40)->index(); // disambiguation, conflict, blocked_source, missing_info
            $table->string('fact_key', 80)->nullable()->index();
            $table->string('question', 512);
            $table->text('context')->nullable();
            $table->json('options_json')->nullable();
            $table->string('status', 40)->default('pending')->index(); // pending, resolved, skipped
            $table->text('resolution_value')->nullable();
            $table->json('resolution_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clarifications');
    }
};
