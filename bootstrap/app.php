<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Modules\Core\Exceptions\WorkspaceReadOnlyException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Webhooks authenticate with signatures / secrets, not sessions.
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
            'api/mpesa/*',
            'pos/mpesa/*',
        ]);

        $middleware->alias([
            'feature' => \Modules\Core\Http\Middleware\CheckFeatureAccess::class,
        ]);

        // Signed-in users visiting /login or /register on the central site go to the landing page.
        $middleware->redirectUsersTo('/');

        // Guests: workspace domains use the workspace sign-in page, the central site its workspace finder.
        $middleware->redirectGuestsTo(fn () => tenancy()->initialized ? url('/app/login') : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (WorkspaceReadOnlyException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 423);
            }

            return redirect('/app/subscription')->with('status', $e->getMessage());
        });
    })->create();
