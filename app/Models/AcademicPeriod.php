<?php

namespace App\Models;

use App\Enums\AcademicPeriodStatus;
use App\Enums\CampusCode;
use Carbon\CarbonImmutable;
use Database\Factories\AcademicPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['campus_id', 'codigo', 'fecha_inicio', 'fecha_fin', 'fecha_inicio_prematricula', 'fecha_fin_prematricula', 'estado', 'created_by', 'updated_by'])]
class AcademicPeriod extends Model
{
    /** @use HasFactory<AcademicPeriodFactory> */
    use HasFactory;

    /** @return BelongsTo<Campus, $this> */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'fecha_inicio_prematricula' => 'datetime',
            'fecha_fin_prematricula' => 'datetime',
            'estado' => AcademicPeriodStatus::class,
        ];
    }

    /** Compatibility bridge for existing internal seeders using the legacy fields on creation only. */
    protected static function booted(): void
    {
        static::creating(function (self $period): void {
            if ($period->campus_id === null) {
                $period->campus_id = Campus::query()->where('codigo', CampusCode::CENTRAL->value)->value('id');
            }
        });

        static::created(function (self $period): void {
            if ($period->fecha_inicio_prematricula !== null && $period->fecha_fin_prematricula !== null &&
                $period->fecha_inicio_prematricula->lt($period->fecha_fin_prematricula)) {
                $period->windows()->create([
                    'tipo' => 'ORDINARIA',
                    'fecha_inicio' => CarbonImmutable::parse($period->getAttributes()['fecha_inicio_prematricula'], config('academic.legacy_timezone'))->utc(),
                    'fecha_fin' => CarbonImmutable::parse($period->getAttributes()['fecha_fin_prematricula'], config('academic.legacy_timezone'))->utc(),
                    'motivo' => 'Compatibilidad de creación con fechas heredadas; autor original no registrado.',
                    'timezone' => config('academic.legacy_timezone'), 'origen' => 'MIGRACION', 'created_by' => null,
                ]);
            }
        });
    }

    /** @return HasMany<PreEnrollmentWindow, $this> */
    public function windows(): HasMany
    {
        return $this->hasMany(PreEnrollmentWindow::class);
    }

    /** @return HasMany<AcademicHistory, $this> */
    public function academicHistories(): HasMany
    {
        return $this->hasMany(AcademicHistory::class);
    }

    /** @return HasMany<PreEnrollmentRequest, $this> */
    public function preEnrollmentRequests(): HasMany
    {
        return $this->hasMany(PreEnrollmentRequest::class);
    }
}
