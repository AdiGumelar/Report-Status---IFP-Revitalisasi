<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'code',
    'program',
    'bo_id',
    'nama_sekolah',
    'npsn',
    'provinsi',
    'kota',
    'kecamatan',
    'desa',
    'jenjang',
    'last_reported_at',
])]
class School extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_reported_at' => 'date:Y-m-d',
        ];
    }

    /**
     * Get the branch office that owns the school.
     */
    public function branchOffice(): BelongsTo
    {
        return $this->belongsTo(BranchOffice::class, 'bo_id', 'bo_id');
    }

    /**
     * Get the consolidated stage report for this school.
     */
    public function stageReport(): HasOne
    {
        return $this->hasOne(SchoolStageReport::class);
    }
}
