<?php

use App\Http\Requests\UploadVideoRequest;
use Illuminate\Foundation\Application;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['code', 'factor', 'otp']);
        $exceptions->render(function (PostTooLargeException $exception, Request $request) {
            if ($request->is('upload')) {
                $message = 'The upload is too large. '.UploadVideoRequest::sizeMessage();

                return $request->expectsJson()
                    ? response()->json(['message' => $message], 413)
                    : response()->view('errors.upload-size', compact('message'), 413);
            }
        });
    })
    ->create();
