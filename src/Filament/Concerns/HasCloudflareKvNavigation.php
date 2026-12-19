<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Concerns;

use UnitEnum;

/**
 * Navigation and access for the plugin's pages, driven by the plugin config.
 */
trait HasCloudflareKvNavigation
{
    /**
     * Only users the plugin allows can open the page.
     */
    public static function canAccess(): bool
    {
        return static::plugin()->isAccessible();
    }

    /**
     * Use the navigation group set on the plugin.
     */
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return static::plugin()->getNavigationGroup();
    }

    /**
     * Place the page after the plugin's base position, keeping the pages in their
     * own order.
     */
    public static function getNavigationSort(): ?int
    {
        $sort = static::plugin()->getNavigationSort();

        return $sort === null ? static::$navigationSort : $sort + (int) static::$navigationSort;
    }
}
