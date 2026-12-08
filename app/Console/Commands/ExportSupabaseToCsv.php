<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

#[Signature('app:export-supabase-to-csv {--output= : Directory to store exported CSV files} {--chunk-rows=0 : Maximum data rows per CSV file before splitting (0 = single file per table)}')]
#[Description('Export Supabase tables (branch_offices, school_stage_reports, schools) into UTF-8 CSV files')]
class ExportSupabaseToCsv extends Command
{
    private const BATCH_SIZE = 5000;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $outputDir = trim((string) ($this->option('output') ?: storage_path('app/exports/supabase')));
        $chunkRows = max(0, (int) $this->option('chunk-rows'));

        if (! is_dir($outputDir) && ! mkdir($outputDir, 0775, true) && ! is_dir($outputDir)) {
            $this->error("Failed to create output directory: {$outputDir}");

            return self::FAILURE;
        }

        $specs = [
            [
                'baseName' => '01_branch_offices',
                'query' => DB::table('branch_offices'),
                'columns' => ['id', 'bo_id', 'nama_bo', 'am', 'created_at', 'updated_at'],
            ],
            [
                'baseName' => '02_school_stage_reports',
                'query' => DB::table('school_stage_reports'),
                'columns' => ['id', 'school_id', 'status', 'tanggal_mulai', 'tanggal_selesai', 'catatan', 'sub_steps', 'created_at', 'updated_at'],
            ],
            [
                'baseName' => '03_schools_revitalisasi',
                'query' => DB::table('schools')->where('program', 'revitalisasi'),
                'columns' => ['id', 'code', 'program', 'bo_id', 'nama_sekolah', 'npsn', 'provinsi', 'kota', 'kecamatan', 'desa', 'jenjang', 'last_reported_at', 'created_at', 'updated_at'],
            ],
            [
                'baseName' => '04_schools_ifp',
                'query' => DB::table('schools')->where('program', 'ifp'),
                'columns' => ['id', 'code', 'program', 'bo_id', 'nama_sekolah', 'npsn', 'provinsi', 'kota', 'kecamatan', 'desa', 'jenjang', 'last_reported_at', 'created_at', 'updated_at'],
            ],
        ];

        $this->info("Exporting Supabase tables to {$outputDir}...");

        foreach ($specs as $spec) {
            $result = $this->exportTableToCsv(
                $spec['query'],
                $spec['columns'],
                $outputDir,
                $spec['baseName'],
                $chunkRows
            );

            $fileList = implode(', ', array_map('basename', $result['files']));
            $this->line(" - {$spec['baseName']}: {$result['rows']} rows -> {$fileList}");
        }

        $this->info('CSV export completed successfully.');

        return self::SUCCESS;
    }

    /**
     * Stream a query into one or more UTF-8 BOM CSV files using keyset chunking.
     *
     * @param  array<int, string>  $columns
     * @return array{rows: int, files: array<int, string>}
     */
    private function exportTableToCsv(
        Builder $query,
        array $columns,
        string $outputDir,
        string $baseName,
        int $chunkRows
    ): array {
        $part = 1;
        $rowsInPart = 0;
        $totalRows = 0;
        $files = [];
        $handle = null;

        $openFile = function () use ($outputDir, $baseName, $chunkRows, &$part, &$rowsInPart, &$files, &$handle, $columns): void {
            if (is_resource($handle)) {
                fclose($handle);
            }

            $suffix = $chunkRows > 0 ? "_part{$part}" : '';
            $filePath = rtrim($outputDir, '\\/').DIRECTORY_SEPARATOR."{$baseName}{$suffix}.csv";
            $opened = fopen($filePath, 'wb');
            if ($opened === false) {
                throw new \RuntimeException("Unable to open export file for writing: {$filePath}");
            }

            fwrite($opened, "\xEF\xBB\xBF");
            fputcsv($opened, $columns);
            $handle = $opened;
            $files[] = $filePath;
            $rowsInPart = 0;
            $part++;
        };

        $openFile();

        $query->select($columns)->chunkById(self::BATCH_SIZE, function ($records) use (&$handle, &$rowsInPart, &$totalRows, $columns, $chunkRows, $openFile): void {
            foreach ($records as $record) {
                if ($chunkRows > 0 && $rowsInPart >= $chunkRows) {
                    $openFile();
                }

                $line = [];
                foreach ($columns as $column) {
                    $value = $record->{$column};
                    if ($column === 'sub_steps' && is_string($value)) {
                        $decoded = json_decode($value, true);
                        $value = is_array($decoded)
                            ? json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                            : $value;
                    }

                    $line[] = $value === null ? '' : (string) $value;
                }

                fputcsv($handle, $line);
                $rowsInPart++;
                $totalRows++;
            }
        }, 'id');

        if (is_resource($handle)) {
            fclose($handle);
        }

        return [
            'rows' => $totalRows,
            'files' => $files,
        ];
    }
}
