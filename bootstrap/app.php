<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // MAX: te grote upload (boven post_max_size van PHP) netjes terugmelden in plaats van een foutpagina.
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, \Illuminate\Http\Request $request) {
            return redirect()->to(url()->previous())->withErrors([
                'bestanden' => 'De upload is te groot voor de server (maximaal '.ini_get('post_max_size').' in totaal). Upload minder bestanden tegelijk, of vergroot de uploadlimiet van PHP.',
            ]);
        });
    })->create();
