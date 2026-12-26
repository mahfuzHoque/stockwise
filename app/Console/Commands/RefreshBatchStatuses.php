<?php

namespace App\Console\Commands;

use App\Models\Inventory\Batch;
use Illuminate\Console\Command;

class RefreshBatchStatuses extends Command
{
    protected $signature = 'batches:refresh-status';

    protected $description = 'Flag batches as near-expiry or expired based on their expiry dates';

    public function handle(): int
    {
        $changed = 0;

        Batch::query()
            ->whereNotNull('expiry_date')
            ->where('status', '!=', Batch::STATUS_QUARANTINED)
            ->chunkById(200, function ($batches) use (&$changed) {
                foreach ($batches as $batch) {
                    if ($batch->refreshStatus()) {
                        $changed++;
                    }
                }
            });

        $this->info("Batch statuses refreshed. {$changed} batch(es) changed.");

        return self::SUCCESS;
    }
}