<?php

namespace Modules\Dashboards\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Dashboards\Services\DashboardService;

class ExportAlaPdfRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'fresh' => ['sometimes', 'boolean'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'sector_id' => ['nullable', 'integer'],
            'sector_ids' => ['nullable', 'array', 'max:50'],
            'sector_ids.*' => ['integer'],
            'goals' => ['nullable', 'array', 'max:20'],
            'goals.*' => ['string', 'max:100'],
        ];
    }

    /** @return array<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            [$from, $to] = app(DashboardService::class)->period($this);
            if ($from->greaterThan($to) || $from->diffInDays($to) > 366) {
                $validator->errors()->add('to', 'Escolha um período de até 366 dias, com início anterior ao fim.');
            }
        }];
    }
}
