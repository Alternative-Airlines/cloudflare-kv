<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Pages;

use AlternativeAirlines\CloudflareKv\Exceptions\CloudflareKvException;
use AlternativeAirlines\CloudflareKv\Filament\Concerns\HasCloudflareKvNavigation;
use AlternativeAirlines\CloudflareKv\Filament\Concerns\InteractsWithCloudflareKv;
use AlternativeAirlines\CloudflareKv\Filament\Support\Format;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class Namespaces extends Page implements HasTable
{
    use HasCloudflareKvNavigation;
    use InteractsWithCloudflareKv;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?string $slug = 'cloudflare-kv/namespaces';

    protected static ?int $navigationSort = 1;

    protected ?string $loadError = null;

    protected bool $analyticsUnavailable = false;

    /**
     * The label in the panel's navigation.
     */
    public static function getNavigationLabel(): string
    {
        return __('Namespaces');
    }

    /**
     * The page heading.
     */
    public function getTitle(): string
    {
        return __('KV namespaces');
    }

    /**
     * The page is just the namespaces table.
     */
    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /**
     * The namespaces table, with a link to each namespace's keys and, when editing
     * is on, create and rename.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): array => $this->namespaceRecords())
            ->columns([
                TextColumn::make('title')
                    ->label(__('Title'))
                    ->weight('medium'),
                TextColumn::make('id')
                    ->label(__('ID'))
                    ->fontFamily(FontFamily::Mono)
                    ->color('gray')
                    ->copyable(),
                TextColumn::make('key_count')
                    ->label(__('Keys'))
                    ->formatStateUsing(fn ($state): string => number_format((int) $state))
                    ->placeholder('—'),
                TextColumn::make('byte_count')
                    ->label(__('Size'))
                    ->formatStateUsing(fn ($state): ?string => Format::bytes($state))
                    ->placeholder('—'),
            ])
            ->description(fn (): ?string => $this->analyticsUnavailable
                ? __('Key counts and sizes need the "Account Analytics: Read" permission on your API token.')
                : null)
            ->recordUrl(fn (array $record): string => Keys::getUrl(['namespace' => $record['id']]))
            ->headerActions([
                Action::make('create')
                    ->label(__('New namespace'))
                    ->icon(Heroicon::Plus)
                    ->visible(fn (): bool => $this->canEdit())
                    ->authorize(fn (): bool => $this->canEdit())
                    ->modalHeading(__('New namespace'))
                    ->schema([
                        TextInput::make('title')
                            ->label(__('Title'))
                            ->required()
                            ->maxLength(512),
                    ])
                    ->action(function (array $data): void {
                        $this->abortUnlessEditable();

                        $this->runAndNotify(
                            fn () => $this->kv()->createNamespace($data['title']),
                            __('Namespace “:title” created', ['title' => $data['title']]),
                        );
                    }),
            ])
            ->recordActions([
                Action::make('browse')
                    ->label(__('Browse keys'))
                    ->icon(Heroicon::OutlinedKey)
                    ->color('gray')
                    ->url(fn (array $record): string => Keys::getUrl(['namespace' => $record['id']])),
                Action::make('rename')
                    ->label(__('Rename'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('gray')
                    ->visible(fn (): bool => $this->canEdit())
                    ->authorize(fn (): bool => $this->canEdit())
                    ->modalHeading(fn (array $record): string => __('Rename “:title”', ['title' => $record['title']]))
                    ->fillForm(fn (array $record): array => ['title' => $record['title']])
                    ->schema([
                        TextInput::make('title')
                            ->label(__('Title'))
                            ->required()
                            ->maxLength(512),
                    ])
                    ->action(function (array $data, array $record): void {
                        $this->abortUnlessEditable();
                        $this->abortUnlessNamespaceVisible($record['id']);

                        $this->runAndNotify(
                            fn () => $this->kv()->renameNamespace($record['id'], $data['title']),
                            __('Namespace renamed to “:title”', ['title' => $data['title']]),
                        );
                    }),
            ])
            ->paginated(false)
            ->emptyStateHeading(fn (): string => $this->loadError ? __('Couldn’t load namespaces') : __('No namespaces'))
            ->emptyStateDescription(fn (): ?string => $this->loadError);
    }

    /**
     * Visible namespaces with their latest key count and size, when analytics is
     * available.
     *
     * @return array<string, array{id: string, title: string, key_count: ?int, byte_count: ?int}>
     */
    protected function namespaceRecords(): array
    {
        try {
            $namespaces = $this->visibleNamespaces();
        } catch (CloudflareKvException $e) {
            $this->loadError = $e->getMessage();

            return [];
        }

        $storage = $this->latestStorage();

        return array_map(fn (array $namespace): array => $namespace + [
            'key_count' => $storage[$namespace['id']]['keyCount'] ?? null,
            'byte_count' => $storage[$namespace['id']]['byteCount'] ?? null,
        ], $namespaces);
    }

    /**
     * Latest storage figures per namespace, or nothing when analytics is unavailable.
     *
     * @return array<string, array{keyCount: int, byteCount: int}>
     */
    protected function latestStorage(): array
    {
        try {
            $rows = $this->kv()->getStorageStats(now()->subDays(2)->toDateString(), now()->toDateString());
        } catch (CloudflareKvException) {
            $this->analyticsUnavailable = true;

            return [];
        }

        $latest = [];

        foreach ($rows as $row) {
            $current = $latest[$row['namespaceId']] ?? null;

            if ($current === null || $row['date'] > $current['date']) {
                $latest[$row['namespaceId']] = $row;
            }
        }

        return $latest;
    }

    /**
     * Run a write, refresh the namespace list and the table, and notify the user,
     * or show Cloudflare's error.
     */
    protected function runAndNotify(callable $callback, string $successTitle): void
    {
        try {
            $callback();
        } catch (CloudflareKvException $e) {
            Notification::make()->title(__('Cloudflare returned an error'))->body($e->getMessage())->danger()->send();

            return;
        }

        $this->forgetVisibleNamespaces();
        $this->resetTable();

        Notification::make()->title($successTitle)->success()->send();
    }
}
