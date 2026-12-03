<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Track;
use App\Models\File;
use App\V2\Domains\Publishing\Models\Publishing;
use App\V2\Domains\Publishing\Services\PublishingHistoryService;
use Illuminate\Support\Facades\File as FileFacade;
use Illuminate\Support\Facades\Storage;

class UpdateTrackDurations extends Command
{
    /** Tracks at or below this many seconds are treated as suspiciously short. */
    private const SHORT_DURATION_SECONDS = 60;

    /** How many leading bytes to read from an FTP file before parsing its header. */
    private const FTP_HEADER_READ_BYTES = 1_048_576;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tracks:update-durations {--only-zero-duration : Include tracks whose duration is 0 or null in the database} {--only-short-duration : Include tracks whose duration is 60 seconds or less} {--requires-redownload : Include FTP-backed files and list those whose duration needs a full download} {--redownload : Include FTP-backed files and allow a full download when the header cannot be parsed} {--yes : Actually save duration changes to the database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Scan track full audio files and preview, or with --yes save, their duration using getID3 or the file header';

    public function __construct(private readonly PublishingHistoryService $history)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $save = (bool) $this->option('yes');
        $onlyZeroDuration = (bool) $this->option('only-zero-duration');
        $onlyShortDuration = (bool) $this->option('only-short-duration');
        $requiresRedownload = (bool) $this->option('requires-redownload');
        $allowRedownload = (bool) $this->option('redownload');

        $includeFtp = $requiresRedownload || $allowRedownload;

        if ($requiresRedownload) {
            $this->info('🔍 REDOWNLOAD CHECK: Listing FTP files whose duration needs a full download.');
        } elseif ($save) {
            $this->info('💾 SAVE MODE: Duration changes will be written to the database.');
        } else {
            $this->info('🔍 DRY RUN MODE: No database changes will be saved. Use --yes to apply changes.');
        }
        $this->newLine();

        if (! $onlyZeroDuration && ! $onlyShortDuration && ! $includeFtp) {
            $this->info('No track selection provided. Nothing to do.');
            $this->info('Use one or more of: --only-zero-duration, --only-short-duration, --redownload, --requires-redownload.');
            $this->info('📊 Total selected tracks: 0');
            return Command::SUCCESS;
        }

        $labels = [];
        if ($onlyZeroDuration) {
            $labels[] = 'zero/null duration';
        }
        if ($onlyShortDuration) {
            $labels[] = 'short duration (≤' . self::SHORT_DURATION_SECONDS . 's)';
        }
        if ($includeFtp) {
            $labels[] = 'FTP files';
        }

        $this->info('🎯 Selection: ' . implode(' OR ', $labels));
        $this->newLine();

        $query = Track::query();

        $query->where(function ($q) use ($onlyZeroDuration, $onlyShortDuration, $includeFtp) {
            if ($onlyZeroDuration) {
                $q->orWhereNull('duration')->orWhere('duration', 0);
            }

            if ($onlyShortDuration) {
                $q->orWhere(function ($qq) {
                    $qq->whereNotNull('duration')->where('duration', '<=', self::SHORT_DURATION_SECONDS);
                });
            }

            if ($includeFtp) {
                $q->orWhereHas('full_file', function ($qq) {
                    $qq->whereNotNull('backup_identifier');
                });
            }
        });

        $total = $query->count();
        $this->info("📊 Total selected tracks: {$total}");

        if ($total === 0) {
            $this->info('✅ No tracks matched the selected filters.');
            return Command::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $updatedCount = 0;
        $skippedCount = 0;
        $mismatches = [];
        $requiresRedownloadList = [];

        $getID3 = new \getID3();
        $getID3->setOption(['encoding' => 'UTF-8']);

        $query->with('full_file')->chunk(100, function ($tracks) use ($bar, $getID3, $save, $requiresRedownload, $allowRedownload, &$updatedCount, &$skippedCount, &$mismatches, &$requiresRedownloadList) {
            foreach ($tracks as $track) {
                $fullFile = $track->full_file;

                if (!$fullFile) {
                    if (! $requiresRedownload) {
                        $this->newLine();
                        $this->warn("⚠️  Track #{$track->id} ({$track->title}): No full song file record in database. Skipping.");
                        $skippedCount++;
                    }
                    $bar->advance();
                    continue;
                }

                // The listing mode only cares about files already on FTP.
                if ($requiresRedownload && ! $fullFile->backup_identifier) {
                    $bar->advance();
                    continue;
                }

                $newDuration = null;

                if ($fullFile->backup_identifier) {
                    // Try the cheap header read first; fall back to a full download
                    // only when it is enabled for this run.
                    $newDuration = $this->durationFromFtp($fullFile, $getID3, $allowRedownload && ! $requiresRedownload);

                    if ($newDuration === null) {
                        if ($requiresRedownload) {
                            $requiresRedownloadList[] = "Track #{$track->id} ({$track->title}): {$fullFile->backup_identifier}";
                        } else {
                            $this->newLine();
                            $this->warn("⚠️  Track #{$track->id} ({$track->title}): Could not read duration from FTP header; requires redownload. Use --redownload to fetch it.");
                            $skippedCount++;
                        }
                        $bar->advance();
                        continue;
                    }
                } elseif ($fullFile->identifier) {
                    $filepath = storage_path('app' . DIRECTORY_SEPARATOR . $fullFile->identifier);

                    if (! FileFacade::exists($filepath)) {
                        $this->newLine();
                        $this->warn("⚠️  Track #{$track->id} ({$track->title}): Audio file does not exist on disk at [{$filepath}]. Skipping.");
                        $skippedCount++;
                        $bar->advance();
                        continue;
                    }

                    try {
                        $fileInfo = $getID3->analyze($filepath);

                        if (! isset($fileInfo['playtime_seconds'])) {
                            $this->newLine();
                            $this->error("❌ Track #{$track->id} ({$track->title}): getID3 could not parse duration.");
                            $skippedCount++;
                            $bar->advance();
                            continue;
                        }

                        $newDuration = (int) round($fileInfo['playtime_seconds']);

                        $diskSize = FileFacade::size($filepath);
                        $diskMime = $fileInfo['mime_type'] ?? null;

                        if ($fullFile->size != $diskSize) {
                            $mismatches[] = "[WARNING] Track #{$track->id} ({$track->title}): Size mismatch (DB: " . $this->formatBytes($fullFile->size) . " vs Disk: " . $this->formatBytes($diskSize) . ").";
                        }

                        $dbMime = strtolower((string) $fullFile->mime_type);
                        if (
                            $diskMime
                            && $dbMime !== strtolower((string) $diskMime)
                            && $dbMime !== 'application/octet-stream'
                        ) {
                            $mismatches[] = "[WARNING] Track #{$track->id} ({$track->title}): MIME mismatch (DB: {$fullFile->mime_type} vs Disk: {$diskMime}).";
                        }
                    } catch (\Throwable $e) {
                        $this->newLine();
                        $this->error("❌ Track #{$track->id} ({$track->title}): Error parsing file: " . $e->getMessage());
                        $skippedCount++;
                        $bar->advance();
                        continue;
                    }
                } else {
                    if (! $requiresRedownload) {
                        $this->newLine();
                        $this->warn("⚠️  Track #{$track->id} ({$track->title}): Full song file has no identifier in database. Skipping.");
                        $skippedCount++;
                    }
                    $bar->advance();
                    continue;
                }

                // Listing mode is done with this track; it only reports misses above.
                if ($requiresRedownload) {
                    $bar->advance();
                    continue;
                }

                $oldDuration = $track->duration;

                if ($oldDuration !== $newDuration) {
                    $this->newLine();
                    if ($save) {
                        $track->update(['duration' => $newDuration]);
                        $this->line("Track #{$track->id} ({$track->title}): Updated duration from {$oldDuration}s to {$newDuration}s.");

                        try {
                            $this->syncPublishingDurations((int) $track->id, $newDuration);
                        } catch (\Throwable $e) {
                            $this->warn("⚠️  Track #{$track->id} ({$track->title}): Failed to sync publishing durations: " . $e->getMessage());
                        }
                    } else {
                        $this->line("Track #{$track->id} ({$track->title}): Duration would change from {$oldDuration}s to {$newDuration}s.");
                    }
                    $updatedCount++;
                }

                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);

        if ($requiresRedownload) {
            $this->info("✅ Redownload check completed.");
            $this->info('🔽 Files requiring a full download: ' . count($requiresRedownloadList));

            foreach ($requiresRedownloadList as $line) {
                $this->line($line);
            }

            return Command::SUCCESS;
        }

        $this->info("✅ Scanning completed.");
        $this->info("🔄 Updated / Proposed updates: {$updatedCount}");
        $this->info("⏭️  Skipped: {$skippedCount}");

        if (count($mismatches) > 0) {
            $this->newLine();
            $this->warn("⚠️  Metadata mismatches detected:");
            foreach ($mismatches as $mismatch) {
                $this->line($mismatch);
            }
        }

        return Command::SUCCESS;
    }

    /**
     * Resolve an FTP file's duration from its header first, then a full download
     * when the header is unreadable and full download is permitted.
     */
    protected function durationFromFtp(File $fullFile, \getID3 $getID3, bool $allowDownload): ?int
    {
        $duration = $this->ftpHeaderDuration($fullFile);

        if ($duration !== null) {
            return $duration;
        }

        if (! $allowDownload) {
            return null;
        }

        return $this->ftpFullDownloadDuration($fullFile, $getID3);
    }

    /**
     * Read only the first bytes of an FTP file and derive its duration.
     */
    protected function ftpHeaderDuration(File $fullFile): ?int
    {
        $stream = Storage::disk('ftp')->readStream($fullFile->backup_identifier);

        if (! is_resource($stream)) {
            return null;
        }

        try {
            $head = fread($stream, self::FTP_HEADER_READ_BYTES);
        } finally {
            fclose($stream);
        }

        if (! is_string($head) || $head === '') {
            return null;
        }

        $seconds = $this->parseAudioHeaderDuration($head, (int) $fullFile->size);

        return $seconds === null ? null : (int) round($seconds);
    }

    /**
     * Download an FTP file to a temp location, measure it with getID3, then
     * remove the temp file.
     */
    protected function ftpFullDownloadDuration(File $fullFile, \getID3 $getID3): ?int
    {
        $stream = Storage::disk('ftp')->readStream($fullFile->backup_identifier);

        if (! is_resource($stream)) {
            return null;
        }

        $dir = storage_path('app' . DIRECTORY_SEPARATOR . 'temp');
        if (! FileFacade::exists($dir)) {
            FileFacade::makeDirectory($dir, 0755, true);
        }

        $ext = strtolower(pathinfo((string) $fullFile->original_name, PATHINFO_EXTENSION)) ?: 'wav';
        $temp = $dir . DIRECTORY_SEPARATOR . 'duration-' . bin2hex(random_bytes(8)) . '.' . $ext;

        $out = fopen($temp, 'wb');
        if ($out === false) {
            fclose($stream);

            return null;
        }

        try {
            stream_copy_to_stream($stream, $out);
        } finally {
            fclose($out);
            fclose($stream);
        }

        try {
            $info = $getID3->analyze($temp);

            if (! isset($info['playtime_seconds'])) {
                return null;
            }

            return (int) round($info['playtime_seconds']);
        } finally {
            @FileFacade::delete($temp);
        }
    }

    /**
     * Parse duration from a WAV or FLAC header.
     *
     * Mirrors resources/react/shared/api/audio.ts::parseAudioMetadata().
     */
    protected function parseAudioHeaderDuration(string $head, int $fileSize): ?float
    {
        if (strlen($head) < 12) {
            return null;
        }

        if (substr($head, 0, 4) === 'fLaC') {
            return $this->parseFlacDuration($head);
        }

        if (substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WAVE') {
            return $this->parseWavDuration($head, $fileSize);
        }

        return null;
    }

    protected function parseFlacDuration(string $head): ?float
    {
        if (strlen($head) < 26) {
            return null;
        }

        $hi = unpack('N', substr($head, 18, 4))[1];
        $lo = unpack('N', substr($head, 22, 4))[1];

        $sampleRate = $hi >> 12;
        $totalSamples = (($hi & 0x0f) << 32) | $lo;

        if ($sampleRate <= 0 || $totalSamples <= 0) {
            return null;
        }

        return $totalSamples / $sampleRate;
    }

    protected function parseWavDuration(string $head, int $fileSize): ?float
    {
        $len = strlen($head);
        $offset = 12;
        $sampleRate = 0;
        $channels = 0;
        $bitDepth = 0;
        $dataSize = null;
        $dataOffset = null;

        while ($offset + 8 <= $len) {
            $chunkId = substr($head, $offset, 4);
            $chunkSize = unpack('V', substr($head, $offset + 4, 4))[1];

            if ($chunkId === 'fmt ' && $offset + 24 <= $len) {
                $channels = unpack('v', substr($head, $offset + 10, 2))[1];
                $sampleRate = unpack('V', substr($head, $offset + 12, 4))[1];
                $bitDepth = unpack('v', substr($head, $offset + 22, 2))[1];
            } elseif ($chunkId === 'data') {
                $dataSize = $chunkSize;
                $dataOffset = $offset + 8;
            }

            $offset += 8 + $chunkSize + ($chunkSize % 2);
        }

        if ($sampleRate <= 0 || $channels <= 0 || $bitDepth <= 0) {
            return null;
        }

        if ($dataSize === null || $dataSize === 0) {
            if ($dataOffset === null) {
                return null;
            }

            $dataSize = $fileSize - $dataOffset;
        }

        if ($dataSize <= 0) {
            return null;
        }

        $byteRate = $sampleRate * $channels * ($bitDepth / 8);

        if ($byteRate <= 0) {
            return null;
        }

        return $dataSize / $byteRate;
    }

    /**
     * Push a revised track duration onto every publishing request that uses it.
     */
    protected function syncPublishingDurations(int $trackId, int $newDuration): void
    {
        $minute = intdiv($newDuration, 60);
        $second = $newDuration % 60;

        $publishings = Publishing::where('track_id', $trackId)->get();

        foreach ($publishings as $publishing) {
            $oldMinute = (int) ($publishing->duration_minute ?? 0);
            $oldSecond = (int) ($publishing->duration_second ?? 0);

            if ($oldMinute === $minute && $oldSecond === $second) {
                continue;
            }

            $publishing->update([
                'duration_minute' => (string) $minute,
                'duration_second' => (string) $second,
            ]);

            $this->history->record(
                $publishing,
                'trackDurationUpdated',
                'Track duration updated from ' . $this->formatMinutes($oldMinute, $oldSecond)
                    . ' to ' . $this->formatMinutes($minute, $second) . '.',
            );
        }
    }

    /**
     * Format bytes to human readable format.
     */
    protected function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }

    /**
     * Format a minute/second pair as m:ss.
     */
    protected function formatMinutes(int $minute, int $second): string
    {
        return $minute . ':' . str_pad((string) $second, 2, '0', STR_PAD_LEFT);
    }
}
