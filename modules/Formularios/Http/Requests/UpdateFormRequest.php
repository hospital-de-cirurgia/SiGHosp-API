<?php

namespace Modules\Formularios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\Question;

class UpdateFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('form')) ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'presentation' => ['sometimes', Rule::in(Form::PRESENTATIONS)],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'sector_ids' => ['sometimes', 'array'],
            'sector_ids.*' => ['integer', 'distinct', 'exists:sectors,id'],
            'active' => ['sometimes', 'boolean'],
            'identification' => ['sometimes', 'array'],
            'identification.*' => [Rule::in(Form::IDENTIFICATION_MODES)],
            'identification_fields' => ['sometimes', 'array'],
            'identification_fields.*.id' => ['sometimes', 'integer'],
            'identification_fields.*.key' => ['nullable', 'string', 'max:64'],
            'identification_fields.*.label' => ['required', 'string', 'max:255'],
            'identification_fields.*.input_type' => ['required', Rule::in(['text', 'textarea', 'number', 'date', 'datetime', 'select'])],
            'identification_fields.*.required' => ['sometimes', 'boolean'],
            'identification_fields.*.col_size' => ['nullable', 'string', 'max:32'],
            'identification_fields.*.placeholder' => ['nullable', 'string', 'max:255'],
            'identification_fields.*.icon' => ['nullable', 'string', 'max:45'],
            'identification_fields.*.options_source' => ['nullable', Rule::in(['sectors', 'static'])],
            'identification_fields.*.option_ids' => ['sometimes', 'array'],
            'identification_fields.*.option_ids.*' => ['integer'],
            'identification_fields.*.options' => ['sometimes', 'array'],
            'identification_fields.*.options.*.value' => ['required_with:identification_fields.*.options', 'string', 'max:255'],
            'identification_fields.*.options.*.label' => ['required_with:identification_fields.*.options', 'string', 'max:255'],
            'identification_fields.*.maps_to' => ['nullable', Rule::in(['patient', 'sector', 'attendance'])],
            'questions' => ['sometimes', 'array', 'min:1'],
            'questions.*.id' => ['sometimes', 'integer', 'distinct'],
            'questions.*.text' => ['required_with:questions', 'string', 'max:1000'],
            'questions.*.icon_url' => ['nullable', 'url:http,https', 'max:2048'],
            'questions.*.group_name' => ['nullable', 'string', 'max:255'],
            'questions.*.group_name_slim' => ['nullable', 'string', 'max:64'],
            'questions.*.group_type' => ['sometimes', Rule::in(Question::GROUP_TYPES)],
            'questions.*.input_type' => ['required_with:questions', Rule::in(['text', 'textarea', 'number', 'date', 'time', 'datetime', 'select', 'radio', 'checkbox'])],
            'questions.*.required' => ['sometimes', 'boolean'],
            'questions.*.generates_indicator' => ['sometimes', 'nullable', 'boolean'],
            'questions.*.active' => ['sometimes', 'boolean'],
            'questions.*.options' => ['sometimes', 'array'],
            'questions.*.options.*.label' => ['required', 'string', 'max:255'],
            'questions.*.options.*.indicator_tone' => ['sometimes', 'nullable', Rule::in(['yes', 'no', 'na'])],
            'visibility_rules' => ['sometimes', 'array'],
            'visibility_rules.*.name' => ['required', 'string', 'max:255'],
            'visibility_rules.*.match_type' => ['required', Rule::in(['sector_in', 'sector_pattern'])],
            'visibility_rules.*.match_value' => ['required', 'array'],
            'visibility_rules.*.match_value.sector_ids' => ['sometimes', 'array'],
            'visibility_rules.*.match_value.sector_ids.*' => ['integer', 'exists:sectors,id'],
            'visibility_rules.*.match_value.pattern' => ['sometimes', 'string', 'max:255'],
            'visibility_rules.*.effect' => ['required', Rule::in(['hide', 'show_only'])],
            'visibility_rules.*.active' => ['sometimes', 'boolean'],
            'visibility_rules.*.question_ids' => ['required', 'array', 'min:1'],
            'visibility_rules.*.question_ids.*' => ['integer'],
        ];
    }
}
