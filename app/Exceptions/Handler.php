<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    public function render($request, Throwable $e)
    {
        if ($request->is('api/*') && $e instanceof \Illuminate\Auth\Access\AuthorizationException) {
            return response()->json(['message' => 'Accès refusé'], 403);
        }
        if ($request->is('api/*')) {
            $request->headers->set('Accept', 'application/json');
        }

        return parent::render($request, $e);
    }
}
