<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->unsignedInteger('sequence')->default(1);
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('amount', 24, 2);
            $table->string('currency', 3)->default('TZS');
            $table->timestamp('due_date')->nullable();
            $table->text('acceptance_criteria')->nullable();
            $table->string('status', 32)->default('PENDING')->index();
            $table->decimal('released_amount', 24, 2)->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['escrow_transaction_id', 'sequence']);
        });

        Schema::create('milestone_deliverables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_milestone_id')->constrained('transaction_milestones')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_completed')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('milestone_deliverables');
        Schema::dropIfExists('transaction_milestones');
    }
};
