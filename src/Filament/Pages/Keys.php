<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Pages;

use AlternativeAirlines\CloudflareKv\Exceptions\CloudflareKvException;
use AlternativeAirlines\CloudflareKv\Filament\Concerns\HasCloudflareKvNavigation;
use AlternativeAirlines\CloudflareKv\Filament\Concerns\InteractsWithCloudflareKv;
use AlternativeAirlines\CloudflareKv\Filament\Support\Format;
use AlternativeAirlines\CloudflareKv\Filament\Support\KeysPaginator;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

class Keys extends Page implements HasTable
{
    use HasCloudflareKvNavigation;
    use InteractsWithCloudflareKv;
    use InteractsWithTable;

    /** Values longer than this are cut in the viewer. */
    public const VIEWER_LIMIT = 65536;

    /** Values longer than this can't be edited in the form, whatever Livewire allows. */
    public const EDIT_LIMIT = 1048576;

    /** Room left in a Livewire request for the rest of the page's state. */
    public const LIVEWIRE_HEADROOM = 65536;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $slug = 'cloudflare-kv/keys';

    protected static ?int $navigationSort = 2;

    #[Url]
    public ?string $namespace = null;

    /**
     * Cloudflare cursors for pages already seen, per namespace/search/page size.
     *
     * @var array<string, array<int, string>>
     */
    public array $cursors = [];

    protected ?string $loadError = null;

    /**
     * The label in the panel's navigation.
     */
    public static function getNavigationLabel(): string
    {
        return __('Keys');
    }

    /**
     * The page heading.
     */
    public function getTitle(): string
    {
        return __('KV keys');
    }

    /**
     * Open the namespace from the URL when it is visible, or the first visible one
     * otherwise.
     */
    public function mount(): void
    {
        $this->ensureValidNamespace();
    }

    /**
     * After the namespace changes, check it is visible and start again from the
     * first page of keys.
     */
    public function updatedNamespace(): void
    {
        $this->ensureValidNamespace();
        $this->cursors = [];
        $this->resetTable();
    }

    /**
     * Replace a missing or hidden namespace with the first visible one, and record
     * the error if namespaces can't be loaded.
     */
    protected function ensureValidNamespace(): void
    {
        try {
            if (! $this->isNamespaceVisible($this->namespace)) {
                $this->namespace = array_key_first($this->visibleNamespaces());
            }
        } catch (CloudflareKvException $e) {
            $this->namespace = null;
            $this->loadError = $e->getMessage();
        }
    }

    /**
     * The namespace picker above the keys table.
     */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('namespace')
                ->label(__('Namespace'))
                ->options(fn (): array => $this->namespaceOptions())
                ->selectablePlaceholder(false)
                ->searchable()
                ->live(),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * Visible namespaces for the picker, as ID => title. Empty when they can't be
     * loaded; the table shows the error.
     *
     * @return array<string, string>
     */
    protected function namespaceOptions(): array
    {
        try {
            return array_map(fn (array $namespace): string => $namespace['title'], $this->visibleNamespaces());
        } catch (CloudflareKvException) {
            return [];
        }
    }

    /**
     * The keys table: Cloudflare is the data source, so searching, paging and
     * every action go through the API.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, int|string $page, int|string $recordsPerPage): KeysPaginator => $this->keyRecords($search, (int) $page, (int) $recordsPerPage))
            ->searchable()
            ->searchPlaceholder(__('Search by key prefix'))
            ->paginationPageOptions([25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->selectCurrentPageOnly()
            ->columns([
                TextColumn::make('name')
                    ->label(__('Key'))
                    ->fontFamily(FontFamily::Mono)
                    ->wrap()
                    ->copyable(),
                TextColumn::make('expires_at')
                    ->label(__('Expires'))
                    ->dateTime()
                    ->placeholder(__('Never')),
                TextColumn::make('metadata_json')
                    ->label(__('Metadata'))
                    ->fontFamily(FontFamily::Mono)
                    ->limit(60)
                    ->placeholder('—'),
            ])
            ->recordAction('view')
            ->headerActions([
                Action::make('create')
                    ->label(__('New key'))
                    ->icon(Heroicon::Plus)
                    ->visible(fn (): bool => $this->canEdit() && filled($this->namespace))
                    ->authorize(fn (): bool => $this->canEdit())
                    ->modalHeading(fn (): string => __('New key in :namespace', ['namespace' => $this->namespaceTitle($this->namespace)]))
                    ->fillForm(['expiry' => 'never'])
                    ->schema($this->valueForm(withKey: true))
                    ->action(function (array $data): void {
                        $this->writeKey($data['key'], $data, __('Key “:key” saved', ['key' => $data['key']]));
                    }),
            ])
            ->recordActions([
                Action::make('view')
                    ->label(__('View'))
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (array $record): string => $record['name'])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Close'))
                    ->schema(fn (array $record): array => $this->viewerSchema($record)),
                Action::make('edit')
                    ->label(__('Edit'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('gray')
                    ->visible(fn (): bool => $this->canEdit())
                    ->authorize(fn (): bool => $this->canEdit())
                    ->modalHeading(fn (array $record): string => __('Edit “:key”', ['key' => $record['name']]))
                    ->fillForm(fn (array $record, Action $action): array => $this->editFormData($record, $action))
                    ->schema($this->valueForm(withKey: false))
                    ->action(function (array $data, array $record): void {
                        $this->writeKey($record['name'], $data, __('Key “:key” saved', ['key' => $record['name']]), $record['expiration']);
                    }),
                Action::make('delete')
                    ->label(__('Delete'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (): bool => $this->canEdit())
                    ->authorize(fn (): bool => $this->canEdit())
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => __('Delete “:key”?', ['key' => $record['name']]))
                    ->modalDescription(fn (array $record): string => __('This removes “:key” from :namespace. It can’t be undone.', [
                        'key' => $record['name'],
                        'namespace' => $this->namespaceTitle($this->namespace),
                    ]))
                    ->action(function (array $record): void {
                        $this->guardWrite();

                        $this->runAndNotify(
                            fn () => $this->kv()->deleteValue($this->namespace, $record['name']),
                            __('Key “:key” deleted', ['key' => $record['name']]),
                        );
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('delete')
                    ->label(__('Delete selected'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (): bool => $this->canEdit())
                    ->authorize(fn (): bool => $this->canEdit())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Collection $records): string => trans_choice('Delete :count key?|Delete :count keys?', $records->count(), ['count' => $records->count()]))
                    ->modalDescription(fn (Collection $records): string => __('This removes :keys from :namespace. It can’t be undone.', [
                        'keys' => $this->listKeyNames($records),
                        'namespace' => $this->namespaceTitle($this->namespace),
                    ]))
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records): void {
                        $this->guardWrite();

                        $names = $records->pluck('name')->values()->all();

                        $this->runAndNotify(
                            fn () => $this->kv()->deleteBulkValues($this->namespace, $names),
                            trans_choice(':count key deleted|:count keys deleted', count($names), ['count' => count($names)]),
                        );
                    }),
            ])
            ->emptyStateHeading(fn (): string => match (true) {
                filled($this->loadError) => __('Couldn’t load keys'),
                blank($this->namespace) => __('No namespace to show'),
                default => __('No keys'),
            })
            ->emptyStateDescription(fn (): ?string => $this->loadError);
    }

    /**
     * Fetch one page of keys for the table.
     *
     * Cloudflare pages with cursors, not page numbers, so the cursor for each next
     * page is kept per namespace, search and page size. A page without a known
     * cursor (after a reload, say) goes back to page 1.
     */
    protected function keyRecords(?string $search, int $page, int $perPage): KeysPaginator
    {
        $perPage = max(10, min(1000, $perPage ?: 50));
        $options = ['pageName' => $this->getTablePaginationPageName()];

        if (! $this->isSafeNamespace()) {
            return new KeysPaginator([], $perPage, 1, false, $options);
        }

        $context = md5($this->namespace.'|'.$search.'|'.$perPage);
        $this->cursors = [$context => $this->cursors[$context] ?? []];
        $cursor = null;

        if ($page > 1) {
            $cursor = $this->cursors[$context][$page] ?? null;

            if ($cursor === null) {
                $page = 1;
                $this->setPage(1, $this->getTablePaginationPageName());
            }
        }

        try {
            $response = $this->kv()->listKeys($this->namespace, $cursor, $perPage, filled($search) ? $search : null);
        } catch (CloudflareKvException $e) {
            $this->loadError = $e->getMessage();

            return new KeysPaginator([], $perPage, $page, false, $options);
        }

        $next = $response['result_info']['cursor'] ?? null;

        if (filled($next)) {
            $this->cursors[$context][$page + 1] = $next;
        }

        $records = [];

        foreach ($response['result'] ?? [] as $key) {
            $name = (string) $key['name'];
            $metadata = $key['metadata'] ?? null;

            $records[$name] = [
                'name' => $name,
                'expiration' => isset($key['expiration']) ? (int) $key['expiration'] : null,
                'expires_at' => isset($key['expiration']) ? CarbonImmutable::createFromTimestamp($key['expiration'])->toIso8601String() : null,
                'metadata' => $metadata,
                'metadata_json' => $metadata === null ? null : json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ];
        }

        return new KeysPaginator($records, $perPage, $page, filled($next), $options);
    }

    /**
     * Whether the current namespace is visible, treating a failure to load
     * namespaces as "no".
     */
    protected function isSafeNamespace(): bool
    {
        try {
            return $this->isNamespaceVisible($this->namespace);
        } catch (CloudflareKvException $e) {
            $this->loadError = $e->getMessage();

            return false;
        }
    }

    /**
     * The fields shown in the key viewer.
     *
     * @param  array<string, mixed>  $record
     * @return array<int, TextEntry>
     */
    protected function viewerSchema(array $record): array
    {
        abort_unless($this->isSafeNamespace(), 404);

        return [
            TextEntry::make('name')
                ->label(__('Key'))
                ->state($record['name'])
                ->fontFamily(FontFamily::Mono)
                ->copyable(),
            TextEntry::make('expires_at')
                ->label(__('Expires'))
                ->state($record['expires_at'])
                ->dateTime()
                ->placeholder(__('Never')),
            TextEntry::make('metadata')
                ->label(__('Metadata'))
                ->state($record['metadata'] === null ? null : $this->preformatted(json_encode($record['metadata'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
                ->placeholder(__('None')),
            TextEntry::make('value')
                ->label(__('Value'))
                ->state(fn (): HtmlString => $this->displayValue($record['name'])),
        ];
    }

    /**
     * A value prepared for the viewer: JSON is pretty-printed, binary values
     * aren't shown, and values over VIEWER_LIMIT are cut with a note.
     */
    protected function displayValue(string $key): HtmlString
    {
        try {
            $raw = $this->kv()->getRawValue($this->namespace, $key);
        } catch (CloudflareKvException $e) {
            return new HtmlString(e(__('Couldn’t load the value: :message', ['message' => $e->getMessage()])));
        }

        $size = strlen($raw);

        if (! mb_check_encoding($raw, 'UTF-8')) {
            return new HtmlString(e(__('Binary value (:size), not shown.', ['size' => Format::bytes($size)])));
        }

        if ($size > self::VIEWER_LIMIT) {
            $shown = mb_strcut($raw, 0, self::VIEWER_LIMIT, 'UTF-8');

            return $this->preformatted($shown, __('Showing the first :shown of :size.', [
                'shown' => Format::bytes(self::VIEWER_LIMIT),
                'size' => Format::bytes($size),
            ]));
        }

        $decoded = json_decode($raw, true);

        if (is_array($decoded)) {
            $raw = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return $this->preformatted($raw);
    }

    /**
     * Escaped text in a <pre> block, with an optional note above it.
     */
    protected function preformatted(string $text, ?string $note = null): HtmlString
    {
        $html = '<pre style="white-space: pre-wrap; word-break: break-all; font-family: ui-monospace, monospace; font-size: 0.8125rem;">'.e($text).'</pre>';

        if ($note !== null) {
            $html = '<p style="opacity: .7; margin-bottom: .5rem;">'.e($note).'</p>'.$html;
        }

        return new HtmlString($html);
    }

    /**
     * The fields for creating or editing a key. Creating also asks for the key
     * name.
     *
     * @return array<int, mixed>
     */
    protected function valueForm(bool $withKey): array
    {
        return array_values(array_filter([
            $withKey ? TextInput::make('key')
                ->label(__('Key'))
                ->required()
                ->maxLength(512)
                ->notIn(['.', '..'])
                ->helperText(__('If the key already exists, its value is replaced.')) : null,
            Textarea::make('value')
                ->label(__('Value'))
                ->rows(10)
                ->extraInputAttributes(['style' => 'font-family: ui-monospace, monospace;']),
            Textarea::make('metadata')
                ->label(__('Metadata (JSON)'))
                ->rows(3)
                ->json()
                ->rule(fn (): \Closure => function (string $attribute, $value, \Closure $fail): void {
                    if (blank($value)) {
                        return;
                    }

                    $decoded = json_decode((string) $value, true);

                    if (! is_array($decoded)) {
                        $fail(__('Metadata must be a JSON object or array.'));

                        return;
                    }

                    // Measure what putValue() sends (compact JSON), not the pretty-printed form text.
                    if (strlen((string) json_encode($decoded)) > 1024) {
                        $fail(__('Metadata can be at most 1024 bytes.'));
                    }
                })
                ->extraInputAttributes(['style' => 'font-family: ui-monospace, monospace;']),
            Select::make('expiry')
                ->label(__('Expires'))
                ->options([
                    'never' => __('Never'),
                    'ttl' => __('After a number of seconds'),
                    'at' => __('At a date and time'),
                ])
                ->default('never')
                ->selectablePlaceholder(false)
                ->live(),
            TextInput::make('expiration_ttl')
                ->label(__('Seconds until it expires'))
                ->integer()
                ->minValue(60)
                ->required(fn (Get $get): bool => $get('expiry') === 'ttl')
                ->visible(fn (Get $get): bool => $get('expiry') === 'ttl'),
            DateTimePicker::make('expires_at')
                ->label(__('Expires at'))
                ->seconds(false)
                ->required(fn (Get $get): bool => $get('expiry') === 'at')
                ->visible(fn (Get $get): bool => $get('expiry') === 'at'),
        ]));
    }

    /**
     * Fill the edit form from the key's current value, metadata and expiry.
     *
     * The form doesn't open for binary values, which the text editor would
     * corrupt, for values over EDIT_LIMIT, or for values too large to save within
     * Livewire's request size cap.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    protected function editFormData(array $record, Action $action): array
    {
        abort_unless($this->isSafeNamespace(), 404);

        $value = $this->kv()->getRawValue($this->namespace, $record['name']);

        // A textarea would corrupt binary values on save, and very large ones swamp the page.
        $problem = match (true) {
            ! mb_check_encoding($value, 'UTF-8') => __('It is binary data, which the text editor would corrupt.'),
            strlen($value) > self::EDIT_LIMIT => __('It is :size; the editor takes up to :limit.', [
                'size' => Format::bytes(strlen($value)),
                'limit' => Format::bytes(self::EDIT_LIMIT),
            ]),
            ! $this->fitsInLivewireRequest($value) => __('It is :size, too large to save through this form. Raise livewire.payload.max_size to edit larger values.', [
                'size' => Format::bytes(strlen($value)),
            ]),
            default => null,
        };

        if ($problem !== null) {
            Notification::make()
                ->title(__('This value can’t be edited here'))
                ->body($problem)
                ->warning()
                ->send();

            $action->cancel();
        }

        return [
            'value' => $value,
            'metadata' => $record['metadata'] === null ? null : json_encode($record['metadata'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            // Keep the current expiry: a write without one would remove it.
            'expiry' => $record['expiration'] ? 'at' : 'never',
            'expires_at' => $record['expiration'] ? $this->localTime($record['expiration'])->toDateTimeString() : null,
        ];
    }

    /**
     * Whether saving the edit form could carry this value within Livewire's
     * request size cap (livewire.payload.max_size; null means no cap).
     *
     * Saving sends the value twice, in the page state and as the edit, JSON
     * encoded, next to the rest of the page's state. PHP's default encoding
     * escapes at least as much as the browser does, so this errs on the safe side.
     */
    protected function fitsInLivewireRequest(string $value): bool
    {
        $maxPayload = config('livewire.payload.max_size');

        if (! is_numeric($maxPayload)) {
            return true;
        }

        return 2 * strlen((string) json_encode($value)) + self::LIVEWIRE_HEADROOM <= (int) $maxPayload;
    }

    /**
     * Validate access and write a key from the form data.
     *
     * @param  array<string, mixed>  $data
     * @param  int|null  $currentExpiration  The key's expiry before the edit, kept exactly when the picked time is unchanged.
     */
    protected function writeKey(string $key, array $data, string $successTitle, ?int $currentExpiration = null): void
    {
        $this->guardWrite();

        $metadata = filled($data['metadata'] ?? null) ? json_decode($data['metadata'], true) : null;
        $ttl = ($data['expiry'] ?? 'never') === 'ttl' ? (int) $data['expiration_ttl'] : null;
        $expiration = $this->chosenExpiration($data, $currentExpiration);

        $this->runAndNotify(
            fn () => $this->kv()->putValue($this->namespace, $key, (string) ($data['value'] ?? ''), $metadata ?: null, $ttl, $expiration),
            $successTitle,
        );
    }

    /**
     * The expiry timestamp picked in the form, or null when none was picked.
     *
     * The picker works in the app's timezone and has no seconds, so an expiry
     * left on the same minute keeps its exact original timestamp.
     *
     * @param  array<string, mixed>  $data
     */
    protected function chosenExpiration(array $data, ?int $currentExpiration): ?int
    {
        if (($data['expiry'] ?? 'never') !== 'at' || blank($data['expires_at'] ?? null)) {
            return null;
        }

        $chosen = CarbonImmutable::parse($data['expires_at'], date_default_timezone_get());

        if ($currentExpiration !== null && $chosen->format('Y-m-d H:i') === $this->localTime($currentExpiration)->format('Y-m-d H:i')) {
            return $currentExpiration;
        }

        return $chosen->getTimestamp();
    }

    /**
     * A Unix timestamp in the app's timezone, which is what Filament's date picker
     * shows and sends back (Carbon would otherwise give UTC).
     */
    protected function localTime(int $timestamp): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($timestamp, date_default_timezone_get());
    }

    /**
     * Every write needs editing to be on and the namespace to be visible.
     */
    protected function guardWrite(): void
    {
        $this->abortUnlessEditable();
        $this->abortUnlessNamespaceVisible($this->namespace);
    }

    /**
     * Quoted key names for a confirmation message: up to ten, then how many more.
     *
     * @param  Collection<array-key, array<string, mixed>>  $records
     */
    protected function listKeyNames(Collection $records): string
    {
        $names = $records->pluck('name')->map(fn ($name): string => '“'.$name.'”');

        if ($names->count() <= 10) {
            return $names->join(', ', ' '.__('and').' ');
        }

        return __(':keys and :count more', ['keys' => $names->take(10)->join(', '), 'count' => $names->count() - 10]);
    }

    /**
     * Run a write, then refresh the table and notify the user, or show
     * Cloudflare's error.
     */
    protected function runAndNotify(callable $callback, string $successTitle): void
    {
        try {
            $callback();
        } catch (CloudflareKvException $e) {
            Notification::make()->title(__('Cloudflare returned an error'))->body($e->getMessage())->danger()->send();

            return;
        }

        $this->resetTable();

        Notification::make()
            ->title($successTitle)
            ->body(__('Changes can take up to 60 seconds to show everywhere.'))
            ->success()
            ->send();
    }
}
