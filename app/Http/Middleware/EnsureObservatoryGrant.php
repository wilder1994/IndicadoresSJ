<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Observatorio\ObservatoryGrantService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureObservatoryGrant
{
    public function __construct(private readonly ObservatoryGrantService $grants)
    {
    }

    public function handle(Request $request, Closure $next, string $grant): Response
    {
        $user = $request->user();
        if ($user === null || ! $this->grants->allows($user, $grant)) {
            abort(403, 'Tu usuario no tiene este permiso del Observatorio.');
        }

        return $next($request);
    }
}
