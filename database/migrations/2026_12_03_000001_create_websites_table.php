<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('websites', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('business_name')->nullable();
            $table->string('city')->nullable();
            $table->string('category')->nullable();
            $table->text('user_notes')->nullable();
            $table->string('status', 40)->default('draft')->index();
            $table->json('theme_json')->nullable();
            $table->json('seo_json')->nullable();
            $table->text('ai_summary')->nullable();
            $table->json('published_snapshot_json')->nullable();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('websites');
    }
};
