<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Widgets;

use AlternativeAirlines\CloudflareKv\Exceptions\CloudflareKvException;
use AlternativeAirlines\CloudflareKv\Filament\Concerns\InteractsWithCloudflareKv;
use AlternativeAirlines\CloudflareKv\Filament\Support\Analytics;
use Filament\Widgets\ChartWidget;

class OperationsChart extends ChartWidget
{
    use InteractsWithCloudflareKv;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '300px';

    /** Daily figures don't change from second to second, so don't poll Cloudflare. */
    protected ?string $pollingInterval = null;

    public ?string $filter = '7d';

    /** @var array{labels: array<int, string>, totals: array<string, int>, series: array<string, array<int, int>>}|null */
    protected ?array $summary = null;

    protected ?string $analyticsError = null;

    protected ?string $namespacesError = null;

    /**
     * Only users the plugin allows can see the chart.
     */
    public static function canView(): bool
    {
        return static::plugin()->isAccessible();
    }

    /**
     * The chart heading.
     */
    public function getHeading(): string
    {
        return __('Operations');
    }

    /**
     * Totals for the period, or why there are none (namespaces or analytics
     * unavailable).
     */
    public function getDescription(): ?string
    {
        $summary = $this->summary();

        if ($this->namespacesError !== null) {
            return __('Couldn’t load namespaces: :message', ['message' => $this->namespacesError]);
        }

        if ($this->analyticsError !== null) {
            return __(Analytics::PERMISSION_NOTICE).' ('.$this->analyticsError.')';
        }

        return collect(Analytics::ACTIONS)
            ->map(fn (string $label, string $action): string => __($label).': '.number_format($summary['totals'][$action]))
            ->join(' · ');
    }

    /**
     * The period options in the chart's filter.
     */
    protected function getFilters(): ?array
    {
        return Analytics::periods();
    }

    /**
     * Draw a line chart.
     */
    protected function getType(): string
    {
        return 'line';
    }

    /**
     * Chart.js data: one line per operation type, one point per day.
     */
    protected function getData(): array
    {
        $summary = $this->summary();
        $colors = ['read' => '#3b82f6', 'write' => '#10b981', 'delete' => '#ef4444', 'list' => '#f59e0b'];

        return [
            'labels' => $summary['labels'],
            'datasets' => collect(Analytics::ACTIONS)->map(fn (string $label, string $action): array => [
                'label' => __($label),
                'data' => $summary['series'][$action],
                'borderColor' => $colors[$action],
                'backgroundColor' => $colors[$action],
            ])->values()->all(),
        ];
    }

    /**
     * Forget the previous period's figures and errors when the period changes.
     */
    public function updatedFilter(): void
    {
        $this->summary = null;
        $this->analyticsError = null;
        $this->namespacesError = null;
    }

    /**
     * Requests per day and in total for each action, over visible namespaces.
     *
     * @return array{labels: array<int, string>, totals: array<string, int>, series: array<string, array<int, int>>}
     */
    public function summary(): array
    {
        if ($this->summary !== null) {
            return $this->summary;
        }

        [$since, $until] = Analytics::range($this->filter);

        $dates = [];
        for ($day = $since; $day->lte($until); $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        $series = array_map(fn () => array_fill_keys($dates, 0), Analytics::ACTIONS);

        $rows = [];
        $visible = [];

        try {
            $visible = $this->visibleNamespaces();
        } catch (CloudflareKvException $e) {
            $this->namespacesError = $e->getMessage();
        }

        if ($this->namespacesError === null) {
            try {
                $rows = $this->kv()->getOperationStats($since->toDateString(), $until->toDateString());
            } catch (CloudflareKvException $e) {
                $this->analyticsError = $e->getMessage();
            }
        }

        foreach ($rows as $row) {
            $action = strtolower($row['actionType']);

            if (! isset($series[$action][$row['date']]) || ! isset($visible[$row['namespaceId']])) {
                continue;
            }

            $series[$action][$row['date']] += $row['requests'];
        }

        return $this->summary = [
            'labels' => $dates,
            'totals' => array_map('array_sum', $series),
            'series' => array_map('array_values', $series),
        ];
    }
}
