<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PrunePrivateXrays extends Command
{
    protected $signature = 'xray:prune';

    protected $description = 'Delete private X-ray uploads older than the retention period';

    public function handle()
    {
        $disk = Storage::disk('private');
        $cutoff = now()->subHours((int) config('app.xray_retention_hours', 24))->timestamp;
        $deleted = 0;

        foreach ($disk->allFiles('xray-uploads') as $path) {
            if ($disk->lastModified($path) < $cutoff && $disk->delete($path)) {
                $deleted++;
            }
        }

        $this->info("Deleted {$deleted} expired X-ray file(s).");
        return self::SUCCESS;
    }
}
