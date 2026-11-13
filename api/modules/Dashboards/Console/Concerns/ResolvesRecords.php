<?php

namespace Modules\Dashboards\Console\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Dashboards\Models\Dashboard;
use Modules\Formularios\Models\Form;

trait ResolvesRecords
{
    protected function resolveForm(string $term): ?Form
    {
        return $this->resolveOne(Form::query(), $term, 'Formulário');
    }

    protected function resolveDashboard(string $term): ?Dashboard
    {
        return $this->resolveOne(Dashboard::query(), $term, 'Dashboard');
    }

    /**
     * Aceita ID ou trecho do nome; exige uma única correspondência.
     */
    private function resolveOne(Builder $query, string $term, string $label): ?Model
    {
        $term = trim($term);
        $matches = ctype_digit($term)
            ? $query->whereKey((int) $term)->get()
            : $query->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')->get();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $this->error($matches->isEmpty() ? "{$label} {$term} não encontrado." : "Mais de um registro corresponde a {$term}; use o ID.");
        $matches->each(fn (Model $model) => $this->line("  #{$model->getKey()} {$model->name}"));

        return null;
    }
}
