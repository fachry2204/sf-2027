<?php

namespace App\Console\Commands;

use App\Services\LocalDriveMediaAudit;
use Illuminate\Console\Command;

class AuditLocalDriveMedia extends Command
{
    protected $signature = 'drive:audit-local-media';
    protected $description = 'Inspect legacy-media and tracks without changing files or database records';

    public function handle(LocalDriveMediaAudit $audit): int
    {
        $this->info('Mode pemeriksaan: tidak mengunggah, menghapus, atau mengubah data.');
        try {
            $counts = []; $bytes = [];
            foreach ($audit->rows() as $row) {
                $counts[$row['category']] = ($counts[$row['category']] ?? 0) + 1;
                $bytes[$row['category']] = ($bytes[$row['category']] ?? 0) + $row['size'];
                if ($row['category'] !== 'Tidak tercatat') {
                    $this->line($row['category'].' | '.$row['path'].' | ID '.implode(',', $row['file_ids']));
                }
            }
            $this->table(['Kategori', 'Jumlah file fisik', 'MiB'], collect($counts)->map(
                fn ($count, $category) => [$category, $count, number_format($bytes[$category] / 1048576, 2)]
            )->values()->all());
            $this->warn('Checksum cocok adalah kandidat pemulihan; salinan Drive tetap harus diverifikasi sebelum lokasi diubah atau file lokal dihapus.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Pemeriksaan tidak selesai. Periksa akses baca storage/app dan tabel riwayat Drive. Tidak ada file atau data yang diubah.');
            return self::FAILURE;
        }
    }
}
