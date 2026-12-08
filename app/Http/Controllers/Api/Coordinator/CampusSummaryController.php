<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Enums\PreEnrollmentStatus;
use App\Enums\RecordStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CampusSummaryRequest;
use App\Models\AcademicPeriod;
use App\Models\Campus;
use App\Models\Student;
use App\Services\CampusContext;
use App\Services\CurrentPreEnrollmentPeriod;
use DomainException;
use Illuminate\Http\JsonResponse;

class CampusSummaryController extends Controller
{
    public function __invoke(CampusSummaryRequest $request, CampusContext $campuses, CurrentPreEnrollmentPeriod $currentPeriod): JsonResponse
    {
        $campus = $campuses->fromRequest($request);
        $period = isset($request->validated()['academic_period_id'])
            ? AcademicPeriod::query()->where('campus_id', $campus->id)->findOrFail($request->integer('academic_period_id'))
            : $this->currentPeriod($campus, $currentPeriod);
        $students = Student::query()->where('campus_id', $campus->id);

        return response()->json(['data' => [
            'sede' => $this->campusData($campus),
            'periodo' => $period === null ? null : [
                'id' => $period->id, 'codigo' => $period->codigo, 'estado' => $period->estado->value,
                'fecha_inicio' => $period->fecha_inicio->toDateString(), 'fecha_fin' => $period->fecha_fin->toDateString(),
            ],
            'periodo_disponible' => $period !== null,
            'estudiantes_registrados' => (clone $students)->count(),
            'estudiantes_activos' => (clone $students)->where('estado', RecordStatus::ACTIVO)->count(),
            'estudiantes_inactivos' => (clone $students)->where('estado', RecordStatus::INACTIVO)->count(),
            'prematriculas_enviadas' => $period === null ? null : $this->requestStudents($campus, $period, fn ($query) => $query->where('estado', PreEnrollmentStatus::ENVIADA)),
            'borradores' => $period === null ? null : $this->requestStudents($campus, $period, fn ($query) => $query->where('estado', PreEnrollmentStatus::BORRADOR)->whereNull('correction_window_id')->whereNull('current_revision_id')),
            'corrigiendo_prematricula_enviada' => $period === null ? null : $this->requestStudents($campus, $period, fn ($query) => $query->where('estado', PreEnrollmentStatus::BORRADOR)->whereNotNull('correction_window_id')->whereNotNull('current_revision_id')),
            'activos_sin_prematricula_registrada' => $period === null ? null : (clone $students)->where('estado', RecordStatus::ACTIVO)
                ->whereDoesntHave('preEnrollmentRequests', fn ($query) => $query->where('academic_period_id', $period->id))->count(),
        ]]);
    }

    private function currentPeriod(Campus $campus, CurrentPreEnrollmentPeriod $currentPeriod): ?AcademicPeriod
    {
        try {
            return $currentPeriod->get($campus);
        } catch (DomainException) {
            return null;
        }
    }

    private function requestStudents(Campus $campus, AcademicPeriod $period, callable $filter): int
    {
        $studentIds = $campus->students()->whereHas('preEnrollmentRequests', function ($requests) use ($period, $filter): void {
            $requests->where('academic_period_id', $period->id);
            $filter($requests);
        })->distinct()->pluck('students.id');

        return $studentIds->count();
    }

    /** @return array{id: int, codigo: string, nombre: string} */
    private function campusData(Campus $campus): array
    {
        return ['id' => $campus->id, 'codigo' => $campus->codigo->value, 'nombre' => $campus->nombre];
    }
}
