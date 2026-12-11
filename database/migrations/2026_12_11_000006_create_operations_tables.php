<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 24)->default('INDIVIDUAL');
            $table->string('status', 24)->default('PENDING')->index();
            $table->string('legal_name')->nullable();
            $table->string('document_type', 64)->nullable();
            $table->string('document_path')->nullable();
            $table->json('business_details')->nullable();
            $table->json('beneficial_owners')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('risk_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->nullable()->constrained('escrow_transactions')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('level', 16)->default('LOW')->index();
            $table->unsignedInteger('score')->default(0);
            $table->json('triggered_rules')->nullable();
            $table->string('status', 24)->default('CLEARED')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('trigger_type', 64)->index();
            $table->json('conditions')->nullable();
            $table->json('actions');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('workflow_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_rule_id')->constrained('workflow_rules')->cascadeOnDelete();
            $table->foreignId('escrow_transaction_id')->nullable()->constrained('escrow_transactions')->cascadeOnDelete();
            $table->string('status', 24)->default('SUCCESS')->index();
            $table->json('context')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('executed_at')->useCurrent();
            $table->index(['workflow_rule_id', 'executed_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 128)->index();
            $table->nullableMorphs('auditable');
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('base_currency', 3);
            $table->string('quote_currency', 3);
            $table->decimal('rate', 24, 8);
            $table->timestamp('effective_at');
            $table->timestamps();
            $table->index(['base_currency', 'quote_currency', 'effective_at']);
        });

        Schema::create('settlement_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_release_id')->nullable()->constrained('escrow_releases')->nullOnDelete();
            $table->string('provider_code');
            $table->string('external_reference')->nullable();
            $table->decimal('amount', 24, 2);
            $table->string('currency', 3)->default('TZS');
            $table->string('status', 24)->default('PENDING')->index();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('reconciliation_records', function (Blueprint $table) {
            $table->id();
            $table->string('provider_code');
            $table->string('external_reference')->nullable();
            $table->decimal('provider_amount', 24, 2);
            $table->decimal('internal_amount', 24, 2)->default(0);
            $table->string('currency', 3)->default('TZS');
            $table->string('status', 24)->default('MATCHED')->index();
            $table->json('details')->nullable();
            $table->timestamps();
        });

        Schema::create('api_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('token_hash', 64)->unique();
            $table->string('last_four', 4);
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('api_tokens');
        Schema::dropIfExists('reconciliation_records');
        Schema::dropIfExists('settlement_records');
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('workflow_executions');
        Schema::dropIfExists('workflow_rules');
        Schema::dropIfExists('risk_assessments');
        Schema::dropIfExists('verification_profiles');
    }
};
