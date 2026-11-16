<?php

namespace App\Services;

use App\Models\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use RuntimeException;

class LocalDriveMediaAudit
{
    public function rows(): \Generator
    {
        $root = realpath(Storage::disk('local')->path(''));
        if (!$root) throw new RuntimeException('Folder penyimpanan tidak tersedia.');
        $local = File::where('disk', 'local')->get(['id', 'identifier', 'type'])->groupBy('identifier');
        $published = app(ReleasedFilesDrive::class)->publishedFiles()->pluck('filestorage.id')->flip();
        $remote = File::where('disk', 'rclone')->pluck('id')->flip();
        $bySize = DB::table('drive_transfers')->whereNotNull('md5')->get(['file_id', 'md5', 'size'])
            ->filter(fn ($row) => $published->has($row->file_id) && $remote->has($row->file_id)
                && preg_match('/^[a-f0-9]{32}$/iD', $row->md5) && $row->size !== null && $row->size >= 0)
            ->groupBy(fn ($row) => (string) (int) $row->size);
        foreach (['legacy-media', 'tracks'] as $folder) {
            $directory = $root.DIRECTORY_SEPARATOR.$folder;
            if (is_link($directory)) throw new RuntimeException('Folder berupa tautan; tidak diperiksa.');
            if (!is_dir($directory)) continue;
            $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
            foreach ($entries as $entry) {
                if ($entry->isLink() || !$entry->isFile()) continue;
                if (!$entry->isReadable()) throw new RuntimeException('Ada file yang tidak dapat dibaca.');
                $path = $entry->getRealPath();
                if (!$path || !str_starts_with($path, $root.DIRECTORY_SEPARATOR)) throw new RuntimeException('Lokasi file tidak valid.');
                $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
                $size = $entry->getSize(); $ids = []; $category = 'Tidak tercatat';
                if ($records = $local->get($relative)) {
                    $ids = $records->pluck('id')->all();
                    $category = $records->contains(fn ($file) => $published->has($file->id))
                        ? 'Published masih lokal' : ($records->every(fn ($file) => $file->type === 'thumbnail') ? 'Thumbnail tetap lokal' : 'File lokal di luar cakupan Published');
                } elseif ($candidates = $bySize->get((string) $size)) {
                    $hash = md5_file($path);
                    if (!$hash) throw new RuntimeException('Checksum file tidak dapat dibaca.');
                    $ids = $candidates->filter(fn ($row) => strtolower($row->md5) === $hash)->pluck('file_id')->unique()->values()->all();
                    if ($ids) $category = 'Cocok checksum riwayat Published di Drive';
                }
                yield ['path' => $relative, 'size' => $size, 'category' => $category, 'file_ids' => $ids];
            }
        }
    }
}
