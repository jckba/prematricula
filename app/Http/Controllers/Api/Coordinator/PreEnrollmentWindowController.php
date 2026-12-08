<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StorePreEnrollmentWindowRequest;
use App\Http\Resources\PreEnrollmentWindowResource;
use App\Models\AcademicPeriod;
use App\Services\CampusContext;
use App\UseCases\AcademicPeriods\CreatePreEnrollmentWindow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class PreEnrollmentWindowController extends Controller
{
    public function index(Request $request, AcademicPeriod $period, CampusContext $campuses): AnonymousResourceCollection
    {
        abort_unless($period->campus_id === $campuses->fromRequest($request)->id, 404);
        Gate::authorize('view', $period);

        return PreEnrollmentWindowResource::collection($period->windows()->orderBy('fecha_inicio')->get());
    }

    public function store(StorePreEnrollmentWindowRequest $request, AcademicPeriod $period, CreatePreEnrollmentWindow $create): PreEnrollmentWindowResource
    {
        abort_unless($period->campus_id === app(CampusContext::class)->fromRequest($request)->id, 404);

        return new PreEnrollmentWindowResource($create($period, $request->validated(), $request->user(), app(CampusContext::class)->fromRequest($request)));
    }
}
