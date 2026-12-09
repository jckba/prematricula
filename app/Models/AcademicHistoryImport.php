<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property int $campus_id */
#[Fillable(['created_by', 'campus_id', 'sha256', 'motivo', 'summary'])]
class AcademicHistoryImport extends Model
{
    protected function casts(): array
    {
        return ['summary' => 'array'];
    }

    /** @return BelongsTo<Campus, $this> */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /** @return HasMany<AcademicHistoryChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(AcademicHistoryChange::class);
    }
}
