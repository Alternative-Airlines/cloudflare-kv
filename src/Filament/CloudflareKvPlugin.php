<?php

namespace AlternativeAirlines\CloudflareKv\Filament;

use AlternativeAirlines\CloudflareKv\Filament\Pages\Keys;
use AlternativeAirlines\CloudflareKv\Filament\Pages\Namespaces;
use AlternativeAirlines\CloudflareKv\Filament\Pages\Stats;
use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;

class CloudflareKvPlugin implements Plugin
{
    use EvaluatesClosures;

    protected bool|Closure $editable = false;

    protected bool|Closure $accessible = true;

    /** @var array<int, string>|Closure|null */
    protected array|Closure|null $namespaces = null;

    protected ?string $navigationGroup = 'Cloudflare KV';

    protected ?int $navigationSort = null;

    protected bool $stats = true;

    /**
     * Create the plugin to pass to a panel's plugin() method.
     */
    public static function make(): static
    {
        return app(static::class);
    }

    /**
     * The instance registered on the current panel, with its settings.
     */
    public static function get(): static
    {
        /** @var static */
        return filament(app(static::class)->getId());
    }

    /**
     * The ID Filament registers the plugin under.
     */
    public function getId(): string
    {
        return 'cloudflare-kv';
    }

    /**
     * Add the Namespaces and Keys pages to the panel, and the Stats page unless
     * stats are switched off.
     */
    public function register(Panel $panel): void
    {
        $panel->pages(array_filter([
            Namespaces::class,
            Keys::class,
            $this->hasStats() ? Stats::class : null,
        ]));
    }

    /**
     * Nothing to boot: the pages read their settings when they render.
     */
    public function boot(Panel $panel): void {}

    /**
     * Allow creating, editing and deleting. Off by default, so the panel is view-only.
     */
    public function editable(bool|Closure $condition = true): static
    {
        $this->editable = $condition;

        return $this;
    }

    /**
     * Who can see the Cloudflare KV pages at all.
     */
    public function canAccess(bool|Closure $condition): static
    {
        $this->accessible = $condition;

        return $this;
    }

    /**
     * Only show these namespace IDs. Null shows every namespace the token can see.
     *
     * @param  array<int, string>|Closure|null  $namespaceIds
     */
    public function namespaces(array|Closure|null $namespaceIds): static
    {
        $this->namespaces = $namespaceIds;

        return $this;
    }

    /**
     * Put the pages in this navigation group, or in none when null.
     */
    public function navigationGroup(?string $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    /**
     * Position the pages in the navigation. Each page adds its own offset, so they
     * stay in order.
     */
    public function navigationSort(?int $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    /**
     * Show or hide the Stats page. Hiding it also avoids the analytics queries it
     * makes.
     */
    public function stats(bool $condition = true): static
    {
        $this->stats = $condition;

        return $this;
    }

    /**
     * Whether the current user may change data. Editing also needs access to the
     * pages.
     */
    public function isEditable(): bool
    {
        return $this->isAccessible() && (bool) $this->evaluate($this->editable);
    }

    /**
     * Whether the current user may see the Cloudflare KV pages.
     */
    public function isAccessible(): bool
    {
        return (bool) $this->evaluate($this->accessible);
    }

    /**
     * The namespace IDs the pages may show, or null to show every namespace the
     * token can see.
     *
     * @return array<int, string>|null
     */
    public function getNamespaceAllowlist(): ?array
    {
        $namespaces = $this->evaluate($this->namespaces);

        return $namespaces === null ? null : array_values(array_map('strval', (array) $namespaces));
    }

    /**
     * The navigation group the pages appear in.
     */
    public function getNavigationGroup(): ?string
    {
        return $this->navigationGroup;
    }

    /**
     * The base navigation position, or null to use Filament's default order.
     */
    public function getNavigationSort(): ?int
    {
        return $this->navigationSort;
    }

    /**
     * Whether the Stats page is registered and reachable.
     */
    public function hasStats(): bool
    {
        return $this->stats;
    }
}
