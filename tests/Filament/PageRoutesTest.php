<?php

namespace AlternativeAirlines\CloudflareKv\Tests\Filament;

use AlternativeAirlines\CloudflareKv\Filament\Pages\Keys;
use AlternativeAirlines\CloudflareKv\Filament\Pages\Namespaces;
use AlternativeAirlines\CloudflareKv\Filament\Pages\Stats;

class PageRoutesTest extends FilamentTestCase
{
    public function test_every_page_renders_inside_the_panel(): void
    {
        $this->plugin()->editable();

        $this->get(Namespaces::getUrl())->assertOk()->assertSee('KV namespaces')->assertSee('Cloudflare KV');
        $this->get(Keys::getUrl(['namespace' => 'ns-1']))->assertOk()->assertSee('home');
        $this->get(Stats::getUrl())->assertOk()->assertSee('Storage');
    }

    public function test_pages_are_forbidden_without_access(): void
    {
        $this->plugin()->canAccess(false);

        $this->get(Namespaces::getUrl())->assertForbidden();
        $this->get(Keys::getUrl())->assertForbidden();
        $this->get(Stats::getUrl())->assertForbidden();
    }
}
