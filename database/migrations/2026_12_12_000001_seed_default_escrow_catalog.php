<?php

declare(strict_types=1);

use Database\Seeders\EscrowTemplateSeeder;
use Database\Seeders\EscrowWorkflowSeeder;
use Database\Seeders\PaymentProviderSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ensure the standard escrow catalog exists in every environment: industry
 * templates drive the dynamic creation wizard, workflow rules drive the
 * automation engine, and payment providers drive funding. Without them the
 * product cannot function. Each catalog is loaded only when its table is
 * empty, so data customized by operators is never overwritten. Running
 * `php artisan migrate` on an existing install heals a missing catalog.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('transaction_templates')->count() === 0) {
            (new EscrowTemplateSeeder())->run();
        }

        if (DB::table('workflow_rules')->count() === 0) {
            (new EscrowWorkflowSeeder())->run();
        }

        if (DB::table('payment_providers')->count() === 0) {
            (new PaymentProviderSeeder())->run();
        }
    }

    public function down(): void
    {
        // Catalog data migration: intentionally not reversible. Rolling the
        // schema back must not delete reference data operators may rely on.
    }
};
