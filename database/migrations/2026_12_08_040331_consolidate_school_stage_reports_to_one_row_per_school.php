<?php

use App\Http\Controllers\Api\StatusReportController;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $rowsBySchool = DB::table('school_stage_reports')
            ->orderBy('id')
            ->get()
            ->groupBy('school_id');

        foreach ($rowsBySchool as $schoolId => $rows) {
            $primaryId = (int) $rows->first()->id;
            $stagesPayload = [];

            foreach ($rows as $row) {
                $stageKey = (string) ($row->stage_key ?? '');
                if (! array_key_exists($stageKey, StatusReportController::STAGE_SUB_STEPS)) {
                    continue;
                }

                $rawSubSteps = is_string($row->sub_steps)
                    ? (json_decode($row->sub_steps, true) ?? [])
                    : [];

                $entry = StatusReportController::buildSparseStageEntry(
                    $stageKey,
                    (string) ($row->status ?? 'belum_mulai'),
                    $row->tanggal_mulai !== null ? substr((string) $row->tanggal_mulai, 0, 10) : null,
                    $row->tanggal_selesai !== null ? substr((string) $row->tanggal_selesai, 0, 10) : null,
                    $row->catatan,
                    is_array($rawSubSteps) ? $rawSubSteps : []
                );

                if ($entry !== null) {
                    $stagesPayload[$stageKey] = $entry;
                }
            }

            $orderedPayload = [];
            foreach (array_keys(StatusReportController::STAGE_SUB_STEPS) as $stageKey) {
                if (isset($stagesPayload[$stageKey])) {
                    $orderedPayload[$stageKey] = $stagesPayload[$stageKey];
                }
            }

            $otherIds = $rows->skip(1)->pluck('id')->all();
            if ($otherIds !== []) {
                DB::table('school_stage_reports')->whereIn('id', $otherIds)->delete();
            }

            if ($orderedPayload === []) {
                DB::table('school_stage_reports')->where('id', $primaryId)->delete();

                continue;
            }

            $summary = StatusReportController::summarizeSchoolStages($orderedPayload);

            DB::table('school_stage_reports')
                ->where('id', $primaryId)
                ->update([
                    'status' => $summary['status'],
                    'tanggal_mulai' => $summary['tanggal_mulai'],
                    'tanggal_selesai' => $summary['tanggal_selesai'],
                    'catatan' => $summary['catatan'],
                    'sub_steps' => json_encode($orderedPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]);
        }

        Schema::table('school_stage_reports', function (Blueprint $table): void {
            $table->dropUnique(['school_id', 'stage_key']);
            $table->dropColumn('stage_key');
            $table->unique('school_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $existingRows = DB::table('school_stage_reports')->orderBy('id')->get();

        Schema::table('school_stage_reports', function (Blueprint $table): void {
            $table->dropUnique(['school_id']);
            $table->string('stage_key', 32)->default('proposal');
        });

        foreach ($existingRows as $row) {
            $stagesPayload = is_string($row->sub_steps)
                ? (json_decode($row->sub_steps, true) ?? [])
                : [];

            DB::table('school_stage_reports')->where('id', $row->id)->delete();

            if (! is_array($stagesPayload)) {
                continue;
            }

            foreach ($stagesPayload as $stageKey => $stageData) {
                if (! is_string($stageKey) || ! is_array($stageData)) {
                    continue;
                }

                DB::table('school_stage_reports')->insert([
                    'school_id' => $row->school_id,
                    'stage_key' => $stageKey,
                    'status' => (string) ($stageData['status'] ?? 'belum_mulai'),
                    'tanggal_mulai' => $stageData['tanggal_mulai'] ?? null,
                    'tanggal_selesai' => $stageData['tanggal_selesai'] ?? null,
                    'catatan' => (string) ($stageData['catatan'] ?? ''),
                    'sub_steps' => json_encode(
                        StatusReportController::normalizeSubSteps(
                            $stageKey,
                            is_array($stageData['sub_steps'] ?? null) ? $stageData['sub_steps'] : []
                        ),
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    ),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
        }

        Schema::table('school_stage_reports', function (Blueprint $table): void {
            $table->unique(['school_id', 'stage_key']);
        });
    }
};
