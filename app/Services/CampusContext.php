<?php

namespace App\Services;

use App\Enums\CampusCode;
use App\Enums\UserRole;
use App\Models\Campus;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CampusContext
{
    public const REQUEST_ATTRIBUTE = 'campus_context';

    public function forCoordinator(Request $request): Campus
    {
        if ($request->user()?->rol !== UserRole::COORDINADOR) {
            abort(403);
        }

        $validated = validator($request->query(), [
            'campus' => ['sometimes', 'string', Rule::enum(CampusCode::class)],
        ])->validate();

        $code = $validated['campus'] ?? CampusCode::CENTRAL->value;

        return Campus::query()->where('codigo', $code)->firstOrFail();
    }

    public function forStudent(User $user): Campus
    {
        if ($user->rol !== UserRole::ESTUDIANTE || $user->student === null) {
            abort(403);
        }

        return $user->student->campus;
    }

    public function fromRequest(Request $request): Campus
    {
        $campus = $request->attributes->get(self::REQUEST_ATTRIBUTE);
        if (! $campus instanceof Campus) {
            throw ValidationException::withMessages(['campus' => 'No se resolvió el contexto de sede.']);
        }

        return $campus;
    }

    public function central(): Campus
    {
        return Campus::query()->where('codigo', CampusCode::CENTRAL->value)->firstOrFail();
    }
}
