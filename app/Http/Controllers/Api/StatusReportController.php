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

            $school->setRelation('stageReport', null);

            return $school;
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
            $report = SchoolStageReport::query()
                ->where('school_id', $school->id)
                ->lockForUpdate()
                ->first();

            $stagesPayload = is_array($report?->sub_steps) ? $report->sub_steps : [];
            $entry = self::buildSparseStageEntry(
                $stageKey,
                $validated['status'],
                $validated['tanggal_mulai'] ?: null,
                $validated['tanggal_selesai'] ?: null,
                $validated['catatan'] ?? '',
                $validated['sub_steps'] ?? []
            );

            if ($entry === null) {
                unset($stagesPayload[$stageKey]);
            } else {
                $stagesPayload[$stageKey] = $entry;
            }

            // Keep stages in canonical order for predictable dashboard JSON inspection.
            $orderedPayload = [];
            foreach (array_keys(self::STAGE_SUB_STEPS) as $orderedKey) {
                if (isset($stagesPayload[$orderedKey]) && is_array($stagesPayload[$orderedKey])) {
                    $orderedPayload[$orderedKey] = $stagesPayload[$orderedKey];
                }
            }

            if ($orderedPayload === []) {
                $report?->delete();
            } else {
                $summary = self::summarizeSchoolStages(
                    $orderedPayload,
                    trim((string) ($validated['catatan'] ?? ''))
                );

                SchoolStageReport::query()->updateOrCreate(
                    ['school_id' => $school->id],
                    [
                        'status' => $summary['status'],
                        'tanggal_mulai' => $summary['tanggal_mulai'],
                        'tanggal_selesai' => $summary['tanggal_selesai'],
                        'catatan' => $summary['catatan'],
                        'sub_steps' => $orderedPayload,
                    ]
                );
            }

            $school->update([
                'last_reported_at' => now()->toDateString(),
            ]);
        });

        $school->load('stageReport');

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
        $rawPayload = is_array($school->stageReport?->sub_steps) ? $school->stageReport->sub_steps : [];
        $stages = self::hydrateStages($rawPayload, includeAllStages: true);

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
                r.sub_steps AS stage_payload
            FROM schools s
            LEFT JOIN school_stage_reports r ON r.school_id = s.id
            WHERE s.program = ? AND s.bo_id = ?
            ORDER BY s.nama_sekolah
            SQL,
            [$program, $boId]
        );

        $formatted = [];

        foreach ($rows as $row) {
            $rawPayload = is_string($row->stage_payload)
                ? json_decode($row->stage_payload, true)
                : null;
            $stages = self::hydrateStages(is_array($rawPayload) ? $rawPayload : [], includeAllStages: false);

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
     * Build a compact sparse stage payload entry, returning null when a stage has no reported data.
     *
     * @param  array<string, mixed>  $rawSubSteps
     * @return array<string, mixed>|null
     */
    public static function buildSparseStageEntry(
        string $stageKey,
        string $status,
        ?string $tanggalMulai,
        ?string $tanggalSelesai,
        ?string $catatan,
        array $rawSubSteps
    ): ?array {
        $normalizedSubSteps = self::normalizeSubSteps($stageKey, $rawSubSteps);
        $cleanStart = trim((string) $tanggalMulai);
        $cleanEnd = trim((string) $tanggalSelesai);
        $cleanNote = trim((string) $catatan);

        $hasNonDefaultSubStep = false;
        foreach ($normalizedSubSteps as $subStatus) {
            if ($subStatus !== 'belum_mulai') {
                $hasNonDefaultSubStep = true;
                break;
            }
        }

        if (
            $status === 'belum_mulai'
            && $cleanStart === ''
            && $cleanEnd === ''
            && $cleanNote === ''
            && ! $hasNonDefaultSubStep
        ) {
            return null;
        }

        $entry = ['status' => $status];

        if ($cleanStart !== '') {
            $entry['tanggal_mulai'] = $cleanStart;
        }

        if ($cleanEnd !== '') {
            $entry['tanggal_selesai'] = $cleanEnd;
        }

        if ($cleanNote !== '') {
            $entry['catatan'] = $cleanNote;
        }

        $entry['sub_steps'] = $normalizedSubSteps;

        return $entry;
    }

    /**
     * Compute overall school summary fields from the consolidated stage payload.
     *
     * @param  array<string, array<string, mixed>>  $stagesPayload
     * @return array{status: string, tanggal_mulai: ?string, tanggal_selesai: ?string, catatan: string}
     */
    public static function summarizeSchoolStages(array $stagesPayload, string $preferredNote = ''): array
    {
        $completedCount = 0;
        $hasIssue = false;
        $hasProgress = false;
        $minStart = null;
        $maxEnd = null;
        $fallbackNote = '';

        foreach (array_keys(self::STAGE_SUB_STEPS) as $stageKey) {
            $stage = $stagesPayload[$stageKey] ?? null;
            if (! is_array($stage)) {
                continue;
            }

            $stageStatus = (string) ($stage['status'] ?? 'belum_mulai');
            if ($stageStatus === 'selesai') {
                $completedCount++;
                $hasProgress = true;
            } elseif ($stageStatus === 'kendala') {
                $hasIssue = true;
                $hasProgress = true;
            } elseif ($stageStatus === 'proses') {
                $hasProgress = true;
            }

            $start = trim((string) ($stage['tanggal_mulai'] ?? ''));
            if ($start !== '' && ($minStart === null || $start < $minStart)) {
                $minStart = $start;
            }

            $end = trim((string) ($stage['tanggal_selesai'] ?? ''));
            if ($end !== '' && ($maxEnd === null || $end > $maxEnd)) {
                $maxEnd = $end;
            }

            $note = trim((string) ($stage['catatan'] ?? ''));
            if ($note !== '' && $fallbackNote === '') {
                $fallbackNote = $note;
            }
        }

        $overallStatus = 'belum_mulai';
        if ($completedCount === count(self::STAGE_SUB_STEPS)) {
            $overallStatus = 'selesai';
        } elseif ($hasIssue) {
            $overallStatus = 'kendala';
        } elseif ($hasProgress) {
            $overallStatus = 'proses';
        }

        return [
            'status' => $overallStatus,
            'tanggal_mulai' => $minStart,
            'tanggal_selesai' => $overallStatus === 'selesai' ? $maxEnd : null,
            'catatan' => $preferredNote !== '' ? $preferredNote : $fallbackNote,
        ];
    }

    /**
     * Hydrate frontend stage structure from consolidated JSON payload.
     *
     * @param  array<string, mixed>  $stagesPayload
     * @return array<string, array<string, mixed>>
     */
    private static function hydrateStages(array $stagesPayload, bool $includeAllStages): array
    {
        $stages = [];

        foreach (array_keys(self::STAGE_SUB_STEPS) as $stageKey) {
            $stageData = $stagesPayload[$stageKey] ?? null;
            if (! $includeAllStages && ! is_array($stageData)) {
                continue;
            }

            $stageArray = is_array($stageData) ? $stageData : [];
            $rawSubSteps = is_array($stageArray['sub_steps'] ?? null) ? $stageArray['sub_steps'] : [];

            $stages[$stageKey] = [
                'status' => (string) ($stageArray['status'] ?? 'belum_mulai'),
                'tanggalMulai' => (string) ($stageArray['tanggal_mulai'] ?? ''),
                'tanggalSelesai' => (string) ($stageArray['tanggal_selesai'] ?? ''),
                'catatan' => (string) ($stageArray['catatan'] ?? ''),
                'subSteps' => self::normalizeSubSteps($stageKey, $rawSubSteps),
            ];
        }

        return $stages;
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
