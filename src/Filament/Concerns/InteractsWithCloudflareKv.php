<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Concerns;

use AlternativeAirlines\CloudflareKv\CloudflareKv;
use AlternativeAirlines\CloudflareKv\Filament\CloudflareKvPlugin;
use Illuminate\Contracts\Support\Htmlable;

trait InteractsWithCloudflareKv
{
    /** Namespaces requested per page; Cloudflare allows up to 1000. */
    protected const NAMESPACES_PER_PAGE = 1000;

    /** A ceiling on pages fetched, well above Cloudflare's per-account namespace limit. */
    protected const MAX_NAMESPACE_PAGES = 20;

    /** @var array<string, array{id: string, title: string}>|null */
    protected ?array $cachedVisibleNamespaces = null;

    /**
     * The plugin instance registered on the current panel.
     */
    public static function plugin(): CloudflareKvPlugin
    {
        return CloudflareKvPlugin::get();
    }

    /**
     * The Cloudflare KV client from the container.
     */
    public function kv(): CloudflareKv
    {
        return app(CloudflareKv::class);
    }

    /**
     * Whether the current user may make changes, as the plugin decides.
     */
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
        $seen = 0;

        // Cloudflare's result_info has total_count but no total_pages.
        do {
            $response = $this->kv()->listNamespaces($page, self::NAMESPACES_PER_PAGE);
            $result = is_array($response) ? ($response['result'] ?? []) : [];
            $seen += count($result);
            $total = (int) ($response['result_info']['total_count'] ?? $seen);

            foreach ($result as $namespace) {
                $id = (string) ($namespace['id'] ?? '');

                if ($id === '' || ($allowlist !== null && ! in_array($id, $allowlist, true))) {
                    continue;
                }

                $namespaces[$id] = ['id' => $id, 'title' => (string) ($namespace['title'] ?? $id)];
            }

            $page++;
        } while ($result !== [] && $seen < $total && $page <= self::MAX_NAMESPACE_PAGES);

        return $this->cachedVisibleNamespaces = $namespaces;
    }

    /**
     * Whether the namespace exists and is allowed by the plugin. Every read and
     * write checks this, so a hidden namespace can't be reached by URL or a
     * crafted request.
     */
    public function isNamespaceVisible(?string $namespaceId): bool
    {
        return filled($namespaceId) && array_key_exists($namespaceId, $this->visibleNamespaces());
    }

    /**
     * A namespace's title for headings and messages, or its ID when it isn't
     * visible.
     */
    public function namespaceTitle(?string $namespaceId): string|Htmlable
    {
        return $this->visibleNamespaces()[$namespaceId]['title'] ?? (string) $namespaceId;
    }

    /**
     * Refuse a write with 403 when editing is off, even if a request reaches the
     * action.
     */
    protected function abortUnlessEditable(): void
    {
        abort_unless($this->canEdit(), 403);
    }

    /**
     * Refuse with 404 when the namespace isn't visible.
     */
    protected function abortUnlessNamespaceVisible(?string $namespaceId): void
    {
        abort_unless($this->isNamespaceVisible($namespaceId), 404);
    }

    /**
     * Drop the cached namespace list so the next read sees a change, such as a
     * rename.
     */
    protected function forgetVisibleNamespaces(): void
    {
        $this->cachedVisibleNamespaces = null;
    }
}
