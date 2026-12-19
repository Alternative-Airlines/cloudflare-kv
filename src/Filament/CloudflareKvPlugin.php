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

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static */
        return filament(app(static::class)->getId());
    }

    public function getId(): string
    {
        return 'cloudflare-kv';
    }

    public function register(Panel $panel): void
    {
        $panel->pages(array_values(array_filter([
            Namespaces::class,
            Keys::class,
            $this->hasStats() ? Stats::class : null,
        ])));
    }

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

    public function navigationGroup(?string $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function navigationSort(?int $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function stats(bool $condition = true): static
    {
        $this->stats = $condition;

        return $this;
    }

    public function isEditable(): bool
    {
        return $this->isAccessible() && (bool) $this->evaluate($this->editable);
    }

    public function isAccessible(): bool
    {
        return (bool) $this->evaluate($this->accessible);
    }

    /**
     * @return array<int, string>|null
     */
    public function getNamespaceAllowlist(): ?array
    {
        $namespaces = $this->evaluate($this->namespaces);

        return $namespaces === null ? null : array_values(array_map('strval', (array) $namespaces));
    }

    public function getNavigationGroup(): ?string
    {
        return $this->navigationGroup;
    }

    public function getNavigationSort(): ?int
    {
        return $this->navigationSort;
    }

    public function hasStats(): bool
    {
        return $this->stats;
    }
}
