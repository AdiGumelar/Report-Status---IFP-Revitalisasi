<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\StatusReportController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportSchoolsCommandTest extends TestCase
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

        Cache::forget(StatusReportController::CACHE_KEY_PROGRAM_COUNTS);

        parent::tearDown();
    }

    public function test_it_imports_csv_supporting_dual_column_layouts_and_empty_name_overrides(): void
    {
        $tempCsv = tempnam(sys_get_temp_dir(), 'ifp_test_');
        $csvPath = $tempCsv.'.csv';
        @unlink($tempCsv);

        $csvContent = implode("\n", [
            'No,Provinsi,Kabupaten/Kota,Kecamatan,AM,Kode BO,Nama BO,NPSN,Nama Sekolah',
            '1,Prov. Aceh,Kab. Aceh Barat,Arongan Lambalek,AM 01,PACH,Banda Aceh,99000001,SD TEST FORMAT A',
            '2,Prov. Aceh,Kab. Aceh Utara,Baktiya,AM 01,PBRN,Bireuen,10106029,',
            '1,AM 01,Agus Setiadi,PUKE,Merauke,Kab. Mimika,Wania,99000002,SMP TEST FORMAT B',
        ]);
        file_put_contents($csvPath, $csvContent);

        try {
            $this->artisan('app:import-schools-from-xlsx', [
                'path' => $csvPath,
                '--program' => 'ifp',
            ])->assertSuccessful();

            $this->assertDatabaseHas('schools', [
                'program' => 'ifp',
                'bo_id' => 'PACH',
                'npsn' => '99000001',
                'nama_sekolah' => 'SD TEST FORMAT A',
                'provinsi' => 'Prov. Aceh',
            ]);

            $this->assertDatabaseHas('schools', [
                'program' => 'ifp',
                'bo_id' => 'PBRN',
                'npsn' => '10106029',
                'nama_sekolah' => 'SD NEGERI 4 BAKTIYA',
            ]);

            $this->assertDatabaseHas('schools', [
                'program' => 'ifp',
                'bo_id' => 'PUKE',
                'npsn' => '99000002',
                'nama_sekolah' => 'SMP TEST FORMAT B',
                'kota' => 'Kab. Mimika',
                'kecamatan' => 'Wania',
            ]);
        } finally {
            @unlink($csvPath);
        }
    }
}
