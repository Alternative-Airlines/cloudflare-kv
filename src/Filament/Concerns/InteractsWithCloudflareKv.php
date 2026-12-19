<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Concerns;

use AlternativeAirlines\CloudflareKv\CloudflareKv;
use AlternativeAirlines\CloudflareKv\Filament\CloudflareKvPlugin;
use Illuminate\Contracts\Support\Htmlable;

trait InteractsWithCloudflareKv
{
    /** @var array<string, array{id: string, title: string}>|null */
    protected ?array $cachedVisibleNamespaces = null;

    public static function plugin(): CloudflareKvPlugin
    {
        return CloudflareKvPlugin::get();
    }

    public function kv(): CloudflareKv
    {
        return app(CloudflareKv::class);
    }

    public function canEdit(): bool
    {
        return static::plugin()->isEditable();
    }

    /**
     * Every namespace the token can see, narrowed to the plugin's allowlist, keyed by ID.
     *
     * @return array<string, array{id: string, title: string}>
     */
    public function visibleNamespaces(): array
    {
        if ($this->cachedVisibleNamespaces !== null) {
            return $this->cachedVisibleNamespaces;
        }

        $allowlist = static::plugin()->getNamespaceAllowlist();
        $namespaces = [];
        $page = 1;

        do {
            $response = $this->kv()->listNamespaces($page, 100);
            $result = is_array($response) ? ($response['result'] ?? []) : [];

            foreach ($result as $namespace) {
                $id = (string) ($namespace['id'] ?? '');

                if ($id === '' || ($allowlist !== null && ! in_array($id, $allowlist, true))) {
                    continue;
                }

                $namespaces[$id] = ['id' => $id, 'title' => (string) ($namespace['title'] ?? $id)];
            }

            $totalPages = (int) ($response['result_info']['total_pages'] ?? 1);
            $page++;
        } while ($page <= $totalPages && $page <= 50);

        return $this->cachedVisibleNamespaces = $namespaces;
    }

    public function isNamespaceVisible(?string $namespaceId): bool
    {
        return filled($namespaceId) && array_key_exists($namespaceId, $this->visibleNamespaces());
    }

    public function namespaceTitle(?string $namespaceId): string|Htmlable
    {
        return $this->visibleNamespaces()[$namespaceId]['title'] ?? (string) $namespaceId;
    }

    protected function abortUnlessEditable(): void
    {
        abort_unless($this->canEdit(), 403);
    }

    protected function abortUnlessNamespaceVisible(?string $namespaceId): void
    {
        abort_unless($this->isNamespaceVisible($namespaceId), 404);
    }

    protected function forgetVisibleNamespaces(): void
    {
        $this->cachedVisibleNamespaces = null;
    }
}
