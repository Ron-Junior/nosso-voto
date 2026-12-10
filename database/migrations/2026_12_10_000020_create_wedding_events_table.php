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
        Schema::create('wedding_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wedding_id')->constrained('weddings')->cascadeOnDelete();
            $table->foreignId('wedding_vendor_id')->nullable()->constrained('wedding_vendors')->nullOnDelete();
            $table->string('title');
            $table->string('event_type', 30)->default('reuniao');
            $table->date('event_date')->index();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('location')->nullable();
            $table->string('assigned_to', 30)->default('ambos');
            $table->string('status', 30)->default('agendado');
            $table->text('notes')->nullable();
            $table->string('created_by_side', 30)->default('couple');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['wedding_id', 'event_date'], 'wedding_events_wedding_date_idx');
            $table->index(['wedding_id', 'status'], 'wedding_events_wedding_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wedding_events');
    }
};
