<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Escrow\WorkflowRule;
use Illuminate\Database\Seeder;

class EscrowWorkflowSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            ['code' => 'INVITATION_EXPIRY', 'name' => 'Expire stale invitations', 'trigger_type' => 'INVITATION_EXPIRED', 'actions' => ['expire_transaction' => true], 'description' => 'Cancels invitations that were never accepted within the invitation window.'],
            ['code' => 'FUNDING_EXPIRY', 'name' => 'Expire unfunded transactions', 'trigger_type' => 'FUNDING_DEADLINE_PASSED', 'actions' => ['expire_or_hold' => true], 'description' => 'Expires unfunded transactions at the funding deadline; holds partially funded ones for review.'],
            ['code' => 'REVIEW_AUTO_RELEASE', 'name' => 'Auto release after review period', 'trigger_type' => 'REVIEW_PERIOD_EXPIRED', 'actions' => ['auto_release' => true], 'description' => 'Releases funds when the review period expires and the transaction opted in. Never runs during disputes, holds or risk reviews.'],
            ['code' => 'DEADLINE_REMINDER', 'name' => 'Deadline reminders', 'trigger_type' => 'DEADLINE_REMINDER', 'actions' => ['notify_parties' => true], 'description' => 'Notifies parties 24 hours before funding and delivery deadlines.'],
            ['code' => 'DISPUTE_RESPONSE_EXPIRY', 'name' => 'Escalate stale disputes', 'trigger_type' => 'DISPUTE_RESPONSE_DEADLINE', 'actions' => ['escalate_dispute' => true], 'description' => 'Escalates disputes when the response deadline passes.'],
        ];

        foreach ($rules as $rule) {
            WorkflowRule::query()->updateOrCreate(['code' => $rule['code']], $rule);
        }
    }
}
