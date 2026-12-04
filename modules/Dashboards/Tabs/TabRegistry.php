<?php

namespace Modules\Dashboards\Tabs;

use Illuminate\Contracts\Container\Container;

/**
 * Tipos de aba disponíveis. Uma aba nova = uma classe TabType registrada aqui.
 */
final class TabRegistry
{
    /** @var array<string, class-string<TabType>> */
    private const TYPES = [
        GoalsBySectorTab::TYPE => GoalsBySectorTab::class,
        SectorHistoryTab::TYPE => SectorHistoryTab::class,
        QuestionsAuditTab::TYPE => QuestionsAuditTab::class,
        IndicatorAnalysisTab::TYPE => IndicatorAnalysisTab::class,
        ScihHygieneTab::TYPE => ScihHygieneTab::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function resolve(string $type): ?TabType
    {
        $class = self::TYPES[$type] ?? null;

        return $class ? $this->container->make($class) : null;
    }

    public function has(string $type): bool
    {
        return array_key_exists($type, self::TYPES);
    }
}
