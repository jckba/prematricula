<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Services\CampusContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class ResolveCampusContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->request->has('campus') || $request->json()->has('campus')) {
            throw ValidationException::withMessages(['campus' => 'La sede se indica en el query string, no en el cuerpo.']);
        }

        $campus = $request->user()?->rol === UserRole::COORDINADOR
            ? app(CampusContext::class)->forCoordinator($request)
            : app(CampusContext::class)->forStudent($request->user());

        $request->attributes->set(CampusContext::REQUEST_ATTRIBUTE, $campus);

        return $next($request);
    }
}
