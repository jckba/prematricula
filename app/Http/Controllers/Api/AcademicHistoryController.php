<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\AcademicHistoryResource;
use App\Models\AcademicHistory;
use App\Models\AcademicPeriod;
use App\Services\CampusContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AcademicHistoryController extends Controller
{
    public function index(Request $request, CampusContext $campuses): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'student_id' => ['sometimes', 'integer', 'min:1'], 'academic_period_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = AcademicHistory::with(['student', 'course', 'academicPeriod']);
        if ($request->user()->rol === UserRole::ESTUDIANTE) {
            $student = $request->user()->student;
            if (isset($filters['academic_period_id'])) {
                $period = AcademicPeriod::findOrFail($filters['academic_period_id']);
                abort_unless($period->campus_id === $student->campus_id, 404);
            }
            $query->where('student_id', $student->id)
                ->whereHas('academicPeriod', fn ($period) => $period->where('campus_id', $student->campus_id));
        } else {
            $campusId = $campuses->fromRequest($request)->id;
            if (isset($filters['academic_period_id'])) {
                $period = AcademicPeriod::findOrFail($filters['academic_period_id']);
                abort_unless($period->campus_id === $campusId, 404);
            }
            $query->whereHas('student', fn ($student) => $student->where('campus_id', $campusId))
                ->whereHas('academicPeriod', fn ($period) => $period->where('campus_id', $campusId));
            if (isset($filters['student_id'])) {
                $query->where('student_id', $filters['student_id']);
            }
        }
        if (isset($filters['academic_period_id'])) {
            $query->where('academic_period_id', $filters['academic_period_id']);
        }

        return AcademicHistoryResource::collection($query->orderByDesc('academic_period_id')->orderByDesc('id')->paginate(20));
    }
}
