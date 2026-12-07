<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->index(['program', 'bo_id', 'nama_sekolah'], 'schools_program_bo_nama_index');
            $table->dropIndex('schools_program_bo_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->index(['program', 'bo_id'], 'schools_program_bo_id_index');
            $table->dropIndex('schools_program_bo_nama_index');
        });
    }
};
