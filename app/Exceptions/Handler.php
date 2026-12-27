<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'password',
        'password_confirmation',
    ];

    /**
     * Render an exception into an HTTP response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Throwable  $exception
     * @return \Symfony\Component\HttpFoundation\Response
     *
     * @throws \Throwable
     */
    public function render($request, Throwable $exception)
    {
        // URL の ID に数字でない文字（/setlists/abc など）が来ると、Postgres が「数字として読めない」（22P02）で落ちて 500 になっていた。
        // 画面を開くとき（GET）は「ページがありません」（404）にする
        if ($this->isInvalidUrlId($request, $exception)) {
            return parent::render($request, new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('', $exception));
        }

        return parent::render($request, $exception);
    }

    /**
     * Report or log an exception.
     *
     * @param  \Throwable  $exception
     * @return void
     *
     * @throws \Throwable
     */
    public function report(Throwable $exception)
    {
        // 上の 404 にしたものはエラーとして記録しない
        if ($this->isInvalidUrlId(request(), $exception)) {
            return;
        }
        parent::report($exception);
    }

    private function isInvalidUrlId($request, Throwable $exception): bool
    {
        return $exception instanceof \Illuminate\Database\QueryException
            && ($exception->errorInfo[0] ?? null) === '22P02'
            && $request && $request->isMethod('GET');
    }
}
