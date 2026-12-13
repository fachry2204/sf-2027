<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Downloads what the Overview shows (same numbers, same scope) as CSV, XLSX or PDF. Built on the spot (queue is sync); each download is logged. */
class OverviewExport
{
    public function response(array $ov, bool $admin, string $format): StreamedResponse
    {
        $sheets = $this->sheets($ov, $admin);
        $format = in_array($format, ['xlsx', 'pdf'], true) ? $format : 'csv';
        $name = 'analytics-'.$ov['range']['to'].'.'.$format;
        if (auth()->id() && Schema::hasTable('analytics_exports')) { // table comes from a migration; a missing one must not break the download
            DB::table('analytics_exports')->insert(['user_id' => auth()->id(), 'scope' => $admin ? 'admin' : 'artist', 'format' => $format, 'range_key' => strlen($ov['range']['key']) > 10 ? 'custom' : $ov['range']['key'],
                'platform' => $ov['platform'], 'filename' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        if ($format === 'pdf') {
            return response()->streamDownload(function () use ($sheets, $ov, $admin) {
                $dompdf = new Dompdf((new Options())->set('isRemoteEnabled', false)->set('isPhpEnabled', false));
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->loadHtml($this->html($sheets, $ov, $admin));
                $dompdf->render();
                echo $dompdf->output();
            }, $name, ['Content-Type' => 'application/pdf']);
        }

        if ($format === 'xlsx') {
            return response()->streamDownload(function () use ($sheets) {
                $book = new Spreadsheet();
                $book->removeSheetByIndex(0);
                foreach ($sheets as $title => $rows) {
                    $ws = $book->createSheet();
                    $ws->setTitle($title);
                    foreach ($rows as $r => $row) {
                        foreach (array_values($row) as $c => $v) {
                            // setCellValueExplicit keeps text as text, so a title like "=SUM(1)" is never a formula.
                            is_numeric($v) && !is_string($v)
                                ? $ws->setCellValue([$c + 1, $r + 1], $v)
                                : $ws->setCellValueExplicit([$c + 1, $r + 1], (string) $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                        }
                    }
                }
                (new Xlsx($book))->save('php://output');
            }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function () use ($sheets) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            foreach ($sheets as $title => $rows) {
                fputcsv($o, [$title]);
                foreach ($rows as $row) {
                    fputcsv($o, array_map([$this, 'safe'], $row));
                }
                fputcsv($o, []);
            }
            fclose($o);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function html(array $sheets, array $ov, bool $admin): string
    {
        $r = $ov['range'];
        $h = '<style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#111}h1{font-size:16px;margin:0 0 4px}h2{font-size:12px;margin:14px 0 4px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #ccc;padding:3px 5px;text-align:left}th{background:#f1f1f1}.m{color:#666}</style>';
        $h .= '<h1>SoundFresh Analytics'.($admin ? '' : ' – '.e(auth()->user()->name)).'</h1><div class="m">'.e(($r['from'] ?? 'all').' - '.$r['to'].' | '.($ov['platform'] ?? 'All platforms').' | generated '.now()->format('Y-m-d H:i')).'</div>';
        foreach ($sheets as $title => $rows) {
            $h .= '<h2>'.e($title).'</h2><table>';
            foreach ($rows as $i => $row) {
                $tag = $i === 0 && $title !== 'Summary' ? 'th' : 'td';
                $h .= '<tr>'.implode('', array_map(fn ($v) => "<$tag>".e(is_int($v) || is_float($v) ? number_format($v, fmod((float) $v, 1) == 0.0 ? 0 : 1, ',', '.') : (string) $v)."</$tag>", $row)).'</tr>';
            }
            $h .= '</table>';
        }

        return $h;
    }

    /** The user's own last downloads, newest first. */
    public function history(string $scope, int $limit = 8)
    {
        if (!Schema::hasTable('analytics_exports')) {
            return collect();
        }

        return DB::table('analytics_exports')->where('user_id', auth()->id())->where('scope', $scope)->latest('id')->limit($limit)->get();
    }

    /** Cells that start with = + - @ would run as formulas in Excel. */
    private function safe(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && strpbrk($v[0], "=+-@\t\r") ? "'".$v : $v;
    }

    public function sheets(array $ov, bool $admin): array
    {
        $rev = $admin ? 'Royalty (Rp)' : 'Earnings (Rp)';
        $r = $ov['range'];

        return [
            'Summary' => array_merge(
                [['Period', ($r['from'] ?? 'all').' to '.$r['to']], ['Platform', $ov['platform'] ?? 'All'], ['Data through', $ov['freshness']['through']], []],
                [['Metric', 'Value', 'Change vs previous period (%)']],
                array_map(fn ($k) => [$k['label'], $k['value'] ?? 'Data not provided by source', $k['change']], $ov['kpis']),
                [[], ['Royalty reported (Rp)', $ov['royalty']['reported']], ['Transferred to artists, all time (Rp)', $ov['royalty']['paid']], ['Not yet transferred, current (Rp)', $ov['royalty']['outstanding']]],
            ),
            'Trend' => array_merge([['Month', 'Streams', $rev, 'Previous streams', 'Previous '.lcfirst($rev)]],
                $ov['trend']->map(fn ($t) => [$t['label'], $t['streams'], $t['revenue'], $t['prevStreams'], $t['prevRevenue']])->all()),
            'Platforms' => array_merge([['Platform', 'Streams', 'Share (%)', $rev, 'Per 1,000 streams (Rp)', 'Growth (%)']],
                $ov['platforms']->map(fn ($p) => [$p['name'], $p['streams'], $p['share'], $p['revenue'], $p['per1000'], $p['growth']])->all()),
            'Countries' => array_merge([['Country', 'Streams', 'Share (%)']],
                $ov['countries']->map(fn ($c) => [\App\Helpers\CountryMatcher::name($c['name']), $c['streams'], $c['share']])->all()),
            'Top tracks' => array_merge([['Track', 'Streams', $rev, 'Growth (%)']],
                $ov['tracks']->map(fn ($t) => [$t->name, (int) $t->streams, (float) $t->revenue, $t->growth])->all()),
        ];
    }
}
