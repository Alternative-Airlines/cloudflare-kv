<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Support;

use Illuminate\Pagination\Paginator;

/**
 * A simple paginator whose "has more pages" comes from Cloudflare's cursor
 * rather than from fetching one extra item.
 *
 * @extends Paginator<array-key, array<string, mixed>>
 */
class KeysPaginator extends Paginator
{
    /**
     * Paginate one page of keys, taking "has more pages" from whether Cloudflare
     * returned a cursor.
     *
     * @param  array<string, array<string, mixed>>  $items
     * @param  array<string, mixed>  $options
     */
    public function __construct(array $items, int $perPage, int $currentPage, bool $hasMore, array $options = [])
    {
        parent::__construct($items, $perPage, $currentPage, $options);

        $this->hasMore = $hasMore;
    }
}
