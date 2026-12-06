<?php

namespace App\Console\Commands;

use App\Models\Forms\FormSubmissionDeletion;
use Illuminate\Console\Command;

class CleanSubmissionDeletions extends Command
{
    protected $signature = 'forms:submission-deletions-cleanup';

    protected $description = 'Forget submission deletions older than the configured number of days';

    public function handle(): int
    {
        $days = max(1, (int) config('opnform.submission_deletions.retention_days'));
        $deleted = FormSubmissionDeletion::where('deleted_at', '<', now()->subDays($days))->delete();
        $this->line($deleted . ' submission deletions forgotten');

        return Command::SUCCESS;
    }
}
