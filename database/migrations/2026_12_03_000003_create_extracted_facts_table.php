<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extracted_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('website_sources')->nullOnDelete();
            $table->string('fact_key', 80)->index();
            $table->string('fact_label', 120);
            $table->text('fact_value');
            $table->string('normalized_value', 512)->nullable()->index();
            $table->string('status', 40)->default('extracted')->index(); // extracted, verified, conflict, rejected, user_provided
            $table->decimal('confidence', 4, 2)->default(0.80);
            $table->json('metadata_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extracted_facts');
    }
};
