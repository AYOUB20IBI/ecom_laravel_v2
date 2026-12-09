<?php

namespace App\Console\Commands;

use App\Jobs\RunScheduledImport;
use App\Models\ScheduledImport;
use App\Models\ScheduledImportRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Every minute (routes/console.php): queues the scheduled imports that are due. */
class RunDueScheduledImports extends Command
{
    protected $signature = 'imports:run-due';

    protected $description = 'Lance les tâches planifiées (SFTP, FTP, Google Drive) arrivées à échéance';

    /** Cache key read by the admin to warn when the scheduler is not running. */
    public const HEARTBEAT = 'scheduler:heartbeat';

    public function handle(): int
    {
        Cache::put(self::HEARTBEAT, now()->timestamp, now()->addDay());

        // A worker that died leaves runs « En cours »: close them after 2 hours.
        ScheduledImportRun::query()->where('status', 'running')->where('started_at', '<', now()->subHours(2))
            ->update(['status' => 'failed', 'message' => 'La tâche a été interrompue.', 'finished_at' => now()]);

        $count = 0;
        foreach (ScheduledImport::query()->due()->orderBy('next_run_at')->limit(100)->get() as $feed) {
            // Next slot first: a slow run never queues the same task twice.
            $feed->update(['next_run_at' => $feed->nextRunAfter(now())]);
            RunScheduledImport::dispatch($feed->id);
            $count++;
        }

        $this->info($count.' tâche(s) lancée(s).');

        return self::SUCCESS;
    }

    /** Has the scheduler run in the last 5 minutes? */
    public static function schedulerIsRunning(): bool
    {
        return (int) Cache::get(self::HEARTBEAT, 0) >= now()->subMinutes(5)->timestamp;
    }
}
