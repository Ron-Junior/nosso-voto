<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('vendor_fee_exemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_profile_id')
                ->constrained('vendor_profiles')
                ->cascadeOnDelete();
            $table->string('fee_type', 40);
            $table->timestamp('expires_at')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('granted_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('granted_at');
            $table->foreignId('revoked_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_profile_id', 'revoked_at', 'expires_at'], 'vendor_fee_exemptions_vendor_active_idx');
            $table->index(['fee_type', 'revoked_at', 'expires_at'], 'vendor_fee_exemptions_type_active_idx');
        });

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX vendor_fee_exemptions_active_unique
            ON vendor_fee_exemptions (vendor_profile_id, fee_type)
            WHERE revoked_at IS NULL
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS vendor_fee_exemptions_active_unique');
        Schema::dropIfExists('vendor_fee_exemptions');
    }
};
