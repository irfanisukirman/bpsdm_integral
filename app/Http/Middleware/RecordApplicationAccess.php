<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordApplicationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && !$request->ajax()
            && in_array($request->header('Sec-Fetch-Mode'), [null, 'navigate'], true)
            && $response->getStatusCode() === 200
            && str_starts_with($response->headers->get('Content-Type', ''), 'text/html')
            && !$response->headers->has('Content-Disposition') && ($user = $request->user()) instanceof User) {
            $user->recordApplicationAccess();
        }

        return $response;
    }
}
