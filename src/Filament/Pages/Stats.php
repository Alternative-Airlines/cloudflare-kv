<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Pages;

use AlternativeAirlines\CloudflareKv\Exceptions\CloudflareKvException;
use AlternativeAirlines\CloudflareKv\Filament\Concerns\HasCloudflareKvNavigation;
use AlternativeAirlines\CloudflareKv\Filament\Concerns\InteractsWithCloudflareKv;
use AlternativeAirlines\CloudflareKv\Filament\Support\Analytics;
use AlternativeAirlines\CloudflareKv\Filament\Support\Format;
use AlternativeAirlines\CloudflareKv\Filament\Widgets\OperationsChart;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class Stats extends Page implements HasTable
{
    use HasCloudflareKvNavigation;
    use InteractsWithCloudflareKv;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $slug = 'cloudflare-kv/stats';

    protected static ?int $navigationSort = 3;

    protected ?string $analyticsError = null;

    protected ?string $namespacesError = null;

    /**
     * Needs access to the plugin and the Stats page to be switched on.
     */
    public static function canAccess(): bool
    {
        return static::plugin()->isAccessible() && static::plugin()->hasStats();
    }

    /**
     * The label in the panel's navigation.
     */
    public static function getNavigationLabel(): string
    {
        return __('Stats');
    }

    /**
     * The page heading.
     */
    public function getTitle(): string
    {
        return __('KV stats');
    }

    /**
     * The operations chart above the storage table.
     */
    protected function getHeaderWidgets(): array
    {
        return [OperationsChart::class];
    }

    /**
     * The chart takes the full width.
     */
    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    /**
     * The storage table below the chart.
     */
    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /**
     * The storage table: the latest key count and size of each visible namespace.
     */
    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Storage'))
            ->records(fn (): array => $this->storageRecords())
            ->columns([
                TextColumn::make('title')->label(__('Namespace')),
                TextColumn::make('key_count')
                    ->label(__('Keys'))
                    ->formatStateUsing(fn ($state): string => number_format((int) $state)),
                TextColumn::make('byte_count')
                    ->label(__('Size'))
                    ->formatStateUsing(fn ($state): ?string => Format::bytes($state)),
                TextColumn::make('date')
                    ->label(__('As of'))
                    ->date(),
            ])
            ->paginated(false)
            ->emptyStateHeading(fn (): string => match (true) {
                $this->namespacesError !== null => __('Couldn’t load namespaces'),
                $this->analyticsError !== null => __('Analytics unavailable'),
                default => __('No storage data yet'),
            })
            ->emptyStateDescription(fn (): ?string => match (true) {
                $this->namespacesError !== null => $this->namespacesError,
                $this->analyticsError !== null => __(Analytics::PERMISSION_NOTICE).' ('.$this->analyticsError.')',
                default => null,
            });
    }

    /**
     * Latest key count and size per visible namespace.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function storageRecords(): array
    {
        $until = CarbonImmutable::now('UTC')->startOfDay();

        try {
            $visible = $this->visibleNamespaces();
        } catch (CloudflareKvException $e) {
            $this->namespacesError = $e->getMessage();

            return [];
        }

        try {
            $rows = $this->kv()->getStorageStats($until->subDays(2)->toDateString(), $until->toDateString());
        } catch (CloudflareKvException $e) {
            $this->analyticsError = $e->getMessage();

            return [];
        }

        $records = [];

        foreach ($rows as $row) {
            $id = $row['namespaceId'];

            if (! isset($visible[$id]) || (isset($records[$id]) && $records[$id]['date'] >= $row['date'])) {
                continue;
            }

            $records[$id] = [
                'id' => $id,
                'title' => $visible[$id]['title'],
                'key_count' => $row['keyCount'],
                'byte_count' => $row['byteCount'],
                'date' => $row['date'],
            ];
        }

        return $records;
    }
}
