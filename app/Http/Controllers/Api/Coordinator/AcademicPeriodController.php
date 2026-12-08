<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SaveAcademicPeriodRequest;
use App\Http\Resources\AcademicPeriodResource;
use App\Models\AcademicPeriod;
use App\Services\CampusContext;
use App\UseCases\AcademicPeriods\ManageAcademicPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AcademicPeriodController extends Controller
{
    public function index(Request $request, CampusContext $campuses): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', AcademicPeriod::class);

        return AcademicPeriodResource::collection(AcademicPeriod::with(['windows', 'campus'])->where('campus_id', $campuses->fromRequest($request)->id)
            ->orderByDesc('fecha_inicio')->orderByDesc('id')->paginate(20));
    }

    public function show(Request $request, AcademicPeriod $period, CampusContext $campuses): AcademicPeriodResource
    {
        abort_unless($period->campus_id === $campuses->fromRequest($request)->id, 404);
        Gate::authorize('view', $period);

        return new AcademicPeriodResource($period->load(['windows', 'campus']));
    }

    public function store(SaveAcademicPeriodRequest $request, ManageAcademicPeriod $manage): AcademicPeriodResource
    {
        return new AcademicPeriodResource($manage->save($request->validated(), $request->user(), campus: app(CampusContext::class)->fromRequest($request))->load(['windows', 'campus']));
    }

    public function update(SaveAcademicPeriodRequest $request, AcademicPeriod $period, ManageAcademicPeriod $manage): AcademicPeriodResource
    {
        return new AcademicPeriodResource($manage->save($request->validated(), $request->user(), $period, app(CampusContext::class)->fromRequest($request))->load(['windows', 'campus']));
    }

    public function destroy(Request $request, AcademicPeriod $period, ManageAcademicPeriod $manage): JsonResponse
    {
        Gate::authorize('delete', $period);
        $manage->delete($period, app(CampusContext::class)->fromRequest($request));

        return response()->json(['message' => 'Período eliminado.']);
    }
}
