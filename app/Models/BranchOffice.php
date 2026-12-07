<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['bo_id', 'nama_bo', 'am'])]
class BranchOffice extends Model
{
    /**
     * Get the schools belonging to this branch office.
     */
    public function schools(): HasMany
    {
        return $this->hasMany(School::class, 'bo_id', 'bo_id');
    }
}
