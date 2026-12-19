<?php

namespace AlternativeAirlines\CloudflareKv\Tests\Filament;

use AlternativeAirlines\CloudflareKv\Filament\Pages\Keys;
use AlternativeAirlines\CloudflareKv\Filament\Pages\Namespaces;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Livewire\Livewire;

class NamespacesPageTest extends FilamentTestCase
{
    public function test_it_lists_namespaces_with_storage_figures(): void
    {
        $this->cloudflare->storage = [
            ['max' => ['keyCount' => 1200, 'byteCount' => 2048], 'dimensions' => ['date' => now()->toDateString(), 'namespaceId' => 'ns-1']],
            ['max' => ['keyCount' => 1100, 'byteCount' => 1024], 'dimensions' => ['date' => now()->subDay()->toDateString(), 'namespaceId' => 'ns-1']],
        ];

        Livewire::test(Namespaces::class)
            ->assertCanSeeTableRecords(['ns-1', 'ns-2'])
            ->assertSee('Routes')
            ->assertSee('Secrets')
            ->assertSee('1,200')
            ->assertSee('2.0 KB')
            ->assertDontSee('Account Analytics: Read');
    }

    public function test_it_only_shows_allowed_namespaces(): void
    {
        $this->plugin()->namespaces(['ns-1']);

        Livewire::test(Namespaces::class)
            ->assertCanSeeTableRecords(['ns-1'])
            ->assertCanNotSeeTableRecords(['ns-2'])
            ->assertDontSee('Secrets');
    }

    public function test_it_shows_dashes_and_a_notice_without_analytics(): void
    {
        $this->cloudflare->analyticsError = 'not authorized for that account';

        Livewire::test(Namespaces::class)
            ->assertOk()
            ->assertCanSeeTableRecords(['ns-1', 'ns-2'])
            ->assertSee('—')
            ->assertSee('Account Analytics: Read');
    }

    public function test_it_links_to_the_keys_page(): void
    {
        Livewire::test(Namespaces::class)
            ->assertTableActionHasUrl('browse', Keys::getUrl(['namespace' => 'ns-1']), record: 'ns-1');
    }

    public function test_create_and_rename_are_hidden_when_not_editable(): void
    {
        Livewire::test(Namespaces::class)
            ->assertTableActionHidden('create')
            ->assertTableActionHidden('rename', 'ns-1')
            ->assertTableActionVisible('browse', 'ns-1');
    }

    public function test_a_write_is_refused_if_editing_is_switched_off_after_the_modal_opens(): void
    {
        $this->plugin()->editable();

        $component = Livewire::test(Namespaces::class)
            ->mountTableAction('rename', 'ns-1')
            ->setTableActionData(['title' => 'Sneaky']);

        $this->plugin()->editable(false);

        $component->callMountedTableAction();

        $this->assertCount(0, $this->cloudflare->requests('PUT'));
    }

    public function test_create_and_rename_work_when_editable(): void
    {
        $this->plugin()->editable();

        Livewire::test(Namespaces::class)
            ->callTableAction('create', data: ['title' => 'Prices'])
            ->assertHasNoTableActionErrors()
            ->callTableAction('rename', 'ns-1', data: ['title' => 'Website routes'])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Namespace renamed to “Website routes”');

        $post = $this->cloudflare->requests('POST', '/storage/kv/namespaces')[0];
        $this->assertSame(['title' => 'Prices'], $post->data());

        $put = $this->cloudflare->requests('PUT', '/storage/kv/namespaces/ns-1')[0];
        $this->assertSame(['title' => 'Website routes'], $put->data());
    }

    public function test_rename_is_refused_for_a_hidden_namespace(): void
    {
        $this->plugin()->editable()->namespaces(['ns-1']);

        try {
            Livewire::test(Namespaces::class)->callTableAction('rename', 'ns-2', data: ['title' => 'Sneaky']);
            $this->fail('A hidden namespace should not resolve as a record.');
        } catch (ActionNotResolvableException) {
            // Filament can't find the record, so the action never runs.
        }

        $this->assertCount(0, $this->cloudflare->requests('PUT'));
    }
}
