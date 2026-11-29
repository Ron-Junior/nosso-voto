<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('vendor_portfolio_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained('vendor_profiles')->cascadeOnDelete();
            $table->string('source')->default('instagram');
            $table->string('instagram_media_id')->nullable();
            $table->string('media_type')->default('IMAGE');
            $table->text('media_url');
            $table->text('thumbnail_url')->nullable();
            $table->text('permalink')->nullable();
            $table->text('caption')->nullable();
            $table->integer('display_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['vendor_profile_id', 'instagram_media_id']);
            $table->index(['vendor_profile_id', 'is_visible', 'display_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_portfolio_items');
    }
};

