<?php

namespace App\UseCases\AcademicPeriods;

use App\Enums\AcademicPeriodStatus;
use App\Enums\PreEnrollmentWindowType;
use App\Models\AcademicPeriod;
use App\Models\Campus;
use App\Models\User;
use App\Services\AcademicProcessLock;
use App\Services\CampusContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManageAcademicPeriod
{
    public function __construct(private readonly AcademicProcessLock $lock) {}

    /** @param array<string, mixed> $data */
    public function save(array $data, User $actor, ?AcademicPeriod $period = null, ?Campus $campus = null): AcademicPeriod
    {
        if (array_key_exists('campus_id', $data) || array_key_exists('campus', $data)) {
            $field = array_key_exists('campus_id', $data) ? 'campus_id' : 'campus';
            throw ValidationException::withMessages([$field => 'La sede del periodo la determina el contexto administrativo.']);
        }

        $campus ??= app(CampusContext::class)->central();

        return $this->lock->transaction(function () use ($data, $actor, $period, $campus): AcademicPeriod {
            $current = $period === null ? null : AcademicPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($current !== null && $current->campus_id !== $campus->id) {
                abort(404);
            }
            $base = $current?->only(['codigo', 'estado']) ?? [];
            if ($current !== null) {
                $base += [
                    'fecha_inicio' => $current->fecha_inicio->toDateString(),
                    'fecha_fin' => $current->fecha_fin->toDateString(),
                ];
            }
            $merged = array_replace($base, $data);
            Validator::make($merged, [
                'codigo' => ['required', 'string', 'max:20', Rule::unique('academic_periods', 'codigo')->where('campus_id', $campus->id)->ignore($current?->id)],
                'fecha_inicio' => ['required', 'date_format:Y-m-d'],
                'fecha_fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio'],
                'estado' => ['required', Rule::enum(AcademicPeriodStatus::class)],
            ])->validate();

            if ($current !== null && ($current->academicHistories()->exists() || $current->preEnrollmentRequests()->exists() || $current->windows()->exists()) &&
                ($current->codigo !== $merged['codigo'] || $current->fecha_inicio->toDateString() !== $merged['fecha_inicio'] || $current->fecha_fin->toDateString() !== $merged['fecha_fin'])) {
                throw ValidationException::withMessages(['period' => 'Un período referenciado conserva código y fechas de clases. Puede administrar su estado y añadir ventanas.']);
            }

            $tz = config('academic.timezone');
            $nowLocal = CarbonImmutable::now($tz);

            $targetStatus = $merged['estado'] instanceof AcademicPeriodStatus
                ? $merged['estado']
                : AcademicPeriodStatus::from((string) $merged['estado']);

            if ($targetStatus === AcademicPeriodStatus::PREMATRICULA) {
                $merged['fecha_inicio_prematricula'] ??= ($current === null ? null : $current->fecha_inicio_prematricula) ?? $nowLocal->toDateString();
                $merged['fecha_fin_prematricula'] ??= ($current === null ? null : $current->fecha_fin_prematricula) ?? $merged['fecha_fin'];
            }

            if ($current === null) {
                $saved = AcademicPeriod::create($merged + ['campus_id' => $campus->id, 'created_by' => $actor->id, 'updated_by' => $actor->id]);
            } else {
                $current->fill($merged + ['updated_by' => $actor->id])->save();
                $saved = $current->refresh();
            }

            if ($saved->estado === AcademicPeriodStatus::PREMATRICULA && ! $saved->windows()->exists()) {
                $endLocal = CarbonImmutable::parse($saved->fecha_fin_prematricula, $tz)->endOfDay();

                $saved->windows()->create([
                    'tipo' => PreEnrollmentWindowType::ORDINARIA,
                    'fecha_inicio' => $nowLocal->utc(),
                    'fecha_fin' => $endLocal->utc(),
                    'motivo' => 'Apertura automática al habilitar período en prematrícula',
                    'created_by' => $actor->id,
                    'timezone' => $tz,
                    'origen' => 'SISTEMA',
                ]);
            }

            return $saved;
        });
    }

    public function delete(AcademicPeriod $period, ?Campus $campus = null): void
    {
        $campus ??= app(CampusContext::class)->central();
        $this->lock->transaction(function () use ($period, $campus): void {
            $current = AcademicPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($current->campus_id !== $campus->id) {
                abort(404);
            }
            if ($current->windows()->exists() || $current->academicHistories()->exists() || $current->preEnrollmentRequests()->exists()) {
                abort(409, 'No se puede eliminar un período referenciado.');
            }
            $current->delete();
        });
    }
}
