<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Support;

use Carbon\CarbonImmutable;

class Analytics
{
    public const PERMISSION_NOTICE = 'Stats need the "Account Analytics: Read" permission on your API token.';

    /** @var array<string, string> */
    public const ACTIONS = ['read' => 'Reads', 'write' => 'Writes', 'delete' => 'Deletes', 'list' => 'Lists'];

    /**
     * The periods the stats can be shown for, keyed by filter value.
     *
     * @return array<string, string>
     */
    public static function periods(): array
    {
        return [
            'today' => __('Today'),
            '7d' => __('Last 7 days'),
            '30d' => __('Last 30 days'),
        ];
    }

    /**
     * Inclusive date range for a period. Cloudflare keeps 31 days of data.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function range(?string $period): array
    {
        $until = CarbonImmutable::now('UTC')->startOfDay();

        $since = match ($period) {
            'today' => $until,
            '30d' => $until->subDays(29),
            default => $until->subDays(6),
        };

        return [$since, $until];
    }
}
