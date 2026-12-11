<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Escrow\WorkflowEngine;
use Illuminate\Console\Command;

class ProcessEscrowWorkflows extends Command
{
    protected $signature = 'escrow:process-workflows';

    protected $description = 'Run escrow workflow rules: expirations, reminders, automatic releases and dispute escalations.';

    public function handle(WorkflowEngine $engine): int
    {
        $ran = $engine->processDue();

        $this->info(sprintf('Escrow workflows processed: %d action(s) executed.', $ran));

        return self::SUCCESS;
    }
}
