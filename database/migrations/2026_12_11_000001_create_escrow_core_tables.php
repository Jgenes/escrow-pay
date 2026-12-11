<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('industry')->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('transaction_type')->default('SERVICE');
            $table->json('default_milestones')->nullable();
            $table->json('required_fields')->nullable();
            $table->json('config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('escrow_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('template_id')->nullable()->constrained('transaction_templates')->nullOnDelete();
            $table->string('industry')->index();
            $table->string('transaction_type')->default('SERVICE');
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('terms')->nullable();
            $table->decimal('amount', 24, 2);
            $table->decimal('funded_amount', 24, 2)->default(0);
            $table->decimal('released_amount', 24, 2)->default(0);
            $table->decimal('refunded_amount', 24, 2)->default(0);
            $table->decimal('fee_amount', 24, 2)->default(0);
            $table->string('currency', 3)->default('TZS');
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('DRAFT')->index();
            $table->string('previous_status', 32)->nullable();
            $table->string('release_condition')->default('BUYER_CONFIRMATION');
            $table->boolean('allow_partial_release')->default(true);
            $table->boolean('allow_partial_funding')->default(false);
            $table->boolean('allow_auto_release')->default(false);
            $table->json('distribution')->nullable();
            $table->timestamp('invitation_deadline_at')->nullable();
            $table->timestamp('funding_deadline_at')->nullable();
            $table->timestamp('delivery_deadline_at')->nullable();
            $table->timestamp('review_period_ends_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('funded_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('risk_level', 16)->default('LOW');
            $table->foreignId('on_hold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('on_hold_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('transaction_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('role', 32);
            $table->string('status', 32)->default('INVITED');
            $table->string('invitation_email')->nullable();
            $table->decimal('distribution_share', 8, 4)->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->unique(['escrow_transaction_id', 'user_id', 'role']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('transaction_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->json('content');
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('accepted_by_payer_at')->nullable();
            $table->timestamp('accepted_by_payee_at')->nullable();
            $table->timestamps();
            $table->unique(['escrow_transaction_id', 'version']);
        });

        Schema::create('transaction_amendments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->json('change_set');
            $table->string('reason');
            $table->string('status', 32)->default('PENDING');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transaction_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->string('type', 64)->index();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('description');
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['escrow_transaction_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_events');
        Schema::dropIfExists('transaction_amendments');
        Schema::dropIfExists('transaction_agreements');
        Schema::dropIfExists('transaction_parties');
        Schema::dropIfExists('escrow_transactions');
        Schema::dropIfExists('transaction_templates');
    }
};
