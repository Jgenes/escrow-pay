<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_providers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('driver', 32)->default('sandbox');
            $table->json('capabilities')->nullable();
            $table->json('config')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->nullable()->constrained('escrow_transactions')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('provider_code')->index();
            $table->string('provider_reference')->nullable()->index();
            $table->string('idempotency_key')->unique();
            $table->decimal('amount', 24, 2);
            $table->string('currency', 3)->default('TZS');
            $table->string('status', 24)->default('INITIATED')->index();
            $table->json('initiation_payload')->nullable();
            $table->json('verification_payload')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transaction_fundings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('payment_attempt_id')->nullable()->constrained('payment_attempts')->nullOnDelete();
            $table->foreignId('funded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 24, 2);
            $table->string('currency', 3)->default('TZS');
            $table->string('source', 32)->default('PROVIDER');
            $table->string('status', 24)->default('PENDING')->index();
            $table->string('idempotency_key')->unique();
            $table->string('provider_reference')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('provider_code')->index();
            $table->string('event_id')->index();
            $table->string('signature')->nullable();
            $table->json('payload');
            $table->string('status', 24)->default('RECEIVED')->index();
            $table->text('error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['provider_code', 'event_id']);
        });

        Schema::create('escrow_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('transaction_milestone_id')->nullable()->constrained('transaction_milestones')->nullOnDelete();
            $table->foreignId('payee_user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 24, 2);
            $table->decimal('fee_amount', 24, 2)->default(0);
            $table->string('currency', 3)->default('TZS');
            $table->string('status', 24)->default('PENDING')->index();
            $table->string('idempotency_key')->unique();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->unsignedInteger('dual_approval_state')->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('escrow_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('payer_user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('amount', 24, 2);
            $table->string('currency', 3)->default('TZS');
            $table->string('status', 24)->default('PENDING')->index();
            $table->string('idempotency_key')->unique();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transaction_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('escrow_release_id')->nullable()->constrained('escrow_releases')->nullOnDelete();
            $table->string('type', 32)->default('PLATFORM');
            $table->unsignedInteger('basis_points')->default(0);
            $table->decimal('amount', 24, 2);
            $table->string('currency', 3)->default('TZS');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_fees');
        Schema::dropIfExists('escrow_refunds');
        Schema::dropIfExists('escrow_releases');
        Schema::dropIfExists('payment_webhooks');
        Schema::dropIfExists('transaction_fundings');
        Schema::dropIfExists('payment_attempts');
        Schema::dropIfExists('payment_providers');
    }
};
