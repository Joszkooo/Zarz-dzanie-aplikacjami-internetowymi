<?php

namespace App\Support;

use Illuminate\Database\Events\QueryExecuted;

/**
 * Liczy zapytania SQL i ich łączny czas w jednym żądaniu (do nagłówka Server-Timing).
 */
class RequestProfiler
{
    public int $queries = 0;

    public float $dbMs = 0.0;

    public readonly float $startedAt;

    public function __construct()
    {
        $this->startedAt = defined('LARAVEL_START') ? LARAVEL_START : microtime(true);
    }

    public function record(QueryExecuted $query): void
    {
        $this->queries++;
        $this->dbMs += $query->time;
    }

    public function header(): string
    {
        return sprintf(
            'app;dur=%.1f, db;dur=%.1f;desc="%d queries"',
            (microtime(true) - $this->startedAt) * 1000,
            $this->dbMs,
            $this->queries,
        );
    }
}
