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
            $table->string('npsn', 32)->nullable()->change();
            $table->string('provinsi', 120)->nullable()->after('bo_id');
            $table->string('kecamatan', 120)->nullable()->after('kota');
            $table->string('desa', 120)->nullable()->after('kecamatan');
            $table->string('jenjang', 32)->nullable()->index()->after('desa');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table): void {
            $table->dropIndex(['jenjang']);
            $table->dropColumn(['provinsi', 'kecamatan', 'desa', 'jenjang']);
            $table->string('npsn', 32)->nullable(false)->change();
        });
    }
};
