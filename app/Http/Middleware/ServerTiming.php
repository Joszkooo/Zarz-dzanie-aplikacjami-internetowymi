<?php

namespace App\Http\Middleware;

use App\Support\RequestProfiler;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dopisuje nagłówek Server-Timing: czas całego żądania w PHP, czas i liczbę zapytań SQL.
 * Włączany zmienną PERF_TIMING=true w .env. Podczas testów obciążeniowych zostaje wyłączony.
 */
class ServerTiming
{
    public function __construct(protected RequestProfiler $profiler) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config('app.perf_timing')) {
            $response->headers->set('Server-Timing', $this->profiler->header());
        }

        return $response;
    }
}
