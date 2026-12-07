<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Input values are significant as sent (e.g. passwords); never trim them.
        $middleware->remove(TrimStrings::class);

        // A pure JSON API: unauthenticated requests get a 401, never a redirect.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn () => true);

        $exceptions->render(fn (BadRequestHttpException $e) => response()->json(['error' => 'bad_request'], 400));

        $exceptions->render(fn (AuthenticationException $e) => response()->json(['error' => 'unauthenticated'], 401));

        $exceptions->render(fn (NotFoundHttpException|MethodNotAllowedHttpException $e) => response()->json(['error' => 'not_found'], 404));

        $exceptions->render(fn (ValidationException $e) => response()->json([
            'error' => 'validation',
            'fields' => array_map(fn (array $messages) => $messages[0], $e->errors()),
        ], 422));
    })->create();
