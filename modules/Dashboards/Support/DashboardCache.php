<?php

namespace Modules\Dashboards\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Versão do cache das abas (Redis/database). Sobe quando uma avaliação é
 * gravada: a próxima leitura recalcula. Refresh manual usa ?fresh=1.
 */
final class DashboardCache
{
    public const GENERATION = 'dashboards.generation';

    public static function generation(): int
    {
        return (int) Cache::get(self::GENERATION, 1);
    }

    public static function bump(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        Cache::forever(self::GENERATION, self::generation() + 1);
    }
}
