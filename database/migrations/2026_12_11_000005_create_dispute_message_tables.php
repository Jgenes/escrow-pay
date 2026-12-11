<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('opened_by')->constrained('users')->cascadeOnDelete();
            $table->string('reason_code', 64);
            $table->text('explanation');
            $table->string('status', 32)->default('OPEN')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution')->nullable();
            $table->json('resolution_split')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('response_deadline_at')->nullable();
            $table->timestamps();
        });

        Schema::create('dispute_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_dispute_id')->constrained('transaction_disputes')->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->cascadeOnDelete();
            $table->string('description')->nullable();
            $table->string('document_path');
            $table->string('document_name');
            $table->string('document_mime', 100);
            $table->unsignedBigInteger('document_size')->default(0);
            $table->timestamps();
        });

        Schema::create('transaction_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('transaction_messages')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['escrow_transaction_id', 'created_at']);
        });

        Schema::create('transaction_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('transaction_milestone_id')->nullable()->constrained('transaction_milestones')->nullOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->string('category', 32)->default('EVIDENCE');
            $table->string('document_path');
            $table->string('document_name');
            $table->string('document_mime', 100);
            $table->unsignedBigInteger('document_size')->default(0);
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_attachments');
        Schema::dropIfExists('transaction_messages');
        Schema::dropIfExists('dispute_evidence');
        Schema::dropIfExists('transaction_disputes');
    }
};
