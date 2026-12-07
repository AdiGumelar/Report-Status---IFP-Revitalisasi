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
        Schema::create('schools', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('program', 32)->index();
            $table->string('bo_id', 16)->index();
            $table->string('nama_sekolah', 180);
            $table->string('npsn', 32)->index();
            $table->string('kota', 120)->nullable();
            $table->string('nilai_program', 120)->nullable();
            $table->date('last_reported_at')->nullable();
            $table->timestamps();

            $table->foreign('bo_id')
                ->references('bo_id')
                ->on('branch_offices')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->index(['program', 'bo_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schools');
    }
};
