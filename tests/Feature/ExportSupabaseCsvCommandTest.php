<?php

namespace Tests\Feature;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExportSupabaseCsvCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.database' => 'postgres',
        ]);
        DB::purge('pgsql');
        DB::connection('pgsql')->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::connection('pgsql')->transactionLevel() > 0) {
            DB::connection('pgsql')->rollBack();
        }

        parent::tearDown();
    }

    public function test_it_exports_branch_offices_and_stage_reports_with_display_label_sub_steps(): void
    {
        $school = School::query()->firstOrFail();

        $this->putJson("/api/schools/{$school->id}/report", [
            'answers' => [
                'Apakah proposal sudah tersampaikan?' => 'Sudah',
                'Apakah sekolah sudah membuat ARKAS?' => 'Proses',
                'Apakah barang yang kita tawarkan masuk ke dalam ARKAS sekolah?' => 'Belum',
                'Apakah sudah PO?' => 'Belum',
                'Apakah sudah terkirim barang?' => 'Belum',
                'Apakah sudah terbayar?' => 'Belum',
            ],
        ])->assertStatus(200);

        $exportDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'supabase_export_test_'.uniqid('', true);

        try {
            $this->artisan('app:export-supabase-to-csv', [
                '--output' => $exportDir,
                '--chunk-rows' => 150000,
            ])->assertSuccessful();

            $boCsv = $exportDir.DIRECTORY_SEPARATOR.'01_branch_offices_part1.csv';
            $reportsCsv = $exportDir.DIRECTORY_SEPARATOR.'02_school_stage_reports_part1.csv';
            $revitCsv = $exportDir.DIRECTORY_SEPARATOR.'03_schools_revitalisasi_part1.csv';
            $ifpPart1Csv = $exportDir.DIRECTORY_SEPARATOR.'04_schools_ifp_part1.csv';
            $ifpPart2Csv = $exportDir.DIRECTORY_SEPARATOR.'04_schools_ifp_part2.csv';

            $this->assertFileExists($boCsv);
            $this->assertFileExists($reportsCsv);
            $this->assertFileExists($revitCsv);
            $this->assertFileExists($ifpPart1Csv);
            $this->assertFileExists($ifpPart2Csv);

            $reportsContent = (string) file_get_contents($reportsCsv);
            $this->assertStringContainsString('Apakah proposal sudah tersampaikan?', $reportsContent);
        } finally {
            if (is_dir($exportDir)) {
                foreach (glob($exportDir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                    @unlink($file);
                }
                @rmdir($exportDir);
            }
        }
    }
}
