<?php

namespace AlternativeAirlines\CloudflareKv\Tests\Filament;

use AlternativeAirlines\CloudflareKv\Filament\CloudflareKvPlugin;
use Filament\Panel;
use Filament\PanelProvider;

class TestPanelProvider extends PanelProvider
{
    /**
     * A minimal default panel with the plugin registered.
     */
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->plugin(CloudflareKvPlugin::make());
    }
}
