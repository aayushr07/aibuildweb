<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40)->index(); // web_search, google_business, social_link, website_url, pdf, price_list, photo, user_note
            $table->string('label');
            $table->string('url', 1024)->nullable();
            $table->string('file_path', 1024)->nullable();
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->string('status', 40)->default('pending')->index(); // pending, processed, blocked, error
            $table->string('blocked_reason')->nullable();
            $table->longText('raw_text')->nullable();
            $table->json('structured_data_json')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_sources');
    }
};
