<?php

use App\Http\Controllers\Api\StatusReportController;
use App\Models\SchoolStageReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->transformSubSteps(toLegacy: false);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->transformSubSteps(toLegacy: true);
    }

    /**
     * Convert stored sub_steps keys between legacy identifiers and display labels.
     */
    private function transformSubSteps(bool $toLegacy): void
    {
        DB::transaction(function () use ($toLegacy): void {
            SchoolStageReport::query()
                ->orderBy('id')
                ->chunkById(500, function ($reports) use ($toLegacy): void {
                    foreach ($reports as $report) {
                        if (! array_key_exists($report->stage_key, StatusReportController::STAGE_SUB_STEPS)) {
                            continue;
                        }

                        $current = is_array($report->sub_steps) ? $report->sub_steps : [];
                        $normalized = StatusReportController::normalizeSubSteps(
                            $report->stage_key,
                            $current,
                            $toLegacy
                        );

                        if ($current === $normalized) {
                            continue;
                        }

                        $report->timestamps = false;
                        $report->sub_steps = $normalized;
                        $report->save();
                    }
                });
        });
    }
};
