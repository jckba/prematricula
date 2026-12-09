<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AcademicConsultationRequest;
use App\Http\Resources\AcademicHistoryResource;
use App\Http\Resources\AcademicPreEnrollmentResource;
use App\Http\Resources\StudentAcademicResource;
use App\Models\AcademicPeriod;
use App\Models\Student;
use App\Services\CampusContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AcademicConsultationController extends Controller
{
    public function index(AcademicConsultationRequest $request, CampusContext $campuses): AnonymousResourceCollection
    {
        $query = Student::query()->where('campus_id', $campuses->fromRequest($request)->id)
            ->select('id', 'campus_id', 'codigo_universitario', 'nombres', 'apellidos', 'estado', 'creditos_maximos')->with('campus');
        if ($request->has('codigo_universitario')) {
            $query->where('codigo_universitario', $request->validated('codigo_universitario'));
        }
        if ($request->has('q')) {
            $pattern = '%'.addcslashes($request->validated('q'), '\\%_').'%';
            $query->where(fn (Builder $search) => $search->whereLike('codigo_universitario', $pattern)
                ->orWhereLike(DB::raw("concat_ws(' ', nombres, apellidos)"), $pattern));
        }
        if ($request->has('estado')) {
            $query->where('estado', $request->validated('estado'));
        }

        return StudentAcademicResource::collection($query
            ->orderBy($request->validated('sort', 'codigo_universitario'), $request->validated('direction', 'asc'))
            ->orderBy('id')->paginate($request->integer('per_page', 20))->withQueryString());
    }

    public function show(AcademicConsultationRequest $request, Student $student, CampusContext $campuses): JsonResponse
    {
        $campus = $campuses->fromRequest($request);
        abort_unless($student->campus_id === $campus->id, 404);
        $period = AcademicPeriod::findOrFail($request->integer('academic_period_id'));
        abort_unless($period->campus_id === $campus->id, 404);
        $histories = $student->academicHistories()->with(['course:id,codigo,nombre', 'academicPeriod:id,codigo,campus_id', 'academicPeriod.campus'])
            ->whereHas('academicPeriod', fn (Builder $query) => $query->where('campus_id', $campus->id)->where('fecha_inicio', '<', $period->fecha_inicio->toDateString()))
            ->orderByDesc(AcademicPeriod::query()->select('fecha_inicio')->whereColumn('academic_periods.id', 'academic_histories.academic_period_id'))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20))->withQueryString();
        $pagination = $histories->toArray();
        unset($pagination['data']);
        $enrollment = $student->preEnrollmentRequests()->where('academic_period_id', $period->id)
            ->with(['currentRevision:id,pre_enrollment_request_id,revision_number,submitted_at,snapshot',
                'academicValidation', 'details.course:id,codigo,nombre,creditos'])->first();

        return response()->json(['data' => [
            'estudiante' => new StudentAcademicResource($student->load('campus')),
            'periodo' => ['id' => $period->id, 'codigo' => $period->codigo, 'sede' => ['id' => $campus->id, 'codigo' => $campus->codigo->value, 'nombre' => $campus->nombre]],
            'historial_academico' => ['data' => AcademicHistoryResource::collection($histories->items()), 'paginacion' => $pagination],
            'prematricula' => $enrollment === null ? null : new AcademicPreEnrollmentResource($enrollment),
        ]]);
    }
}
