<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\StatusReportController;
use App\Models\BranchOffice;
use App\Models\School;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

#[Signature('app:import-schools-from-xlsx {path : Path to the XLSX or CSV file} {--program=revitalisasi : Target program (revitalisasi or ifp)} {--fresh : Delete existing schools for the program before importing}')]
#[Description('Import target schools from an XLSX or CSV file into Supabase PostgreSQL')]
class ImportSchoolsFromXlsx extends Command
{
    private const CHUNK_SIZE = 2000;

    /**
     * Verified school names provided for rows with blank names in the source sheet.
     *
     * @var array<string, string>
     */
    private const NPSN_NAME_OVERRIDES = [
        '10106029' => 'SD NEGERI 4 BAKTIYA',
        '40400467' => 'SD NEGERI 2 WALAY',
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        @ini_set('memory_limit', '512M');

        $path = (string) $this->argument('path');
        $program = strtolower(trim((string) $this->option('program')));
        $fresh = (bool) $this->option('fresh');

        if (! in_array($program, ['revitalisasi', 'ifp'], true)) {
            $this->error("Invalid program '{$program}'. Allowed values: revitalisasi, ifp.");

            return self::FAILURE;
        }

        if (! is_file($path)) {
            $this->error("Import file not found: {$path}");

            return self::FAILURE;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (! in_array($extension, ['xlsx', 'csv'], true)) {
            $this->error("Unsupported file type '.{$extension}'. Use .xlsx or .csv.");

            return self::FAILURE;
        }

        $knownBos = BranchOffice::query()->pluck('bo_id')->flip()->all();
        $prefix = $program === 'revitalisasi' ? 'REV' : 'IFP';
        $now = now()->toDateTimeString();

        $state = [
            'program' => $program,
            'prefix' => $prefix,
            'now' => $now,
            'knownBos' => $knownBos,
            'headerMap' => [],
            'kotaToProvinsi' => [],
            'sequence' => $fresh ? 0 : ((int) School::query()->max('id')),
            'imported' => 0,
            'skipped' => 0,
            'chunk' => [],
        ];

        $this->info("Starting streaming import for '{$program}'...");

        DB::transaction(function () use ($path, $extension, $program, $fresh, &$state): void {
            if ($fresh) {
                School::query()->where('program', $program)->delete();
            }

            if ($extension === 'csv') {
                $this->streamCsv($path, function (array $cells) use (&$state): void {
                    $this->processRow($cells, $state);
                });
            } else {
                $this->streamXlsx($path, function (array $cells) use (&$state): void {
                    $this->processRow($cells, $state);
                });
            }

            if ($state['chunk'] !== []) {
                DB::table('schools')->insert($state['chunk']);
                $state['imported'] += count($state['chunk']);
                $state['chunk'] = [];
            }
        });

        Cache::forget(StatusReportController::CACHE_KEY_PROGRAM_COUNTS);

        $this->info("Imported {$state['imported']} schools successfully (skipped: {$state['skipped']}).");

        return self::SUCCESS;
    }

    /**
     * Stream rows from a CSV file with delimiter auto-detection.
     *
     * @param  callable(array<int, string>): void  $onRow
     */
    private function streamCsv(string $path, callable $onRow): void
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return;
        }

        $firstLine = fgets($handle) ?: '';
        rewind($handle);
        $delimiter = $this->detectCsvDelimiter($firstLine);

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($row === [null]) {
                continue;
            }

            $cells = [];
            foreach ($row as $idx => $value) {
                $cleaned = (string) $value;
                if ($idx === 0) {
                    $cleaned = preg_replace('/^\xEF\xBB\xBF/', '', $cleaned) ?? $cleaned;
                }
                $cells[(int) $idx] = trim($cleaned);
            }

            $onRow($cells);
        }

        fclose($handle);
    }

    /**
     * Stream rows from an XLSX workbook without buffering the full XML sheet in memory.
     *
     * @param  callable(array<int, string>): void  $onRow
     */
    private function streamXlsx(string $path, callable $onRow): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException("Failed to open XLSX archive: {$path}");
        }

        $this->info('Reading shared strings...');
        $sharedStrings = $this->readSharedStrings($zip);

        $sheetTemp = $this->copyZipEntryToTemp($zip, 'xl/worksheets/sheet1.xml', 'xlsx_sheet_');
        $zip->close();

        if ($sheetTemp === null) {
            throw new \RuntimeException('Failed to extract xl/worksheets/sheet1.xml from XLSX.');
        }

        $this->info('Streaming worksheet rows to Supabase...');

        $xml = new XMLReader;
        $xml->open($sheetTemp);

        while ($xml->read()) {
            if ($xml->nodeType !== XMLReader::ELEMENT || $xml->name !== 'row') {
                continue;
            }

            $rowNode = new SimpleXMLElement($xml->readOuterXml());
            $cells = $this->extractRowCells($rowNode, $sharedStrings);
            $onRow($cells);
        }

        $xml->close();
        @unlink($sheetTemp);
    }

    /**
     * Parse and buffer a single row, flushing every CHUNK_SIZE records to Supabase.
     *
     * @param  array<int, string>  $cells
     * @param  array<string, mixed>  $state
     */
    private function processRow(array $cells, array &$state): void
    {
        if ($state['headerMap'] === []) {
            $state['headerMap'] = $this->resolveHeaderMap($cells);

            return;
        }

        $extracted = $this->extractFieldsFromRow($cells, $state['headerMap'], $state['knownBos'], $state['kotaToProvinsi']);
        if ($extracted === null) {
            $state['skipped']++;

            return;
        }

        $boId = $extracted['bo_id'];
        $npsn = $extracted['npsn'];
        $namaSekolah = $extracted['nama_sekolah'];

        if ($namaSekolah === '' && $npsn !== '' && isset(self::NPSN_NAME_OVERRIDES[$npsn])) {
            $namaSekolah = self::NPSN_NAME_OVERRIDES[$npsn];
        }

        if ($boId === '' || $namaSekolah === '' || ! isset($state['knownBos'][$boId])) {
            $state['skipped']++;

            return;
        }

        if ($extracted['provinsi'] !== null && $extracted['kota'] !== null) {
            $state['kotaToProvinsi'][strtolower($extracted['kota'])] = $extracted['provinsi'];
        }

        $state['sequence']++;
        $state['chunk'][] = [
            'code' => sprintf('%s-%05d', $state['prefix'], $state['sequence']),
            'program' => $state['program'],
            'bo_id' => $boId,
            'nama_sekolah' => mb_substr($namaSekolah, 0, 180),
            'npsn' => $npsn !== '' ? mb_substr($npsn, 0, 32) : null,
            'provinsi' => $extracted['provinsi'],
            'kota' => $extracted['kota'],
            'kecamatan' => $extracted['kecamatan'],
            'desa' => $extracted['desa'],
            'jenjang' => $extracted['jenjang'],
            'last_reported_at' => null,
            'created_at' => $state['now'],
            'updated_at' => $state['now'],
        ];

        if (count($state['chunk']) >= self::CHUNK_SIZE) {
            DB::table('schools')->insert($state['chunk']);
            $state['imported'] += count($state['chunk']);
            $state['chunk'] = [];
        }
    }

    /**
     * Extract normalized school fields supporting both single-layout and mid-sheet shifted layouts.
     *
     * @param  array<int, string>  $cells
     * @param  array<string, int|null>  $headerMap
     * @param  array<string, int>  $knownBos
     * @param  array<string, string>  $kotaToProvinsi
     * @return array{bo_id: string, npsn: string, nama_sekolah: string, provinsi: ?string, kota: ?string, kecamatan: ?string, desa: ?string, jenjang: ?string}|null
     */
    private function extractFieldsFromRow(array $cells, array $headerMap, array $knownBos, array $kotaToProvinsi): ?array
    {
        $primaryBoIdx = $headerMap['bo'];
        $primaryBo = $primaryBoIdx !== null ? strtoupper(trim($cells[$primaryBoIdx] ?? '')) : '';

        if ($primaryBo !== '' && isset($knownBos[$primaryBo])) {
            return [
                'bo_id' => $primaryBo,
                'npsn' => $this->cellAt($cells, $headerMap['npsn']),
                'nama_sekolah' => $this->cellAt($cells, $headerMap['nama']),
                'provinsi' => $this->nullableSlice($this->cellAt($cells, $headerMap['provinsi']), 120),
                'kota' => $this->nullableSlice($this->cellAt($cells, $headerMap['kota']), 120),
                'kecamatan' => $this->nullableSlice($this->cellAt($cells, $headerMap['kecamatan']), 120),
                'desa' => $this->nullableSlice($this->cellAt($cells, $headerMap['desa']), 120),
                'jenjang' => $this->nullableSlice($this->cellAt($cells, $headerMap['jenjang']), 32),
            ];
        }

        // Format B fallback: [No, AM, Nama AM, Kode BO, Nama BO, Kabupaten/Kota, Kecamatan, NPSN, Nama Sekolah, Jenjang?]
        $shiftedBo = strtoupper(trim($cells[3] ?? ''));
        if ($shiftedBo !== '' && isset($knownBos[$shiftedBo])) {
            $kota = $this->nullableSlice($cells[5] ?? '', 120);
            $inferredProvinsi = $kota !== null ? ($kotaToProvinsi[strtolower($kota)] ?? null) : null;
            $jenjangIdx = $headerMap['jenjang'] ?? 9;

            return [
                'bo_id' => $shiftedBo,
                'npsn' => trim($cells[7] ?? ''),
                'nama_sekolah' => trim($cells[8] ?? ''),
                'provinsi' => $inferredProvinsi,
                'kota' => $kota,
                'kecamatan' => $this->nullableSlice($cells[6] ?? '', 120),
                'desa' => null,
                'jenjang' => $this->nullableSlice($cells[$jenjangIdx] ?? '', 32),
            ];
        }

        return null;
    }

    /**
     * Load shared strings table from the XLSX archive via temp file streaming.
     *
     * @return array<int, string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $tempFile = $this->copyZipEntryToTemp($zip, 'xl/sharedStrings.xml', 'xlsx_ss_');
        if ($tempFile === null) {
            return [];
        }

        $sharedStrings = [];
        $xml = new XMLReader;
        $xml->open($tempFile);

        while ($xml->read()) {
            if ($xml->nodeType !== XMLReader::ELEMENT || $xml->name !== 'si') {
                continue;
            }

            $node = new SimpleXMLElement($xml->readOuterXml());
            if (isset($node->t)) {
                $sharedStrings[] = (string) $node->t;
            } elseif (isset($node->r)) {
                $text = '';
                foreach ($node->r as $run) {
                    $text .= (string) $run->t;
                }
                $sharedStrings[] = $text;
            } else {
                $sharedStrings[] = '';
            }
        }

        $xml->close();
        @unlink($tempFile);

        return $sharedStrings;
    }

    /**
     * Copy an entry inside a ZipArchive directly to a temporary file without buffering in RAM.
     */
    private function copyZipEntryToTemp(ZipArchive $zip, string $entryName, string $prefix): ?string
    {
        $stream = $zip->getStream($entryName);
        if ($stream === false) {
            return null;
        }

        $tempFile = tempnam(sys_get_temp_dir(), $prefix);
        if ($tempFile === false) {
            fclose($stream);

            return null;
        }

        $outHandle = fopen($tempFile, 'wb');
        if ($outHandle === false) {
            fclose($stream);
            @unlink($tempFile);

            return null;
        }

        stream_copy_to_stream($stream, $outHandle);
        fclose($outHandle);
        fclose($stream);

        return $tempFile;
    }

    /**
     * Extract cell values indexed by zero-based column number.
     *
     * @param  array<int, string>  $sharedStrings
     * @return array<int, string>
     */
    private function extractRowCells(SimpleXMLElement $rowNode, array $sharedStrings): array
    {
        $values = [];

        foreach ($rowNode->c as $cell) {
            $colIdx = $this->columnRefToIndex((string) $cell['r']);
            $type = (string) $cell['t'];

            if ($type === 's') {
                $val = $sharedStrings[(int) $cell->v] ?? '';
            } elseif ($type === 'inlineStr') {
                $val = (string) ($cell->is->t ?? '');
            } else {
                $val = (string) ($cell->v ?? '');
            }

            $values[$colIdx] = trim($val);
        }

        return $values;
    }

    /**
     * Resolve column index map supporting both Revitalisasi and IFP header conventions.
     *
     * @param  array<int, string>  $headerCells
     * @return array<string, int|null>
     */
    private function resolveHeaderMap(array $headerCells): array
    {
        $normalized = [];
        foreach ($headerCells as $idx => $label) {
            $key = preg_replace('/\s+/', ' ', strtolower(trim((string) $label))) ?? '';
            if ($key !== '') {
                $normalized[$key] = (int) $idx;
            }
        }

        return [
            'provinsi' => $normalized['nama provinsi'] ?? $normalized['provinsi'] ?? null,
            'kota' => $normalized['nama kab/kota'] ?? $normalized['kabupaten/kota'] ?? $normalized['kota'] ?? null,
            'kecamatan' => $normalized['kecamatan'] ?? null,
            'desa' => $normalized['desa'] ?? null,
            'jenjang' => $normalized['jenjang'] ?? null,
            'npsn' => $normalized['npsn'] ?? null,
            'nama' => $normalized['nama sekolah'] ?? $normalized['nama'] ?? null,
            'bo' => $normalized['kode bo'] ?? $normalized['bo'] ?? null,
        ];
    }

    /**
     * Safely read an optional column value.
     *
     * @param  array<int, string>  $cells
     */
    private function cellAt(array $cells, ?int $index): string
    {
        if ($index === null) {
            return '';
        }

        return trim($cells[$index] ?? '');
    }

    /**
     * Detect delimiter for a CSV header line.
     */
    private function detectCsvDelimiter(string $line): string
    {
        $candidates = [',', ';', "\t"];
        $bestDelimiter = ',';
        $bestCount = -1;

        foreach ($candidates as $candidate) {
            $count = substr_count($line, $candidate);
            if ($count > $bestCount) {
                $bestCount = $count;
                $bestDelimiter = $candidate;
            }
        }

        return $bestDelimiter;
    }

    /**
     * Convert an Excel cell coordinate (e.g. "H2") into a zero-based column index.
     */
    private function columnRefToIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref)) ?? '';
        $index = 0;

        for ($i = 0, $length = strlen($letters); $i < $length; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    /**
     * Trim and clamp optional text columns.
     */
    private function nullableSlice(string $value, int $maxLength): ?string
    {
        $trimmed = trim($value);

        return $trimmed !== '' ? mb_substr($trimmed, 0, $maxLength) : null;
    }
}
