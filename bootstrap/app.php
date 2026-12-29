<?php

use App\Http\Middleware\CekSetupPengajar;
use App\Http\Middleware\EnsureImportedParticipantProfileComplete;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Wajib saat diakses lewat tunnel/proxy (VSCode tunnel, ngrok, dll) agar
        // URL asset & redirect memakai host/protocol publik (https), bukan localhost.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO
            | Request::HEADER_X_FORWARDED_PREFIX);

        $middleware->web(prepend: [\App\Http\Middleware\LimitLearningRuntime::class]);

        $middleware->redirectTo(
            guests: '/login',      // Kemana tamu diarahkan jika mencoba akses rute terproteksi
            users: '/dashboard'    // Kemana user diarahkan setelah login
        );

        // Narasumber wajib melengkapi profil sebelum mengakses portal lainnya.
        $middleware->web(append: [\App\Http\Middleware\ApplyUserRoleContext::class, CekSetupPengajar::class, EnsureImportedParticipantProfileComplete::class, \App\Http\Middleware\ArchiveTrainingDocuments::class, \App\Http\Middleware\RecordApplicationAccess::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (HttpException $exception, Request $request) {
            if ($exception->getStatusCode() === 419
                && $exception->getPrevious() instanceof TokenMismatchException
                && $request->routeIs('logout')
                && $request->isMethod('POST')
                && !$request->expectsJson()
                && !$request->user()) {
                return to_route('login')->with('logout_session_expired', true);
            }
        });
    })->create();
