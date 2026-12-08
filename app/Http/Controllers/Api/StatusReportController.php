<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSchoolRequest;
use App\Http\Requests\UpdateSchoolStageRequest;
use App\Models\School;
use App\Models\SchoolStageReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use stdClass;
use Throwable;

class StatusReportController extends Controller
{
    public const CACHE_KEY_BRANCH_OFFICES = 'status_report:branch_offices';

    public const CACHE_KEY_PROGRAM_COUNTS = 'status_report:program_counts';

    private const CACHE_TTL_SECONDS = 3600;

    /**
     * Stage definitions mapping legacy snake_case sub-step keys to UI display labels.
     *
     * @var array<string, array<string, string>>
     */
    public const STAGE_SUB_STEPS = [
        'proposal' => [
            'proposal_susun' => 'Penyusunan Dokumen Proposal',
            'proposal_serah' => 'Penyerahan Proposal ke Sekolah',
            'proposal_terima' => 'Proposal Diterima & Disetujui Sekolah',
        ],
        'rab' => [
            'rab_draft' => 'Perhitungan & Penyusunan Draft RAB',
            'rab_review' => 'Review & Verifikasi RAB oleh BM',
            'rab_approval' => 'Persetujuan (Approval) Final RAB',
        ],
        'po' => [
            'po_pembuatan' => 'Pembuatan PO',
            'po_penyerahan' => 'Penyerahan PO ke Sekolah',
            'po_diterima' => 'PO Diterima dari Sekolah',
        ],
        'pelaksanaan' => [
            'pelaksanaan_persiapan' => 'Persiapan Unit',
            'pelaksanaan_pengerjaan' => 'Pengerjaan Unit',
        ],
        'pengiriman' => [
            'kirim_packing' => 'Packing & Penjadwalan Armada',
            'kirim_jalan' => 'Dalam Perjalanan Menuju Sekolah',
            'kirim_tiba' => 'Barang Tiba di Lokasi Sekolah',
        ],
        'bast' => [
            'bast_periksa' => 'Pemeriksaan Akhir Bersama Pihak Sekolah',
            'bast_ttd' => 'Penandatanganan BAST oleh Relasi (Sekolah)',
            'bast_arsip' => 'Serah Terima Selesai & Arsip Final',
        ],
    ];

    /**
     * Return branch offices, program counts, and schools for the selected BO.
     */
    public function index(Request $request): JsonResponse
    {
        $program = $this->normalizeProgram($request->query('program'));

        if ($request->boolean('refresh')) {
            Cache::forget(self::CACHE_KEY_BRANCH_OFFICES);
            Cache::forget(self::CACHE_KEY_PROGRAM_COUNTS);
        }

        $branchOffices = $this->getCachedBranchOffices();
        $programCounts = $this->getCachedProgramCounts();

        $requestedBoId = strtoupper(trim((string) $request->query('bo_id', '')));
        $validBoIds = array_column($branchOffices, 'id');
        $selectedBoId = ($requestedBoId !== '' && in_array($requestedBoId, $validBoIds, true))
            ? $requestedBoId
            : '';

        $schools = $selectedBoId !== ''
            ? $this->fetchSlimSchools($program, $selectedBoId)
            : [];

        return response()->json([
            'branchOffices' => $branchOffices,
            'programCounts' => $programCounts,
            'selectedProgram' => $program,
            'selectedBoId' => $selectedBoId,
            'schools' => $schools,
        ]);
    }

    /**
     * Return schools for a specific program and branch office.
     */
    public function schools(Request $request): JsonResponse
    {
        $program = $this->normalizeProgram($request->query('program'));
        $requestedBoId = strtoupper(trim((string) $request->query('bo_id', '')));
        $validBoIds = array_column($this->getCachedBranchOffices(), 'id');
        $selectedBoId = ($requestedBoId !== '' && in_array($requestedBoId, $validBoIds, true))
            ? $requestedBoId
            : '';

        return response()->json([
            'program' => $program,
            'boId' => $selectedBoId,
            'schools' => $selectedBoId !== '' ? $this->fetchSlimSchools($program, $selectedBoId) : [],
        ]);
    }

    /**
     * Store a new target school and initialize all 6 stage reports.
     */
    public function storeSchool(StoreSchoolRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $school = DB::transaction(function () use ($validated): School {
            $prefix = $validated['program'] === 'revitalisasi' ? 'REV' : 'IFP';
            $nextNumber = ((int) School::query()->max('id')) + 1;
            $code = sprintf('%s-%05d', $prefix, $nextNumber);
            while (School::query()->where('code', $code)->exists()) {
                $nextNumber++;
                $code = sprintf('%s-%05d', $prefix, $nextNumber);
            }

            $school = School::query()->create([
                'code' => $code,
                'program' => $validated['program'],
                'bo_id' => $validated['bo_id'],
                'nama_sekolah' => $validated['nama_sekolah'],
                'npsn' => $validated['npsn'],
                'provinsi' => $validated['provinsi'] ?? null,
                'kota' => $validated['kota'] ?? null,
                'kecamatan' => $validated['kecamatan'] ?? null,
                'desa' => $validated['desa'] ?? null,
                'jenjang' => $validated['jenjang'] ?? null,
                'last_reported_at' => now()->toDateString(),
            ]);

            foreach (array_keys(self::STAGE_SUB_STEPS) as $stageKey) {
                SchoolStageReport::query()->create([
                    'school_id' => $school->id,
                    'stage_key' => $stageKey,
                    'status' => 'belum_mulai',
                    'tanggal_mulai' => null,
                    'tanggal_selesai' => null,
                    'catatan' => '',
                    'sub_steps' => self::normalizeSubSteps($stageKey, []),
                ]);
            }

            return $school->load('stageReports');
        });

        Cache::forget(self::CACHE_KEY_PROGRAM_COUNTS);

        return response()->json([
            'school' => $this->formatSchool($school),
        ], 201);
    }

    /**
     * Update or create a specific stage report for a school.
     */
    public function updateStage(UpdateSchoolStageRequest $request, School $school, string $stageKey): JsonResponse
    {
        if (! array_key_exists($stageKey, self::STAGE_SUB_STEPS)) {
            return response()->json([
                'message' => 'Tahapan progres tidak valid.',
            ], 422);
        }

        $validated = $request->validated();

        DB::transaction(function () use ($school, $stageKey, $validated): void {
            $normalizedSubSteps = self::normalizeSubSteps($stageKey, $validated['sub_steps'] ?? []);

            SchoolStageReport::query()->updateOrCreate(
                [
                    'school_id' => $school->id,
                    'stage_key' => $stageKey,
                ],
                [
                    'status' => $validated['status'],
                    'tanggal_mulai' => $validated['tanggal_mulai'] ?: null,
                    'tanggal_selesai' => $validated['tanggal_selesai'] ?: null,
                    'catatan' => $validated['catatan'] ?? '',
                    'sub_steps' => $normalizedSubSteps,
                ]
            );

            $school->update([
                'last_reported_at' => now()->toDateString(),
            ]);
        });

        $school->load('stageReports');

        return response()->json([
            'school' => $this->formatSchool($school),
        ]);
    }

    /**
     * Format a school model with its 6 stage reports for the frontend.
     *
     * @return array<string, mixed>
     */
    private function formatSchool(School $school): array
    {
        $reportsByKey = $school->stageReports->keyBy('stage_key');
        $stages = [];

        foreach (array_keys(self::STAGE_SUB_STEPS) as $stageKey) {
            $report = $reportsByKey->get($stageKey);

            $stages[$stageKey] = [
                'status' => $report?->status ?? 'belum_mulai',
                'tanggalMulai' => $report?->tanggal_mulai?->format('Y-m-d') ?? '',
                'tanggalSelesai' => $report?->tanggal_selesai?->format('Y-m-d') ?? '',
                'catatan' => $report?->catatan ?? '',
                'subSteps' => self::normalizeSubSteps($stageKey, $report?->sub_steps ?? []),
            ];
        }

        return [
            'id' => (string) $school->id,
            'code' => $school->code,
            'program' => $school->program,
            'boId' => $school->bo_id,
            'namaSekolah' => $school->nama_sekolah,
            'npsn' => $school->npsn ?? '',
            'provinsi' => $school->provinsi ?? '',
            'kota' => $school->kota ?? '',
            'kecamatan' => $school->kecamatan ?? '',
            'desa' => $school->desa ?? '',
            'jenjang' => $school->jenjang ?? '',
            'updatedAt' => $school->last_reported_at?->format('Y-m-d') ?? '',
            'stages' => $stages,
        ];
    }

    /**
     * Normalize requested program identifier.
     */
    private function normalizeProgram(mixed $program): string
    {
        $value = strtolower(trim((string) $program));

        return in_array($value, ['revitalisasi', 'ifp'], true) ? $value : 'revitalisasi';
    }

    /**
     * Retrieve cached branch offices list from local cache or Supabase.
     *
     * @return array<int, array{id: string, name: string, am: string}>
     */
    private function getCachedBranchOffices(): array
    {
        return Cache::remember(self::CACHE_KEY_BRANCH_OFFICES, self::CACHE_TTL_SECONDS, function (): array {
            return DB::table('branch_offices')
                ->orderBy('bo_id')
                ->get(['bo_id', 'nama_bo', 'am'])
                ->map(fn (object $bo): array => [
                    'id' => $bo->bo_id,
                    'name' => $bo->nama_bo,
                    'am' => $bo->am ?? '',
                ])
                ->values()
                ->all();
        });
    }

    /**
     * Retrieve cached total school counts per program from local cache or Supabase.
     *
     * @return array{revitalisasi: int, ifp: int}
     */
    private function getCachedProgramCounts(): array
    {
        return Cache::remember(self::CACHE_KEY_PROGRAM_COUNTS, self::CACHE_TTL_SECONDS, function (): array {
            $counts = DB::table('schools')
                ->selectRaw('program, COUNT(*) as aggregate')
                ->groupBy('program')
                ->pluck('aggregate', 'program');

            return [
                'revitalisasi' => (int) ($counts['revitalisasi'] ?? 0),
                'ifp' => (int) ($counts['ifp'] ?? 0),
            ];
        });
    }

    /**
     * Fetch schools with existing stage reports in a single SQL round-trip and slim JSON format.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fetchSlimSchools(string $program, string $boId): array
    {
        $rows = DB::select(
            <<<'SQL'
            SELECT
                s.id,
                s.code,
                s.program,
                s.bo_id,
                s.nama_sekolah,
                s.npsn,
                s.provinsi,
                s.kota,
                s.kecamatan,
                s.desa,
                s.jenjang,
                TO_CHAR(s.last_reported_at, 'YYYY-MM-DD') AS updated_at,
                COALESCE(
                    (
                        SELECT json_agg(
                            json_build_object(
                                'stage_key', r.stage_key,
                                'status', r.status,
                                'tanggal_mulai', TO_CHAR(r.tanggal_mulai, 'YYYY-MM-DD'),
                                'tanggal_selesai', TO_CHAR(r.tanggal_selesai, 'YYYY-MM-DD'),
                                'catatan', r.catatan,
                                'sub_steps', r.sub_steps
                            )
                        )
                        FROM school_stage_reports r
                        WHERE r.school_id = s.id
                    ),
                    '[]'::json
                ) AS stage_reports
            FROM schools s
            WHERE s.program = ? AND s.bo_id = ?
            ORDER BY s.nama_sekolah
            SQL,
            [$program, $boId]
        );

        $formatted = [];

        foreach ($rows as $row) {
            $rawReports = json_decode((string) $row->stage_reports, true);
            $stages = [];

            if (is_array($rawReports)) {
                foreach ($rawReports as $report) {
                    $stageKey = $report['stage_key'] ?? '';
                    if ($stageKey === '' || ! isset(self::STAGE_SUB_STEPS[$stageKey])) {
                        continue;
                    }

                    $subSteps = is_array($report['sub_steps'] ?? null) ? $report['sub_steps'] : [];

                    $stages[$stageKey] = [
                        'status' => $report['status'] ?? 'belum_mulai',
                        'tanggalMulai' => $report['tanggal_mulai'] ?? '',
                        'tanggalSelesai' => $report['tanggal_selesai'] ?? '',
                        'catatan' => $report['catatan'] ?? '',
                        'subSteps' => self::normalizeSubSteps($stageKey, $subSteps),
                    ];
                }
            }

            $formatted[] = [
                'id' => (string) $row->id,
                'code' => $row->code,
                'program' => $row->program,
                'boId' => $row->bo_id,
                'namaSekolah' => $row->nama_sekolah,
                'npsn' => $row->npsn ?? '',
                'provinsi' => $row->provinsi ?? '',
                'kota' => $row->kota ?? '',
                'kecamatan' => $row->kecamatan ?? '',
                'desa' => $row->desa ?? '',
                'jenjang' => $row->jenjang ?? '',
                'updatedAt' => $row->updated_at ?? '',
                'stages' => $stages === [] ? new stdClass : $stages,
            ];
        }

        return $formatted;
    }

    /**
     * Normalize sub-step statuses for a stage into canonical display labels (or legacy keys on rollback).
     *
     * @param  array<string, mixed>  $rawSubSteps
     * @return array<string, string>
     */
    public static function normalizeSubSteps(string $stageKey, array $rawSubSteps, bool $toLegacy = false): array
    {
        $mapping = self::STAGE_SUB_STEPS[$stageKey] ?? [];
        $normalized = [];

        foreach ($mapping as $legacyKey => $displayLabel) {
            $value = $rawSubSteps[$displayLabel] ?? $rawSubSteps[$legacyKey] ?? 'belum_mulai';
            $targetKey = $toLegacy ? $legacyKey : $displayLabel;
            $normalized[$targetKey] = is_string($value) && $value !== '' ? $value : 'belum_mulai';
        }

        return $normalized;
    }

    /**
     * Ping the Supabase PostgreSQL database directly without local caching.
     */
    public static function pingSupabaseDatabase(): float
    {
        $startedAt = microtime(true);

        DB::connection('pgsql')
            ->table('branch_offices')
            ->limit(1)
            ->value('bo_id');

        return round((microtime(true) - $startedAt) * 1000, 1);
    }

    /**
     * Lightweight health endpoint to keep the Supabase database active.
     */
    public function healthSupabase(Request $request): JsonResponse
    {
        $expectedToken = trim((string) config('services.supabase.keep_alive_token', ''));

        if ($expectedToken !== '') {
            $providedToken = (string) (
                $request->bearerToken()
                ?: $request->header('X-Keep-Alive-Token')
                ?: $request->query('token', '')
            );

            if ($providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
                return response()->json([
                    'status' => 'unauthorized',
                    'message' => 'Token keep-alive tidak valid.',
                ], 401);
            }
        }

        try {
            $latencyMs = self::pingSupabaseDatabase();

            return response()->json([
                'status' => 'ok',
                'database' => 'connected',
                'latencyMs' => $latencyMs,
                'checkedAt' => now()->toIso8601String(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Supabase keep-alive ping failed.', [
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'database' => 'disconnected',
                'checkedAt' => now()->toIso8601String(),
            ], 503);
        }
    }
}
