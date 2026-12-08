<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LimitLearningRuntime
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('app.runtime') === 'learning') {
            abort_unless(
                $request->routeIs('participant.learning.*') && !$request->routeIs('participant.learning.certificate'),
                404,
            );
        }

        return $next($request);
    }
}
