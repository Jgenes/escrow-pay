<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('escrow_transactions')->cascadeOnDelete();
            // Unguessable token that grants read-only access to the public
            // contract summary. Never derived from anything user-visible.
            $table->string('token', 64)->unique();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamp('last_viewed_at')->nullable();
            $table->timestamps();

            $table->index(['transaction_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_shares');
    }
};
