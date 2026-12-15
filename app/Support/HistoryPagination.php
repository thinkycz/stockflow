<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;

final class HistoryPagination
{
    /** @template TKey of array-key
     * @template TValue
     *
     * @param LengthAwarePaginator<TKey,TValue> $page
     *
     * @return array{current_page:int,last_page:int,per_page:int,total:int}
     */
    public static function metadata(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }
}
