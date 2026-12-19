<?php

namespace AlternativeAirlines\CloudflareKv\Tests\Filament;

use AlternativeAirlines\CloudflareKv\Filament\Pages\Keys;
use Livewire\Livewire;

class KeysPageTest extends FilamentTestCase
{
    private const KEY = 'flights/london heathrow';

    private const ENCODED = 'flights%2Flondon%20heathrow';

    public function test_it_lists_keys_of_the_first_namespace_by_default(): void
    {
        Livewire::test(Keys::class)
            ->assertSet('namespace', 'ns-1')
            ->assertCanSeeTableRecords([self::KEY, 'home'])
            ->assertSee('{"source":"cms"}');
    }

    public function test_it_lists_the_namespace_from_the_url(): void
    {
        Livewire::withQueryParams(['namespace' => 'ns-2'])
            ->test(Keys::class)
            ->assertSet('namespace', 'ns-2')
            ->assertCanSeeTableRecords(['api-key']);
    }

    public function test_namespaces_beyond_the_first_page_can_be_opened(): void
    {
        for ($i = 1; $i <= 1001; $i++) {
            $this->cloudflare->namespaces[] = ['id' => "bulk-{$i}", 'title' => "Bulk {$i}"];
        }
        $this->cloudflare->keys['bulk-1001'] = [['name' => 'last-page-key']];

        Livewire::withQueryParams(['namespace' => 'bulk-1001'])
            ->test(Keys::class)
            ->assertSet('namespace', 'bulk-1001')
            ->assertCanSeeTableRecords(['last-page-key']);

        $pages = collect($this->cloudflare->requests('GET', '/storage/kv/namespaces?'))
            ->map(fn ($r) => parse_url($r->url(), PHP_URL_QUERY))->unique()->values()->all();
        $this->assertSame(['page=1&per_page=1000', 'page=2&per_page=1000'], $pages);
    }

    public function test_switching_namespace_reloads_the_keys(): void
    {
        Livewire::test(Keys::class)
            ->set('namespace', 'ns-2')
            ->assertCanSeeTableRecords(['api-key'])
            ->assertCanNotSeeTableRecords([self::KEY]);
    }

    public function test_a_hidden_namespace_in_the_url_is_never_listed(): void
    {
        $this->plugin()->namespaces(['ns-1']);

        Livewire::withQueryParams(['namespace' => 'ns-2'])
            ->test(Keys::class)
            ->assertSet('namespace', 'ns-1')
            ->set('namespace', 'ns-2')
            ->assertSet('namespace', 'ns-1')
            ->assertCanNotSeeTableRecords(['api-key']);

        $this->assertCount(0, $this->cloudflare->requests('GET', '/namespaces/ns-2/'));
    }

    public function test_search_is_sent_as_a_prefix(): void
    {
        Livewire::test(Keys::class)
            ->searchTable('flights/')
            ->assertCanSeeTableRecords([self::KEY])
            ->assertCanNotSeeTableRecords(['home']);

        $this->assertNotEmpty(collect($this->cloudflare->requests('GET', '/keys'))
            ->filter(fn ($r) => str_contains($r->url(), 'prefix=flights%2F')));
    }

    public function test_the_next_page_uses_cloudflares_cursor(): void
    {
        $this->cloudflare->nextCursor = 'cursor-abc';

        Livewire::test(Keys::class)
            ->call('nextPage')
            ->assertOk();

        $this->assertNotEmpty(collect($this->cloudflare->requests('GET', '/keys'))
            ->filter(fn ($r) => str_contains($r->url(), 'cursor=cursor-abc')));
    }

    public function test_view_pretty_prints_json_values(): void
    {
        Livewire::test(Keys::class)
            ->mountTableAction('view', self::KEY)
            ->assertMountedActionModalSeeHtml(e(json_encode(['path' => '/flights/london', 'statusCode' => 301], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)));

        $this->assertNotEmpty($this->cloudflare->requests('GET', '/values/'.self::ENCODED));
    }

    public function test_view_truncates_large_values(): void
    {
        $this->cloudflare->values['ns-1']['home'] = str_repeat('a', Keys::VIEWER_LIMIT + 500);

        Livewire::test(Keys::class)
            ->mountTableAction('view', 'home')
            ->assertMountedActionModalSee('Showing the first 64.0 KB of 64.5 KB.');
    }

    public function test_view_does_not_print_binary_values(): void
    {
        $this->cloudflare->values['ns-1']['home'] = "\xff\xfe\x00binary";

        Livewire::test(Keys::class)
            ->mountTableAction('view', 'home')
            ->assertMountedActionModalSee('Binary value (9 B), not shown.');
    }

    public function test_writes_are_hidden_when_not_editable(): void
    {
        Livewire::test(Keys::class)
            ->assertTableActionHidden('create')
            ->assertTableActionHidden('edit', 'home')
            ->assertTableActionHidden('delete', 'home')
            ->assertTableBulkActionHidden('delete')
            ->assertTableActionVisible('view', 'home');
    }

    public function test_a_delete_is_refused_if_editing_is_switched_off_after_the_modal_opens(): void
    {
        $this->plugin()->editable();

        $component = Livewire::test(Keys::class)->mountTableAction('delete', 'home');

        $this->plugin()->editable(false);

        $component->callMountedTableAction();

        $this->assertCount(0, $this->cloudflare->requests('DELETE'));
    }

    public function test_delete_confirmation_names_the_key_and_deletes_the_encoded_key(): void
    {
        $this->plugin()->editable();

        Livewire::test(Keys::class)
            ->mountTableAction('delete', self::KEY)
            ->assertMountedActionModalSee('Delete “'.self::KEY.'”?')
            ->assertMountedActionModalSee('This removes “'.self::KEY.'” from Routes.')
            ->callMountedTableAction()
            ->assertNotified('Key “'.self::KEY.'” deleted');

        $this->assertCount(1, $this->cloudflare->requests('DELETE', '/namespaces/ns-1/values/'.self::ENCODED));
    }

    public function test_bulk_delete_sends_the_selected_keys(): void
    {
        $this->plugin()->editable();

        Livewire::test(Keys::class)
            ->callTableBulkAction('delete', [self::KEY, 'home'])
            ->assertNotified('2 keys deleted');

        $request = $this->cloudflare->requests('POST', '/namespaces/ns-1/bulk/delete')[0];
        $this->assertEqualsCanonicalizing([self::KEY, 'home'], $request->data());
    }

    public function test_create_writes_value_metadata_and_ttl(): void
    {
        $this->plugin()->editable();

        Livewire::test(Keys::class)
            ->callTableAction('create', data: [
                'key' => 'promo/summer sale',
                'value' => 'on',
                'metadata' => '{"by":"admin"}',
                'expiry' => 'ttl',
                'expiration_ttl' => 3600,
            ])
            ->assertHasNoTableActionErrors();

        $request = $this->cloudflare->requests('PUT', '/values/promo%2Fsummer%20sale')[0];
        $this->assertStringContainsString('expiration_ttl=3600', $request->url());
        $this->assertStringContainsString('{"by":"admin"}', $request->body());
        $this->assertStringContainsString('on', $request->body());
    }

    public function test_create_validates_metadata_and_ttl(): void
    {
        $this->plugin()->editable();

        Livewire::test(Keys::class)
            ->callTableAction('create', data: [
                'key' => 'k',
                'value' => 'v',
                'metadata' => 'not json',
                'expiry' => 'ttl',
                'expiration_ttl' => 10,
            ])
            ->assertHasTableActionErrors(['metadata', 'expiration_ttl']);

        $this->assertCount(0, $this->cloudflare->requests('PUT'));
    }

    public function test_metadata_must_be_an_object_or_array(): void
    {
        $this->plugin()->editable();

        foreach (['5', '"text"', 'true'] as $metadata) {
            Livewire::test(Keys::class)
                ->callTableAction('create', data: ['key' => 'k', 'value' => 'v', 'metadata' => $metadata, 'expiry' => 'never'])
                ->assertHasTableActionErrors(['metadata']);
        }

        Livewire::test(Keys::class)
            ->callTableAction('create', data: ['key' => 'k', 'value' => 'v', 'metadata' => '["a","b"]', 'expiry' => 'never'])
            ->assertHasNoTableActionErrors();

        $this->assertCount(1, $this->cloudflare->requests('PUT'));
    }

    public function test_metadata_near_the_limit_can_be_saved_unchanged(): void
    {
        $this->plugin()->editable();

        // About 1000 bytes compact, but well over 1024 once pretty-printed in the form.
        $metadata = [];
        for ($i = 0; $i < 70; $i++) {
            $metadata[sprintf('k%02d', $i)] = 'v';
        }
        $this->assertLessThanOrEqual(1024, strlen(json_encode($metadata)));
        $this->assertGreaterThan(1024, strlen(json_encode($metadata, JSON_PRETTY_PRINT)));
        $this->cloudflare->keys['ns-1'][1]['metadata'] = $metadata;

        Livewire::test(Keys::class)
            ->callTableAction('edit', 'home', data: ['value' => 'new text'])
            ->assertHasNoTableActionErrors();

        $this->assertCount(1, $this->cloudflare->requests('PUT', '/values/home'));
    }

    public function test_metadata_over_1024_bytes_compact_is_rejected(): void
    {
        $this->plugin()->editable();

        Livewire::test(Keys::class)
            ->callTableAction('create', data: ['key' => 'k', 'value' => 'v', 'metadata' => json_encode(['note' => str_repeat('x', 1020)]), 'expiry' => 'never'])
            ->assertHasTableActionErrors(['metadata']);

        $this->assertCount(0, $this->cloudflare->requests('PUT'));
    }

    public function test_edit_loads_the_current_value_and_keeps_the_expiry(): void
    {
        $this->plugin()->editable();

        Livewire::test(Keys::class)
            ->mountTableAction('edit', self::KEY)
            ->assertTableActionDataSet([
                'value' => '{"path":"/flights/london","statusCode":301}',
                'expiry' => 'at',
            ])
            ->setTableActionData(['value' => 'updated'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $request = $this->cloudflare->requests('PUT', '/values/'.self::ENCODED)[0];
        $this->assertStringContainsString('expiration=1893456000', $request->url());
        $this->assertStringContainsString('updated', $request->body());
    }

    /**
     * Runs a callback with the app on New York time, then puts UTC back.
     */
    private function inNewYork(callable $callback): void
    {
        date_default_timezone_set('America/New_York');
        config(['app.timezone' => 'America/New_York']);

        try {
            $callback();
        } finally {
            date_default_timezone_set('UTC');
            config(['app.timezone' => 'UTC']);
        }
    }

    public function test_editing_keeps_the_exact_expiry_in_an_app_not_on_utc(): void
    {
        $this->plugin()->editable();
        $this->cloudflare->keys['ns-1'][0]['expiration'] = 1909139445; // 2030-07-01 12:30:45 UTC, in summer time

        $this->inNewYork(function (): void {
            Livewire::test(Keys::class)
                ->mountTableAction('edit', self::KEY)
                ->assertTableActionDataSet(['expiry' => 'at', 'expires_at' => '2030-07-01 08:30'])
                ->setTableActionData(['value' => 'updated', 'expires_at' => '2030-07-01 08:30'])
                ->callMountedTableAction()
                ->assertHasNoTableActionErrors();
        });

        $request = $this->cloudflare->requests('PUT', '/values/'.self::ENCODED)[0];
        $this->assertStringContainsString('expiration=1909139445', $request->url());
    }

    public function test_a_new_expiry_is_read_in_the_apps_timezone(): void
    {
        $this->plugin()->editable();

        $this->inNewYork(function (): void {
            Livewire::test(Keys::class)
                ->callTableAction('edit', self::KEY, data: ['value' => 'v', 'expiry' => 'at', 'expires_at' => '2030-07-02 09:30:00'])
                ->assertHasNoTableActionErrors();
        });

        $request = $this->cloudflare->requests('PUT', '/values/'.self::ENCODED)[0];
        $this->assertStringContainsString('expiration=1909229400', $request->url()); // 13:30 UTC
    }

    public function test_binary_values_are_not_opened_for_editing(): void
    {
        $this->plugin()->editable();
        $this->cloudflare->values['ns-1']['home'] = "\xff\xfe\x00binary";

        Livewire::test(Keys::class)
            ->mountTableAction('edit', 'home')
            ->assertActionNotMounted()
            ->assertNotified('This value can’t be edited here');

        $this->assertCount(0, $this->cloudflare->requests('PUT'));
    }

    public function test_values_over_the_edit_limit_are_not_opened_for_editing(): void
    {
        $this->plugin()->editable();
        $this->cloudflare->values['ns-1']['home'] = str_repeat('a', Keys::EDIT_LIMIT + 1);

        Livewire::test(Keys::class)
            ->mountTableAction('edit', 'home')
            ->assertActionNotMounted()
            ->assertNotified('This value can’t be edited here');
    }

    public function test_values_too_large_for_a_livewire_request_are_not_opened_for_editing(): void
    {
        $this->plugin()->editable();
        config(['livewire.payload.max_size' => 200_000]);

        $this->cloudflare->values['ns-1']['home'] = str_repeat('a', 100_000);
        Livewire::test(Keys::class)
            ->mountTableAction('edit', 'home')
            ->assertActionNotMounted()
            ->assertNotified('This value can’t be edited here');

        $this->cloudflare->values['ns-1']['home'] = str_repeat('a', 50_000);
        Livewire::test(Keys::class)
            ->mountTableAction('edit', 'home')
            ->assertTableActionDataSet(['value' => str_repeat('a', 50_000)]);
    }

    public function test_quotes_count_twice_against_the_livewire_cap(): void
    {
        $this->plugin()->editable();
        config(['livewire.payload.max_size' => 200_000]);

        // 50,000 characters, but 100,000 once each quote is escaped.
        $this->cloudflare->values['ns-1']['home'] = str_repeat('"', 50_000);

        Livewire::test(Keys::class)
            ->mountTableAction('edit', 'home')
            ->assertActionNotMounted();
    }

    public function test_edit_of_a_key_without_expiry_sends_a_plain_value(): void
    {
        $this->plugin()->editable();

        Livewire::test(Keys::class)
            ->callTableAction('edit', 'home', data: ['value' => 'new text'])
            ->assertHasNoTableActionErrors();

        $request = $this->cloudflare->requests('PUT', '/values/home')[0];
        $this->assertSame('new text', $request->body());
        $this->assertTrue($request->hasHeader('Content-Type', 'text/plain'));
    }
}
