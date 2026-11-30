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
        Schema::create('wedding_checklist_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wedding_id')->constrained('weddings')->cascadeOnDelete();
            $table->foreignId('wedding_vendor_id')->nullable()->constrained('wedding_vendors')->nullOnDelete();
            $table->string('task_type', 40)->default('geral');
            $table->string('title');
            $table->string('category', 50)->default('itens_grande_dia');
            $table->string('timeline_phase', 40)->default('1_mes');
            $table->boolean('is_essential')->default(true);
            $table->string('status', 30)->default('pendente');
            $table->unsignedInteger('quantity_needed')->default(1);
            $table->unsignedInteger('quantity_acquired')->default(0);
            $table->string('assigned_to', 30)->default('ambos');
            $table->date('due_date')->nullable();
            $table->text('notes')->nullable();
            $table->integer('display_order')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['wedding_id', 'timeline_phase', 'status'], 'checklist_wedding_phase_status_idx');
            $table->index(['wedding_id', 'is_essential', 'status'], 'checklist_wedding_essential_status_idx');
            $table->index(['wedding_vendor_id', 'task_type'], 'checklist_vendor_task_type_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wedding_checklist_items');
    }
};
