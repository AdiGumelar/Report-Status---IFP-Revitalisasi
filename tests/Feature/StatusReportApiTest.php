<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\StatusReportController;
use App\Models\School;
use App\Models\SchoolStageReport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StatusReportApiTest extends TestCase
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
        Cache::forget(StatusReportController::CACHE_KEY_BRANCH_OFFICES);
        Cache::forget(StatusReportController::CACHE_KEY_PROGRAM_COUNTS);
    }

    protected function tearDown(): void
    {
        if (DB::connection('pgsql')->transactionLevel() > 0) {
            DB::connection('pgsql')->rollBack();
        }

        Cache::forget(StatusReportController::CACHE_KEY_BRANCH_OFFICES);
        Cache::forget(StatusReportController::CACHE_KEY_PROGRAM_COUNTS);

        parent::tearDown();
    }

    public function test_it_returns_branch_offices_and_schools_from_supabase(): void
    {
        $response = $this->getJson('/api/report-data?program=revitalisasi&bo_id=PKLT');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'branchOffices' => [
                    ['id', 'name', 'am'],
                ],
                'programCounts' => ['revitalisasi', 'ifp'],
                'selectedProgram',
                'selectedBoId',
                'schools' => [
                    ['id', 'code', 'program', 'boId', 'namaSekolah', 'npsn', 'provinsi', 'kota', 'kecamatan', 'desa', 'jenjang', 'stages'],
                ],
            ]);

        $this->assertCount(146, $response->json('branchOffices'));
        $this->assertSame(27761, $response->json('programCounts.revitalisasi'));
        $this->assertSame(186647, $response->json('programCounts.ifp'));
        $this->assertSame('PKLT', $response->json('selectedBoId'));
        $this->assertNotEmpty($response->json('schools'));

        $emptyInitial = $this->getJson('/api/report-data?program=revitalisasi');
        $emptyInitial->assertStatus(200)
            ->assertJsonPath('selectedBoId', '')
            ->assertJsonPath('schools', []);
        $this->assertCount(146, $emptyInitial->json('branchOffices'));
    }

    public function test_it_filters_schools_by_program_and_branch_office(): void
    {
        $response = $this->getJson('/api/schools?program=revitalisasi&bo_id=PACH');

        $response->assertStatus(200)
            ->assertJsonPath('program', 'revitalisasi')
            ->assertJsonPath('boId', 'PACH');

        $schools = $response->json('schools');
        $this->assertNotEmpty($schools);
        $this->assertSame('PACH', $schools[0]['boId']);

        $ifpPuke = $this->getJson('/api/schools?program=ifp&bo_id=PUKE');
        $ifpPuke->assertStatus(200)
            ->assertJsonPath('program', 'ifp')
            ->assertJsonPath('boId', 'PUKE');

        $pukeSchools = collect($ifpPuke->json('schools'));
        $cordova = $pukeSchools->firstWhere('npsn', '69981810');
        $this->assertNotNull($cordova);
        $this->assertSame('SMP Cordova Indonesia', $cordova['namaSekolah']);
        $this->assertSame('Kab. Mimika', $cordova['kota']);
        $this->assertSame('SMP', $cordova['jenjang']);

        $this->assertDatabaseHas('schools', [
            'program' => 'ifp',
            'npsn' => '10106029',
            'nama_sekolah' => 'SD NEGERI 4 BAKTIYA',
            'jenjang' => 'SD',
        ]);
        $this->assertDatabaseHas('schools', [
            'program' => 'ifp',
            'npsn' => '40400467',
            'nama_sekolah' => 'SD NEGERI 2 WALAY',
            'jenjang' => 'SD',
        ]);
    }

    public function test_it_stores_a_new_school_and_initializes_six_stages(): void
    {
        $response = $this->postJson('/api/schools', [
            'program' => 'revitalisasi',
            'bo_id' => 'PKLT',
            'nama_sekolah' => 'SMAN Test Supabase Klaten',
            'npsn' => '99887766',
            'kota' => 'Klaten',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('school.namaSekolah', 'SMAN Test Supabase Klaten')
            ->assertJsonPath('school.boId', 'PKLT');

        $stages = $response->json('school.stages');
        $this->assertCount(6, $stages);
        $this->assertSame('belum_mulai', $stages['proposal']['status']);
        $this->assertSame([
            'Penyusunan Dokumen Proposal' => 'belum_mulai',
            'Penyerahan Proposal ke Sekolah' => 'belum_mulai',
            'Proposal Diterima & Disetujui Sekolah' => 'belum_mulai',
        ], $stages['proposal']['subSteps']);

        $refreshed = $this->getJson('/api/report-data?program=revitalisasi&bo_id=PKLT');
        $refreshed->assertStatus(200)
            ->assertJsonPath('programCounts.revitalisasi', 27762);
    }

    public function test_it_updates_a_stage_report_and_rejects_end_date_before_start_date(): void
    {
        $school = School::query()->firstOrFail();

        $invalidResponse = $this->putJson("/api/schools/{$school->id}/stages/po", [
            'status' => 'selesai',
            'tanggal_mulai' => '2026-12-10',
            'tanggal_selesai' => '2026-12-05',
            'catatan' => 'Tanggal invalid',
            'sub_steps' => [
                'Pembuatan PO' => 'selesai',
                'Penyerahan PO ke Sekolah' => 'selesai',
                'PO Diterima dari Sekolah' => 'selesai',
            ],
        ]);

        $invalidResponse->assertStatus(422)
            ->assertJsonValidationErrors(['tanggal_selesai']);

        $validResponse = $this->putJson("/api/schools/{$school->id}/stages/po", [
            'status' => 'selesai',
            'tanggal_mulai' => '2026-12-05',
            'tanggal_selesai' => '2026-12-10',
            'catatan' => 'PO sudah diterima sekolah',
            'sub_steps' => [
                'Pembuatan PO' => 'selesai',
                'Penyerahan PO ke Sekolah' => 'selesai',
                'PO Diterima dari Sekolah' => 'selesai',
            ],
        ]);

        $validResponse->assertStatus(200)
            ->assertJsonPath('school.stages.po.status', 'selesai')
            ->assertJsonPath('school.stages.po.tanggalMulai', '2026-12-05')
            ->assertJsonPath('school.stages.po.tanggalSelesai', '2026-12-10');

        $this->assertSame('selesai', $validResponse->json('school.stages.po.subSteps')['PO Diterima dari Sekolah']);

        $this->assertDatabaseHas('school_stage_reports', [
            'school_id' => $school->id,
        ]);

        $savedReport = SchoolStageReport::query()
            ->where('school_id', $school->id)
            ->firstOrFail();

        $this->assertSame(1, SchoolStageReport::query()->where('school_id', $school->id)->count());
        $this->assertSame('selesai', $savedReport->sub_steps['po']['status'] ?? null);
        $this->assertSame([
            'Pembuatan PO' => 'selesai',
            'Penyerahan PO ke Sekolah' => 'selesai',
            'PO Diterima dari Sekolah' => 'selesai',
        ], $savedReport->sub_steps['po']['sub_steps'] ?? null);

        $slimList = $this->getJson("/api/schools?program={$school->program}&bo_id={$school->bo_id}");
        $slimList->assertStatus(200);

        $updatedInList = collect($slimList->json('schools'))->firstWhere('id', $school->id);
        $this->assertNotNull($updatedInList);
        $this->assertSame('selesai', $updatedInList['stages']['po']['status']);
        $this->assertSame('selesai', $updatedInList['stages']['po']['subSteps']['PO Diterima dari Sekolah']);
        $this->assertStringContainsString('"stages":{}', (string) $slimList->getContent());

        // Legacy snake_case sub_steps keys remain backward-compatible and merge into the same 1 row per school.
        $legacyResponse = $this->putJson("/api/schools/{$school->id}/stages/proposal", [
            'status' => 'proses',
            'tanggal_mulai' => '2026-12-06',
            'tanggal_selesai' => null,
            'catatan' => 'Kompatibilitas key lama',
            'sub_steps' => [
                'proposal_susun' => 'selesai',
                'proposal_serah' => 'proses',
                'proposal_terima' => 'belum_mulai',
            ],
        ]);

        $legacyResponse->assertStatus(200);
        $this->assertSame([
            'Penyusunan Dokumen Proposal' => 'selesai',
            'Penyerahan Proposal ke Sekolah' => 'proses',
            'Proposal Diterima & Disetujui Sekolah' => 'belum_mulai',
        ], $legacyResponse->json('school.stages.proposal.subSteps'));

        $this->assertSame(1, SchoolStageReport::query()->where('school_id', $school->id)->count());
        $savedReport->refresh();
        $this->assertSame('proses', $savedReport->status);
        $this->assertArrayHasKey('proposal', $savedReport->sub_steps);
        $this->assertArrayHasKey('po', $savedReport->sub_steps);
    }

    public function test_supabase_health_endpoint_pings_database_and_enforces_token_when_configured(): void
    {
        config(['services.supabase.keep_alive_token' => null]);

        $openResponse = $this->getJson('/api/health/supabase');
        $openResponse->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'connected');
        $this->assertIsNumeric($openResponse->json('latencyMs'));

        config(['services.supabase.keep_alive_token' => 'secret-cron-token']);

        $this->getJson('/api/health/supabase')->assertStatus(401);

        $this->withHeaders([
            'Authorization' => 'Bearer wrong-token',
        ])->getJson('/api/health/supabase')->assertStatus(401);

        $this->withHeaders([
            'Authorization' => 'Bearer secret-cron-token',
        ])->getJson('/api/health/supabase')
            ->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'connected');
    }

    public function test_supabase_keep_alive_command_succeeds(): void
    {
        $this->artisan('supabase:keep-alive')
            ->assertSuccessful();
    }
}
