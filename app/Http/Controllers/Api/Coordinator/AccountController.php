<?php

namespace App\Http\Controllers\Api\Coordinator;

use App\Enums\RecordStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreAccountRequest;
use App\Http\Requests\Api\UpdateAccountRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\CampusContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AccountController extends Controller
{
    public function index(Request $request, CampusContext $campuses): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        return UserResource::collection(User::query()->with('student.campus')
            ->where('rol', UserRole::ESTUDIANTE)
            ->whereHas('student', fn ($query) => $query->where('campus_id', $campuses->fromRequest($request)->id))
            ->orderBy('id')
            ->paginate(20));
    }

    public function show(Request $request, User $account, CampusContext $campuses): UserResource
    {
        abort_unless($account->student?->campus_id === $campuses->fromRequest($request)->id, 404);
        Gate::authorize('view', $account);

        return new UserResource($account->load('student.campus'));
    }

    public function store(StoreAccountRequest $request): UserResource
    {
        $data = $request->validated();
        $campus = app(CampusContext::class)->fromRequest($request);
        $pendingValidation = $campus->codigo->value === 'VALLE';

        $account = DB::transaction(function () use ($data, $campus, $pendingValidation): User {
            $account = User::create([
                'correo_institucional' => $data['correo_institucional'],
                'password' => $data['password'],
                'rol' => UserRole::ESTUDIANTE,
                'estado' => $pendingValidation ? RecordStatus::INACTIVO : RecordStatus::ACTIVO,
            ]);

            $account->student()->create($data['estudiante'] + ['campus_id' => $campus->id,
                'estado' => $pendingValidation ? RecordStatus::INACTIVO : RecordStatus::ACTIVO]);

            return $account;
        });

        return new UserResource($account->load('student.campus'));
    }

    public function update(UpdateAccountRequest $request, User $account): UserResource
    {
        $account = DB::transaction(function () use ($request, $account): User {
            $account = User::query()->lockForUpdate()->findOrFail($account->id);
            abort_unless($account->student?->campus_id === app(CampusContext::class)->fromRequest($request)->id, 404);
            Gate::authorize('update', $account);
            $account->fill($request->validated());
            $mustRevokeTokens = $account->isDirty(['correo_institucional', 'password', 'estado']);
            $account->save();

            if ($mustRevokeTokens) {
                $account->tokens()->delete();
            }

            if ($account->student !== null && $account->student->campus->codigo->value === 'VALLE' &&
                $account->estado === RecordStatus::ACTIVO && $account->student->estado === RecordStatus::INACTIVO) {
                $account->student->update(['estado' => RecordStatus::ACTIVO]);
            }

            return $account;
        });

        return new UserResource($account->load('student.campus'));
    }
}
