<?php

namespace AlternativeAirlines\CloudflareKv\Tests\Filament;

use AlternativeAirlines\CloudflareKv\Filament\CloudflareKvPlugin;
use AlternativeAirlines\CloudflareKv\Filament\Pages\Keys;
use AlternativeAirlines\CloudflareKv\Filament\Pages\Namespaces;
use AlternativeAirlines\CloudflareKv\Filament\Pages\Stats;
use Filament\Panel;

class PluginTest extends FilamentTestCase
{
    public function test_defaults_are_view_only_with_stats(): void
    {
        $plugin = CloudflareKvPlugin::make();

        $this->assertSame('cloudflare-kv', $plugin->getId());
        $this->assertFalse($plugin->isEditable());
        $this->assertTrue($plugin->isAccessible());
        $this->assertTrue($plugin->hasStats());
        $this->assertNull($plugin->getNamespaceAllowlist());
        $this->assertSame('Cloudflare KV', $plugin->getNavigationGroup());
    }

    public function test_settings_accept_closures(): void
    {
        $plugin = CloudflareKvPlugin::make()
            ->editable(fn () => true)
            ->namespaces(fn () => ['ns-1'])
            ->navigationGroup('Edge')
            ->navigationSort(10);

        $this->assertTrue($plugin->isEditable());
        $this->assertSame(['ns-1'], $plugin->getNamespaceAllowlist());
        $this->assertSame('Edge', $plugin->getNavigationGroup());
        $this->assertSame(10, $plugin->getNavigationSort());
    }

    public function test_editing_needs_access(): void
    {
        $plugin = CloudflareKvPlugin::make()->editable()->canAccess(false);

        $this->assertFalse($plugin->isEditable());
    }

    public function test_it_registers_its_pages(): void
    {
        $panel = Panel::make()->id('test');
        CloudflareKvPlugin::make()->register($panel);
        $this->assertSame([Namespaces::class, Keys::class, Stats::class], $panel->getPages());

        $panel = Panel::make()->id('test-2');
        CloudflareKvPlugin::make()->stats(false)->register($panel);
        $this->assertSame([Namespaces::class, Keys::class], $panel->getPages());
    }

    public function test_pages_follow_access_and_navigation_settings(): void
    {
        $this->plugin()->navigationGroup('Edge')->navigationSort(20);

        $this->assertSame('Edge', Keys::getNavigationGroup());
        $this->assertSame(22, Keys::getNavigationSort());
        $this->assertTrue(Keys::canAccess());

        $this->plugin()->canAccess(false);
        $this->assertFalse(Keys::canAccess());
        $this->assertFalse(Namespaces::canAccess());
        $this->assertFalse(Stats::canAccess());
    }
}
