<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('school_stage_reports')->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Legacy milestone format data is superseded by the 6-question checklist format.
    }
};
