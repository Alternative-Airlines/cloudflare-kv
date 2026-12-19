<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Concerns;

use UnitEnum;

/**
 * Navigation and access for the plugin's pages, driven by the plugin config.
 */
trait HasCloudflareKvNavigation
{
    public static function canAccess(): bool
    {
        return static::plugin()->isAccessible();
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return static::plugin()->getNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        $sort = static::plugin()->getNavigationSort();

        return $sort === null ? static::$navigationSort : $sort + (int) static::$navigationSort;
    }
}
