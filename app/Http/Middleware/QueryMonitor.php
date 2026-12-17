<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class QueryMonitor
{
    public function handle(Request $request, Closure $next): Response
    {
        $queries = [];
        $totalTime = 0;

        DB::listen(function ($query) use (&$queries, &$totalTime) {
            $queries[] = [
                'sql' => $query->sql,
                'bindings' => $query->bindings,
                'time_ms' => $query->time,
            ];

            $totalTime += $query->time;
        });

        $response = $next($request);

        if (app()->hasDebugModeEnabled()) {
            Log::info('Database Query Monitor', [
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'queries' => $queries,
                'queries_count' => count($queries),
                'total_time_ms' => $totalTime,
            ]);
        }

        return $response;
    }
}
