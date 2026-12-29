<?php

namespace App\Http\Requests;

use App\Service\V1\EventPublisher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->canManageCommunications();
    }

    public function rules(): array
    {
        $all = $this->input('audience') === 'all';
        $month = is_numeric($this->input('event_type_id')) && EventPublisher::manualTypes()->where('id', (int) $this->input('event_type_id'))->value('requires_month');

        return [
            'version' => [$this->isMethod('put') ? 'required' : 'sometimes', 'integer', 'min:1'],
            'event_type_id' => ['required', 'integer', Rule::exists('event_types', 'id')->whereNull('code')->where('enabled', true)],
            'title' => ['required', 'string', 'max:140'],
            'body' => ['required', 'string', 'max:3000'],
            'month' => [Rule::requiredIf((bool) $month), 'nullable', 'date_format:Y-m'],
            'audience' => ['required', Rule::in(['all', 'users', 'managers', 'staff'])],
            'target_ids' => ['present', 'array', 'list', $all ? 'size:0' : 'min:1', 'max:500'],
            'target_ids.*' => ['integer', 'distinct', $this->input('audience') === 'users' ? Rule::exists('users', 'id') : Rule::exists('sectors', 'id')->where('active', true)],
            'push' => ['required', 'boolean', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value && ! EventPublisher::pushEnabled()) {
                    $fail('O envio por push ainda não está configurado.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return ['month.required' => 'Informe a competência do comunicado.', 'target_ids.min' => 'Selecione pelo menos um destinatário ou setor.'];
    }
}
