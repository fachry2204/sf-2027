<?php

namespace App\Console\Commands;

use App\Models\File;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PurgePendingDeletesCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'storage:purge-pending-deletes {--yes : Actually delete the flagged files (default is dry-run)}';

    /**
     * The console command description.
     */
    protected $description = 'Physically delete local/FTP files whose filestorage row is flagged deletion_requested_at, then remove the row';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $rows = File::query()
            ->whereNotNull('deletion_requested_at')
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            $this->info(' No files are pending deletion.');

            return Command::SUCCESS;
        }

        $purging = (bool) $this->option('yes');
        $this->newLine();
        $this->warn(' '.($purging ? 'PURGE MODE' : 'DRY RUN').' — '.$rows->count().' file(s) flagged deletion_requested_at.');

        $released = 0;
        $blocked = 0;

        foreach ($rows as $file) {
            if (! $purging) {
                $this->line("   #{$file->id} local='".($file->identifier ?? '-')."' ftp='".($file->backup_identifier ?? '-')."'");

                continue;
            }

            try {
                if ($file->identifier && $file->disk === 'local') {
                    Storage::disk('local')->delete($file->identifier);
                }

                if ($file->backup_identifier) {
                    Storage::disk('ftp')->delete($file->backup_identifier);
                }
            } catch (\Throwable $e) {
                $blocked++;
                $this->warn("   #{$file->id} still unreachable ({$e->getMessage()}) — left for a later run.");
                Log::warning('PurgePendingDeletes: storage unreachable', [
                    'file_id' => $file->id,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            DB::table('filestorage')->where('id', $file->id)->delete();
            $released++;
        }

        $this->newLine();

        if (! $purging) {
            $this->comment(' Dry run — re-run with --yes to actually delete.');

            return Command::SUCCESS;
        }

        $this->info(" Purged {$released} file(s).");
        if ($blocked > 0) {
            $this->warn(" {$blocked} file(s) remain pending (storage unreachable) — re-run later.");
        }

        return Command::SUCCESS;
    }
}
