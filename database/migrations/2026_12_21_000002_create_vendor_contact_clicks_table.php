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
        Schema::create('vendor_contact_clicks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('wedding_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20);
            $table->string('source', 20)->default('card');
            $table->string('category_context', 50)->nullable();
            $table->string('region_context', 80)->nullable();
            $table->string('visitor_hash', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['vendor_profile_id', 'created_at']);
            $table->index(['vendor_profile_id', 'channel', 'created_at']);
            $table->index(['vendor_profile_id', 'channel', 'visitor_hash', 'created_at'], 'vcc_dedupe_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendor_contact_clicks');
    }
};
