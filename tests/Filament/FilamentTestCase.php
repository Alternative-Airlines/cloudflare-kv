<?php

namespace AlternativeAirlines\CloudflareKv\Tests\Filament;

use AlternativeAirlines\CloudflareKv\CloudflareKvServiceProvider;
use AlternativeAirlines\CloudflareKv\Filament\CloudflareKvPlugin;
use AlternativeAirlines\CloudflareKv\Tests\TestCase;
use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Livewire\LivewireServiceProvider;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;

abstract class FilamentTestCase extends TestCase
{
    protected FakeCloudflare $cloudflare;

    /**
     * Use the test panel and put the fake Cloudflare API in place.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->cloudflare = (new FakeCloudflare)->install();
    }

    /**
     * Load Filament, Livewire, Blade Icons, this package and a test panel with the
     * plugin.
     */
    protected function getPackageProviders($app): array
    {
        return [
            ActionsServiceProvider::class,
            BladeCaptureDirectiveServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeIconsServiceProvider::class,
            FilamentServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            LivewireServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            SupportServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            CloudflareKvServiceProvider::class,
            TestPanelProvider::class,
        ];
    }

    /**
     * Livewire needs an app key to sign its snapshots.
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
    }

    /**
     * The plugin on the test panel, to change its settings in a test.
     */
    protected function plugin(): CloudflareKvPlugin
    {
        return CloudflareKvPlugin::get();
    }
}
