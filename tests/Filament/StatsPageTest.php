<?php

namespace AlternativeAirlines\CloudflareKv\Tests\Filament;

use AlternativeAirlines\CloudflareKv\Filament\Pages\Stats;
use AlternativeAirlines\CloudflareKv\Filament\Widgets\OperationsChart;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

class StatsPageTest extends FilamentTestCase
{
    /**
     * Freeze the date so the stats periods are predictable.
     */
    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-19 10:00:00');
    }

    /**
     * Unfreeze the date.
     */
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * One operations row in the shape Cloudflare's GraphQL API returns.
     */
    private function op(string $date, string $ns, string $action, int $requests): array
    {
        return ['sum' => ['requests' => $requests], 'dimensions' => ['date' => $date, 'namespaceId' => $ns, 'actionType' => $action]];
    }

    public function test_the_chart_sums_operations_per_day_for_visible_namespaces(): void
    {
        $this->plugin()->namespaces(['ns-1']);
        $this->cloudflare->operations = [
            $this->op('2026-12-18', 'ns-1', 'read', 100),
            $this->op('2026-12-19', 'ns-1', 'read', 40),
            $this->op('2026-12-19', 'ns-1', 'write', 5),
            $this->op('2026-12-19', 'ns-2', 'read', 9999), // hidden namespace
        ];

        $component = Livewire::test(OperationsChart::class)->assertOk();
        $summary = $component->instance()->summary();

        $this->assertCount(7, $summary['labels']);
        $this->assertSame('2026-12-13', $summary['labels'][0]);
        $this->assertSame('2026-12-19', $summary['labels'][6]);
        $this->assertSame(['read' => 140, 'write' => 5, 'delete' => 0, 'list' => 0], $summary['totals']);
        $this->assertSame([0, 0, 0, 0, 0, 100, 40], $summary['series']['read']);
        $component->assertSee('Reads: 140 · Writes: 5 · Deletes: 0 · Lists: 0');

        $query = collect($this->cloudflare->requests('POST', '/graphql'))->first();
        $this->assertSame('2026-12-13', $query['variables']['start']);
        $this->assertSame('2026-12-19', $query['variables']['end']);
    }

    public function test_the_period_filter_changes_the_range(): void
    {
        $component = Livewire::test(OperationsChart::class)->set('filter', '30d');
        $this->assertCount(30, $component->instance()->summary()['labels']);

        $component->set('filter', 'today');
        $this->assertSame(['2026-12-19'], $component->instance()->summary()['labels']);
    }

    public function test_the_chart_explains_a_missing_permission(): void
    {
        $this->cloudflare->analyticsError = 'not authorized for that account';

        Livewire::test(OperationsChart::class)
            ->assertOk()
            ->assertSee('Account Analytics: Read')
            ->assertSee('not authorized for that account');
    }

    public function test_the_storage_table_shows_the_latest_figures_per_visible_namespace(): void
    {
        $this->plugin()->namespaces(['ns-1']);
        $this->cloudflare->storage = [
            ['max' => ['keyCount' => 10, 'byteCount' => 100], 'dimensions' => ['date' => '2026-12-17', 'namespaceId' => 'ns-1']],
            ['max' => ['keyCount' => 12, 'byteCount' => 3145728], 'dimensions' => ['date' => '2026-12-19', 'namespaceId' => 'ns-1']],
            ['max' => ['keyCount' => 99, 'byteCount' => 99], 'dimensions' => ['date' => '2026-12-19', 'namespaceId' => 'ns-2']],
        ];

        Livewire::test(Stats::class)
            ->assertOk()
            ->assertCanSeeTableRecords(['ns-1'])
            ->assertCanNotSeeTableRecords(['ns-2'])
            ->assertSee('3.0 MB')
            ->assertDontSee('Secrets');
    }

    public function test_the_storage_table_explains_a_missing_permission(): void
    {
        $this->cloudflare->analyticsError = 'not authorized for that account';

        Livewire::test(Stats::class)
            ->assertOk()
            ->assertSee('Analytics unavailable')
            ->assertSee('Account Analytics: Read');
    }

    public function test_the_chart_does_not_poll(): void
    {
        Livewire::test(OperationsChart::class)->assertDontSeeHtml('wire:poll');
    }

    public function test_a_namespace_failure_is_not_reported_as_a_missing_permission(): void
    {
        $this->cloudflare->namespacesError = 'Authentication error';

        Livewire::test(OperationsChart::class)
            ->assertSee('Couldn’t load namespaces: Authentication error')
            ->assertDontSee('Account Analytics: Read');

        Livewire::test(Stats::class)
            ->assertSee('Couldn’t load namespaces')
            ->assertSee('Authentication error')
            ->assertDontSee('Account Analytics: Read');
    }

    public function test_stats_can_be_switched_off(): void
    {
        $this->plugin()->stats(false);

        $this->assertFalse(Stats::canAccess());
    }
}
