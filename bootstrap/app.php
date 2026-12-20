<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware()
    ->withExceptions(function (Exceptions $errors) {
        $errors->shouldRenderJsonWhen(fn(Request $r) => $r->is('api/*') || $r->expectsJson());
        $errors->dontReport([DomainException::class]);
        $errors->render(fn(DomainException $e) => response()->json(['error'=>$e->getMessage()], 409));
    })->create();
