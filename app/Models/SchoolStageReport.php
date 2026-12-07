<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'school_id',
    'stage_key',
    'status',
    'tanggal_mulai',
    'tanggal_selesai',
    'catatan',
    'sub_steps',
])]
class SchoolStageReport extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date:Y-m-d',
            'tanggal_selesai' => 'date:Y-m-d',
            'sub_steps' => 'array',
        ];
    }

    /**
     * Get the school that owns this stage report.
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
