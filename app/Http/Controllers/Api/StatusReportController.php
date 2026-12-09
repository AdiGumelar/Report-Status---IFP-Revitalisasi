<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSchoolRequest;
use App\Http\Requests\UpdateSchoolReportRequest;
use App\Models\School;
use App\Models\SchoolStageReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class StatusReportController extends Controller
{
    public const CACHE_KEY_BRANCH_OFFICES = 'status_report:branch_offices';

    public const CACHE_KEY_PROGRAM_COUNTS = 'status_report:program_counts';

    private const CACHE_TTL_SECONDS = 3600;

    /**
     * Canonical 6 BO monitoring questions stored directly as JSON keys in school_stage_reports.sub_steps.
     *
     * @var array<int, string>
     */
    public const REPORT_QUESTIONS = [
        'Apakah proposal sudah tersampaikan?',
        'Apakah sekolah sudah membuat ARKAS?',
        'Apakah barang yang kita tawarkan masuk ke dalam ARKAS sekolah?',
        'Apakah sudah PO?',
        'Apakah sudah terkirim barang?',
        'Apakah sudah terbayar?',
    ];

    /**
     * Allowed answer labels for each BO monitoring question.
     *
     * @var array<int, string>
     */
    public const ANSWER_OPTIONS = ['Belum', 'Proses', 'Sudah', 'Kendala'];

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
     * Update or create the consolidated 6-question status report for a school.
     */
    public function updateReport(UpdateSchoolReportRequest $request, School $school): JsonResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($school, $validated): void {
            $answers = self::normalizeAnswers($validated['answers'] ?? []);
            $status = self::deriveSummaryStatus($answers);

            if ($status === 'belum_mulai') {
                SchoolStageReport::query()->where('school_id', $school->id)->delete();
            } else {
                SchoolStageReport::query()->updateOrCreate(
                    ['school_id' => $school->id],
                    [
                        'status' => $status,
                        'tanggal_mulai' => null,
                        'tanggal_selesai' => null,
                        'catatan' => '',
                        'sub_steps' => $answers,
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
     * Format a school model with its 6-question report for the frontend.
     *
     * @return array<string, mixed>
     */
    private function formatSchool(School $school): array
    {
        $reportModel = $school->stageReport;
        $rawAnswers = is_array($reportModel?->sub_steps) ? $reportModel->sub_steps : [];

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
            'report' => [
                'status' => $reportModel?->status ?? 'belum_mulai',
                'answers' => self::normalizeAnswers($rawAnswers),
            ],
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
                r.status AS report_status,
                r.sub_steps AS report_answers
            FROM schools s
            LEFT JOIN school_stage_reports r ON r.school_id = s.id
            WHERE s.program = ? AND s.bo_id = ?
            ORDER BY s.nama_sekolah
            SQL,
            [$program, $boId]
        );

        $formatted = [];

        foreach ($rows as $row) {
            $rawAnswers = is_string($row->report_answers)
                ? json_decode($row->report_answers, true)
                : null;
            $hasReport = $row->report_status !== null || is_array($rawAnswers);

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
                'report' => $hasReport ? [
                    'status' => (string) ($row->report_status ?? 'belum_mulai'),
                    'answers' => self::normalizeAnswers(is_array($rawAnswers) ? $rawAnswers : []),
                ] : null,
            ];
        }

        return $formatted;
    }

    /**
     * Normalize 6 BO monitoring answers into canonical question keys and valid option values.
     *
     * @param  array<string, mixed>  $rawAnswers
     * @return array<string, string>
     */
    public static function normalizeAnswers(array $rawAnswers): array
    {
        $normalized = [];

        foreach (self::REPORT_QUESTIONS as $question) {
            $value = $rawAnswers[$question] ?? 'Belum';
            $normalized[$question] = in_array($value, self::ANSWER_OPTIONS, true) ? $value : 'Belum';
        }

        return $normalized;
    }

    /**
     * Derive summary status code from the 6 monitoring question answers.
     *
     * @param  array<string, string>  $answers
     */
    public static function deriveSummaryStatus(array $answers): string
    {
        $values = array_values($answers);
        $sudahCount = count(array_filter($values, fn (string $val): bool => $val === 'Sudah'));

        if ($sudahCount === count(self::REPORT_QUESTIONS)) {
            return 'selesai';
        }

        if (in_array('Kendala', $values, true)) {
            return 'kendala';
        }

        if ($sudahCount > 0 || in_array('Proses', $values, true)) {
            return 'proses';
        }

        return 'belum_mulai';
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
