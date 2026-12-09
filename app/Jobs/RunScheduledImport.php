<?php

namespace App\Jobs;

use App\Actions\Feeds\ApplyFeed;
use App\Models\ActivityLog;
use App\Models\ScheduledImport;
use App\Models\ScheduledImportRun;
use App\Models\User;
use App\Support\AdminNotifier;
use App\Support\Feeds\FeedException;
use App\Support\Feeds\FeedFetcher;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Throwable;

/** One run of a scheduled import: download the file, apply it, keep the result (queue). */
class RunScheduledImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $scheduledImportId, public string $trigger = 'schedule', public ?int $userId = null) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('scheduled-import-'.$this->scheduledImportId))->dontRelease()->expireAfter(1800)];
    }

    public function handle(FeedFetcher $fetcher, ApplyFeed $apply): void
    {
        $feed = ScheduledImport::find($this->scheduledImportId);
        if (! $feed) {
            return;
        }
        if ($this->userId && ($user = User::find($this->userId))) {
            Auth::setUser($user); // stock movements and logs know who started it
        }

        $run = $feed->runs()->create([
            'status' => 'running', 'trigger' => $this->trigger, 'started_at' => now(), 'user_id' => $this->userId,
        ]);

        $path = null;
        try {
            $path = $fetcher->fetch($feed);
            $result = AdminNotifier::muted(fn () => $apply->handle($feed, $path));
            $details = $result['details'];
            unset($result['details']);

            $run->update([...$result, 'details' => $details, 'status' => 'success', 'finished_at' => now()]);
            $feed->update(['last_run_at' => now(), 'last_status' => 'success', 'last_message' => self::summary($result)]);
            ActivityLog::record('scheduled_import.ran', $feed, [
                ...$result,
                'prices' => array_map(fn ($p) => $p['sku'].' : '.Money::format($p['from']).' → '.Money::format($p['to']), $details['prices']),
            ]);
        } catch (FeedException $e) {
            self::markFailed($feed, $run, $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            self::markFailed($feed, $run, 'Erreur inattendue pendant la mise à jour : le fichier est peut-être illisible.');
        } finally {
            if ($path) {
                File::delete($path);
            }
            $feed->runs()->skip(ScheduledImportRun::KEEP)->take(1000)->pluck('id')
                ->whenNotEmpty(fn ($ids) => ScheduledImportRun::query()->whereIn('id', $ids)->delete());
        }
    }

    /** Timeout or worker crash: the run does not stay « En cours ». */
    public function failed(?Throwable $e): void
    {
        $feed = ScheduledImport::find($this->scheduledImportId);
        $run = $feed?->runs()->where('status', 'running')->first();
        if ($feed && $run) {
            self::markFailed($feed, $run, 'La tâche a été interrompue (délai dépassé).');
        }
    }

    public static function summary(array $result): string
    {
        return $result['rows'].' ligne(s) · '.$result['updated'].' mise(s) à jour · '.$result['unchanged'].' inchangée(s)'
            .($result['not_found'] ? ' · '.$result['not_found'].' introuvable(s)' : '')
            .($result['invalid'] ? ' · '.$result['invalid'].' invalide(s)' : '');
    }

    private static function markFailed(ScheduledImport $feed, ScheduledImportRun $run, string $message): void
    {
        $run->update(['status' => 'failed', 'message' => $message, 'finished_at' => now()]);
        $feed->update(['last_run_at' => now(), 'last_status' => 'failed', 'last_message' => $message]);

        $url = route('admin.scheduled-imports.edit', $feed, false);
        AdminNotifier::send('products', ['kind' => 'feed', 'title' => 'Échec : '.$feed->name, 'body' => $message, 'url' => $url]);
        AdminNotifier::mail('staff_feed_failed', ['tache' => $feed->name, 'erreur' => $message], $url);
    }
}
