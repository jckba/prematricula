<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Enums\PreEnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ListPreEnrollmentsRequest;
use App\Http\Resources\PreEnrollmentResource;
use App\Models\PreEnrollmentRequest;
use App\Services\CampusContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PreEnrollmentController extends Controller
{
    public function index(
        ListPreEnrollmentsRequest $request,
        CampusContext $campuses
    ): AnonymousResourceCollection {
        $query = PreEnrollmentRequest::query()
            ->whereHas('student', fn ($query) => $query->where('campus_id', $campuses->fromRequest($request)->id))
            ->whereHas('academicPeriod', fn ($query) => $query->where('campus_id', $campuses->fromRequest($request)->id))
            ->with([
                'student',
                'academicPeriod',
                'details.course',
                'academicValidation',
                'currentRevision',
            ]);

        $status = $request->validated('estado');

        if ($status !== null) {
            $query->where('estado', $status);
        } else {
            $query->where(fn ($query) => $query->where('estado', PreEnrollmentStatus::ENVIADA)
                ->orWhere(fn ($draft) => $draft->where('estado', PreEnrollmentStatus::BORRADOR)->whereNotNull('current_revision_id')));
        }

        return PreEnrollmentResource::collection(
            $query
                ->orderByDesc('fecha_envio')
                ->paginate(20)
        );
    }

    public function show(
        Request $request,
        PreEnrollmentRequest $preEnrollment,
        CampusContext $campuses
    ): PreEnrollmentResource {
        abort_unless($preEnrollment->student->campus_id === $campuses->fromRequest($request)->id &&
            $preEnrollment->academicPeriod->campus_id === $campuses->fromRequest($request)->id, 404);
        $preEnrollment->load([
            'student',
            'academicPeriod',
            'details.course',
            'academicValidation',
            'currentRevision',
            'reviewer',
        ]);

        return new PreEnrollmentResource(
            $preEnrollment
        );
    }
}
