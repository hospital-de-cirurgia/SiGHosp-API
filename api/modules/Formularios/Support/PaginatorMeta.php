<?php

namespace Modules\Formularios\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class PaginatorMeta
{
    /**
     * @return array{current_page: int, last_page: int, per_page: int, total: int, has_more: bool}
     */
    public static function from(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'has_more' => $paginator->hasMorePages(),
        ];
    }
}
