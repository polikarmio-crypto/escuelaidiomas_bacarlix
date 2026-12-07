<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BatchPaginator
{
    public const PER_PAGE = 10;
    public const DB_BATCH_LIMIT = 20;

    /**
     * Consulta PostgreSQL en bloques acotados (LIMIT 20 + OFFSET) y entrega
     * al frontend exactamente 10 registros por página con metadatos unificados.
     */
    public static function paginate(
        EloquentBuilder|QueryBuilder $query,
        Request $request,
        ?callable $transform = null,
        int $perPage = self::PER_PAGE,
        int $dbBatchLimit = self::DB_BATCH_LIMIT
    ): array {
        $perPage = max(1, $perPage);
        $dbBatchLimit = max($perPage, $dbBatchLimit);

        $requestedPage = max(1, (int) $request->query('page', 1));

        $baseQuery = $query instanceof EloquentBuilder ? $query->toBase() : $query;
        if (!empty($baseQuery->groups)) {
            $total = (int) DB::table(DB::raw("({$baseQuery->toSql()}) as agg_count"))
                ->mergeBindings($baseQuery)
                ->count();
        } else {
            $total = (int) (clone $baseQuery)->getCountForPagination();
        }

        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($requestedPage, $lastPage);

        $offsetView = ($currentPage - 1) * $perPage;
        $batchIndex = intdiv($offsetView, $dbBatchLimit);
        $dbOffset = $batchIndex * $dbBatchLimit;

        $batchRows = (clone $query)
            ->offset($dbOffset)
            ->limit($dbBatchLimit)
            ->get();

        $sliceOffset = $offsetView - $dbOffset;
        $pageItems = $batchRows->slice($sliceOffset, $perPage)->values();

        if ($transform !== null) {
            $pageItems = $pageItems->map($transform)->values();
        }

        $countItems = $pageItems->count();

        return [
            'data' => $pageItems,
            'meta' => [
                'current_page'   => $currentPage,
                'per_page'       => $perPage,
                'db_batch_limit' => $dbBatchLimit,
                'total'          => $total,
                'last_page'      => $lastPage,
                'from'           => $total > 0 && $countItems > 0 ? $offsetView + 1 : 0,
                'to'             => $total > 0 && $countItems > 0 ? $offsetView + $countItems : 0,
            ],
        ];
    }
}
