<?php

namespace Modules\Formularios\Services;

use App\Exceptions\DomainException;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Dashboards\Support\DashboardCache;
use Modules\Formularios\Models\EvaluationIdentificationValue;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\FormIdentificationField;
use Modules\Formularios\Models\FormVisibilityRule;
use Modules\Formularios\Models\Question;

class FormService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $query = Form::query()
            ->visibleTo($user)
            ->with(['sector:id,name,active', 'identificationFieldDefs'])
            ->withCount(['questions', 'evaluations', 'allowedSectors'])
            ->when(array_key_exists('active', $filters) && $filters['active'] !== null, fn ($builder) => $builder->where('active', (bool) $filters['active']))
            ->when(trim($filters['search'] ?? '') !== '', function ($builder) use ($filters) {
                $term = '%'.addcslashes(trim($filters['search']), '%_\\').'%';
                $builder->where(function ($inner) use ($term) {
                    $inner->where('name', 'like', $term)
                        ->orWhereHas('sector', fn ($sector) => $sector->where('name', 'like', $term));
                });
            })
            ->when(isset($filters['sector_id']), fn ($builder) => $builder->where('sector_id', $filters['sector_id']));

        match ($filters['sort'] ?? 'recent') {
            'name' => $query->orderBy('name'),
            'updated' => $query->orderByDesc('updated_at'),
            default => null,
        };

        return $query->orderByDesc('id')->paginate(
            $filters['per_page'] ?? 20,
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );
    }

    /**
     * @return array{active: int, total: int}
     */
    public function summary(User $user): array
    {
        $counts = Form::query()
            ->visibleTo($user)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when active = 1 then 1 else 0 end) as active')
            ->first();

        return [
            'active' => (int) ($counts->active ?? 0),
            'total' => (int) ($counts->total ?? 0),
        ];
    }

    /**
     * @return array{unchanged: true}|array{unchanged: false, form: Form}
     */
    public function show(Form $form, ?string $known): array
    {
        if (is_string($known) && $known === $form->updated_at?->toIso8601String()) {
            return ['unchanged' => true];
        }

        return ['unchanged' => false, 'form' => $this->loadForm($form)];
    }

    /**
     * @return Collection<int, User>
     */
    public function users(Form $form): Collection
    {
        return $form->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email']);
    }

    /**
     * @param  array<int, int|string>  $userIds
     * @return Collection<int, User>
     */
    public function syncUsers(Form $form, array $userIds): Collection
    {
        $form->users()->sync(array_map('intval', $userIds));

        return $this->users($form);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Form
    {
        return DB::transaction(function () use ($user, $data) {
            $form = Form::query()->create([
                'name' => $this->normalizeName((string) $data['name']),
                'presentation' => $data['presentation'] ?? Form::PRESENTATION_STANDARD,
                'sector_id' => $data['sector_id'] ?? null,
                'active' => $data['active'] ?? true,
                'identification' => $this->legacyIdentificationFromInput($data),
                'created_by' => $user->id,
            ]);

            $this->syncIdentificationFields($form, $data);
            $this->syncQuestions($form, $data['questions']);
            $this->syncSectors($form, $data['sector_ids'] ?? []);
            $form->users()->syncWithoutDetaching([$user->id]);

            return $this->loadForm($form);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Form $form, array $data): Form
    {
        return DB::transaction(function () use ($form, $data) {
            $form->fill([
                'name' => $this->normalizeName((string) $data['name']),
                'presentation' => $data['presentation'] ?? $form->presentation,
                'sector_id' => $data['sector_id'] ?? null,
                'active' => $data['active'] ?? $form->active,
                'identification' => array_key_exists('identification_fields', $data) || array_key_exists('identification', $data)
                    ? $this->legacyIdentificationFromInput($data)
                    : $form->identificationFields(),
            ])->save();

            if (array_key_exists('identification_fields', $data) || array_key_exists('identification', $data)) {
                $this->syncIdentificationFields($form, $data);
            }

            if (array_key_exists('questions', $data)) {
                $this->syncQuestions($form, $data['questions'], $form->evaluations()->exists());
                DB::afterCommit(fn () => DashboardCache::bump());
            }

            if (array_key_exists('sector_ids', $data)) {
                $this->syncSectors($form, $data['sector_ids']);
            } else {
                $this->assertDefaultSectorAllowed($form);
            }

            if (array_key_exists('visibility_rules', $data)) {
                $this->syncVisibilityRules($form, (array) $data['visibility_rules']);
            }

            $form->touch();

            return $this->loadForm($form->fresh());
        });
    }

    private function loadForm(Form $form): Form
    {
        return $form->load([
            'sector',
            'allowedSectors',
            'identificationFieldDefs',
            'visibilityRules.questions' => fn ($query) => $query->withTrashed(),
            'questions' => fn ($query) => $query->withTrashed()->orderBy('position')->orderBy('id')->with('options'),
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rules
     */
    private function syncVisibilityRules(Form $form, array $rules): void
    {
        foreach ($form->visibilityRules()->with('questions:id')->get() as $rule) {
            $rule->questions()->detach();
            $rule->delete();
        }

        $formQuestionIds = array_fill_keys(
            $form->questions()->withTrashed()->pluck('id')->map(fn ($id) => (int) $id)->all(),
            true,
        );

        foreach (array_values($rules) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $name = trim((string) ($item['name'] ?? ''));
            $matchType = (string) ($item['match_type'] ?? '');
            $effect = (string) ($item['effect'] ?? '');
            $matchValue = is_array($item['match_value'] ?? null) ? $item['match_value'] : [];
            $questionIds = array_values(array_unique(array_filter(
                array_map('intval', (array) ($item['question_ids'] ?? [])),
                fn (int $id) => $id > 0 && isset($formQuestionIds[$id]),
            )));

            if ($name === '' || ! in_array($matchType, FormVisibilityRule::MATCH_TYPES, true) || ! in_array($effect, FormVisibilityRule::EFFECTS, true)) {
                throw new DomainException('Regra de visibilidade inválida.');
            }

            if ($questionIds === []) {
                throw new DomainException("A regra \"{$name}\" precisa de ao menos uma pergunta.");
            }

            $matchValue = $this->normalizeMatchValue($matchType, $matchValue, $name);

            $rule = $form->visibilityRules()->create([
                'name' => $name,
                'match_type' => $matchType,
                'match_value' => $matchValue,
                'effect' => $effect,
                'position' => $index,
                'active' => array_key_exists('active', $item) ? (bool) $item['active'] : true,
            ]);
            $rule->questions()->sync($questionIds);
        }

        $form->unsetRelation('visibilityRules');
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function normalizeMatchValue(string $matchType, array $value, string $name): array
    {
        if ($matchType === 'sector_in') {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($value['sector_ids'] ?? [])), fn ($id) => $id > 0)));
            if ($ids === []) {
                throw new DomainException("A regra \"{$name}\" precisa de ao menos um setor.");
            }

            return ['sector_ids' => $ids];
        }

        $pattern = trim((string) ($value['pattern'] ?? ''));
        if ($pattern === '') {
            throw new DomainException("A regra \"{$name}\" precisa de um padrão de setor.");
        }
        if (@preg_match($pattern, '') === false) {
            throw new DomainException("A regra \"{$name}\" tem um padrão de setor inválido.");
        }

        return ['pattern' => $pattern];
    }

    /**
     * @param  array<int, int|string>  $sectorIds
     */
    private function syncSectors(Form $form, array $sectorIds): void
    {
        $form->allowedSectors()->sync(array_map('intval', $sectorIds));
        $form->unsetRelation('allowedSectors');
        $this->assertDefaultSectorAllowed($form);
    }

    private function assertDefaultSectorAllowed(Form $form): void
    {
        $sectorId = $form->sector_id ? (int) $form->sector_id : null;
        if ($sectorId === null || $form->allowsSector($sectorId)) {
            return;
        }

        // Dado legado inconsistente: não bloqueia salvar regras/identificação.
        $form->forceFill(['sector_id' => null])->save();
    }

    public function delete(Form $form): void
    {
        if ($form->evaluations()->exists()) {
            throw new DomainException('Este formulário já tem avaliações e não pode ser excluído.');
        }

        $form->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncIdentificationFields(Form $form, array $data): void
    {
        $items = array_key_exists('identification_fields', $data)
            ? (array) $data['identification_fields']
            : $this->fieldsFromLegacyModes((array) ($data['identification'] ?? []));

        $existing = $form->identificationFieldDefs()->get()->keyBy('id');
        $existingByKey = $existing->keyBy('key');
        $kept = [];

        $usedKeys = [];
        foreach (array_values($items) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = trim((string) ($item['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $inputType = (string) ($item['input_type'] ?? 'text');
            if (! in_array($inputType, FormIdentificationField::INPUT_TYPES, true)) {
                throw new DomainException('Tipo de campo de identificação inválido.');
            }

            $key = trim((string) ($item['key'] ?? ''));
            if ($key === '') {
                $key = Str::slug($label, '_');
            }
            $key = Str::lower(Str::substr(preg_replace('/[^a-zA-Z0-9_]+/', '_', $key) ?: 'campo', 0, 64));
            if (isset($usedKeys[$key])) {
                $key = $key.'_'.($index + 1);
            }
            $usedKeys[$key] = true;

            $mapsTo = $item['maps_to'] ?? null;
            $mapsTo = in_array($mapsTo, FormIdentificationField::MAPS_TO, true) ? $mapsTo : null;

            $optionsSource = $item['options_source'] ?? null;
            if ($mapsTo === 'sector') {
                $optionsSource = 'sectors';
                $inputType = 'select';
            }
            $optionsSource = in_array($optionsSource, ['sectors', 'static'], true) ? $optionsSource : ($inputType === 'select' ? 'static' : null);

            $options = [];
            if ($optionsSource === 'static') {
                foreach ((array) ($item['options'] ?? []) as $option) {
                    if (is_array($option)) {
                        $value = trim((string) ($option['value'] ?? $option['label'] ?? ''));
                        $optLabel = trim((string) ($option['label'] ?? $value));
                    } else {
                        $value = trim((string) $option);
                        $optLabel = $value;
                    }
                    if ($value === '') {
                        continue;
                    }
                    $options[] = ['value' => $value, 'label' => $optLabel !== '' ? $optLabel : $value];
                }
                if ($options === []) {
                    throw new DomainException("Campo \"{$label}\" precisa de opções.");
                }
            }

            $optionIds = array_values(array_filter(array_map('intval', (array) ($item['option_ids'] ?? [])), fn ($id) => $id > 0));

            $attributes = [
                'key' => $key,
                'label' => $label,
                'input_type' => $inputType,
                'required' => (bool) ($item['required'] ?? false),
                'position' => $index,
                'col_size' => isset($item['col_size']) ? Str::substr((string) $item['col_size'], 0, 32) : null,
                'placeholder' => isset($item['placeholder']) ? Str::substr(trim((string) $item['placeholder']), 0, 255) : null,
                'icon' => isset($item['icon']) ? Str::substr(trim((string) $item['icon']), 0, 45) : null,
                'options_source' => $optionsSource,
                'option_ids' => $optionIds !== [] ? $optionIds : null,
                'options' => $options !== [] ? $options : null,
                'maps_to' => $mapsTo,
            ];

            $requestedId = isset($item['id']) ? (int) $item['id'] : 0;
            $field = $requestedId > 0 ? $existing->get($requestedId) : null;
            if (! $field) {
                $field = $existingByKey->get($key);
            }
            if ($field && isset($kept[$field->id])) {
                $field = null;
            }

            if ($field) {
                $previousKey = $field->key;
                $field->update($attributes);
                $kept[$field->id] = true;
                $existingByKey->forget($previousKey);
                $existingByKey->put($key, $field);
            } else {
                $created = $form->identificationFieldDefs()->create($attributes);
                $kept[$created->id] = true;
                $existingByKey->put($key, $created);
            }
        }

        $removed = $existing->keys()->reject(fn ($id) => isset($kept[$id]))->values()->all();
        if ($removed !== []) {
            EvaluationIdentificationValue::query()->whereIn('field_id', $removed)->delete();
            $form->identificationFieldDefs()->whereIn('id', $removed)->delete();
        }

        $form->unsetRelation('identificationFieldDefs');
        $form->forceFill(['identification' => $form->identificationFields()])->save();
    }

    /**
     * @param  array<string, mixed>  $modes
     * @return array<int, array<string, mixed>>
     */
    private function fieldsFromLegacyModes(array $modes): array
    {
        $catalog = [
            'patient' => ['label' => 'Paciente', 'input_type' => 'text', 'icon' => 'person', 'placeholder' => 'Nome do paciente'],
            'sector' => ['label' => 'Setor', 'input_type' => 'select', 'icon' => 'building', 'options_source' => 'sectors', 'placeholder' => 'Selecione o setor'],
            'attendance' => ['label' => 'Atendimento', 'input_type' => 'text', 'icon' => 'hash', 'placeholder' => 'Ex: 12345'],
        ];

        $fields = [];
        foreach ($catalog as $key => $meta) {
            $mode = $modes[$key] ?? 'optional';
            if (! in_array($mode, Form::IDENTIFICATION_MODES, true)) {
                $mode = 'optional';
            }
            if ($mode === 'off') {
                continue;
            }
            $fields[] = [
                ...$meta,
                'key' => $key,
                'required' => $mode === 'required',
                'maps_to' => $key,
                'col_size' => 'col-md-4',
            ];
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function legacyIdentificationFromInput(array $data): array
    {
        if (array_key_exists('identification_fields', $data)) {
            $fields = ['patient' => 'off', 'sector' => 'off', 'attendance' => 'off'];
            foreach ((array) $data['identification_fields'] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $mapsTo = $item['maps_to'] ?? null;
                if (! in_array($mapsTo, Form::IDENTIFICATION_FIELDS, true)) {
                    continue;
                }
                $fields[$mapsTo] = ! empty($item['required']) ? 'required' : 'optional';
            }

            return $fields;
        }

        return $this->identification((array) ($data['identification'] ?? []));
    }

    /**
     * Upsert por id. `active=false` (ou ausência no payload) desativa com soft delete —
     * respostas antigas e dashboards continuam válidos.
     *
     * @param  array<int, array<string, mixed>>  $questions
     */
    private function syncQuestions(Form $form, array $questions, bool $hasEvaluations = false): void
    {
        $existing = $form->questions()->withTrashed()->with('options')->get()->keyBy('id');
        $keptIds = [];
        $activeCount = 0;

        foreach (array_values($questions) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $active = array_key_exists('active', $item) ? (bool) $item['active'] : true;
            if ($active) {
                $activeCount++;
            }

            $groupName = isset($item['group_name']) ? trim((string) $item['group_name']) : '';
            $groupName = $groupName !== '' ? $groupName : null;
            $groupSlim = isset($item['group_name_slim']) ? trim((string) $item['group_name_slim']) : '';
            $groupSlim = $groupSlim !== '' ? $groupSlim : Question::slimOf($groupName);
            $inputType = (string) ($item['input_type'] ?? 'text');

            $id = isset($item['id']) ? (int) $item['id'] : 0;
            $question = $id > 0 ? $existing->get($id) : null;
            if ($question && (int) $question->form_id !== (int) $form->id) {
                $question = null;
            }

            if ($question) {
                $question->fill([
                    'text' => $item['text'],
                    'icon_url' => array_key_exists('icon_url', $item) ? ($item['icon_url'] ?: null) : $question->icon_url,
                    'group_name' => $groupName,
                    'group_name_slim' => $groupSlim,
                    'group_type' => $item['group_type'] ?? $question->group_type ?? Question::GROUP_TYPE_STANDARD,
                    'required' => (bool) ($item['required'] ?? false),
                    'position' => $index,
                    // Com avaliações, o tipo fica travado para não quebrar respostas.
                    'input_type' => $hasEvaluations ? $question->input_type : $inputType,
                ])->save();

                if (! $hasEvaluations && array_key_exists('options', $item)) {
                    $previousTones = $question->options->pluck('indicator_tone', 'label')->all();
                    $question->options()->delete();
                    $this->syncOptions($question, $item['options'] ?? [], $previousTones);
                    $question->unsetRelation('options');
                }
            } else {
                $question = $form->questions()->create([
                    'text' => $item['text'],
                    'icon_url' => $item['icon_url'] ?? null,
                    'group_name' => $groupName,
                    'group_name_slim' => $groupSlim,
                    'group_type' => $item['group_type'] ?? Question::GROUP_TYPE_STANDARD,
                    'input_type' => $inputType,
                    'required' => (bool) ($item['required'] ?? false),
                    'position' => $index,
                ]);
                $this->syncOptions($question, $item['options'] ?? []);
                $existing->put($question->id, $question);
            }

            $this->syncIndicator($question, $item);

            if ($active && $question->trashed()) {
                $question->restore();
            }
            if (! $active && ! $question->trashed()) {
                $question->delete();
            }

            $keptIds[$question->id] = true;
        }

        if ($activeCount === 0) {
            throw new DomainException('Mantenha ao menos uma pergunta ativa.');
        }

        foreach ($existing as $question) {
            if (isset($keptIds[$question->id]) || $question->trashed()) {
                continue;
            }
            $question->delete();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $options
     * @param  array<string, string|null>  $previousTones
     */
    private function syncOptions(Question $question, array $options, array $previousTones = []): void
    {
        // Checkbox pode ser booleano (sem opções), como os portões de Gerenciamento de Riscos.
        $needsOptions = in_array($question->input_type, ['select', 'radio'], true);

        if ($needsOptions && $options === []) {
            throw new DomainException('Perguntas de escolha precisam de ao menos uma opção.');
        }

        if (! $needsOptions) {
            return;
        }

        foreach (array_values($options) as $index => $option) {
            $label = is_array($option) ? $option['label'] : $option;
            $question->options()->create([
                'label' => $label,
                'position' => $index,
                'active' => true,
                'indicator_tone' => is_array($option) && array_key_exists('indicator_tone', $option)
                    ? $option['indicator_tone']
                    : ($previousTones[$label] ?? null),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function syncIndicator(Question $question, array $item): void
    {
        if (array_key_exists('generates_indicator', $item)) {
            $question->generates_indicator = $item['generates_indicator'];
        }

        $tones = collect($item['options'] ?? [])
            ->filter(fn ($option) => is_array($option) && array_key_exists('indicator_tone', $option))
            ->mapWithKeys(fn (array $option) => [trim($option['label']) => $option['indicator_tone']]);

        if ($question->generates_indicator === true || $tones->isNotEmpty()) {
            if (! in_array($question->input_type, ['select', 'radio'], true)) {
                throw new DomainException('O indicador exige uma pergunta de escolha única.');
            }

            $options = $question->options->keyBy(fn ($option) => trim($option->label));
            foreach ($tones as $label => $tone) {
                $option = $options->get($label);
                if (! $option) {
                    throw new DomainException('Classifique apenas opções cadastradas na pergunta.');
                }
                $option->fill(['indicator_tone' => $tone]);
                if ($option->isDirty()) {
                    $option->save();
                }
            }

            if ($question->generates_indicator === true && (
                $options->count() !== $question->options->count()
                || $options->isEmpty()
                || $options->contains(fn ($option) => $option->indicator_tone === null)
                || ! $options->contains(fn ($option) => in_array($option->indicator_tone, ['yes', 'no'], true))
            )) {
                throw new DomainException('Classifique todas as opções e inclua ao menos uma opção conforme ou não conforme.');
            }
        }

        if ($question->isDirty('generates_indicator')) {
            $question->save();
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function identification(array $input): array
    {
        $fields = [];

        foreach (Form::IDENTIFICATION_FIELDS as $field) {
            $mode = $input[$field] ?? 'optional';
            $fields[$field] = in_array($mode, Form::IDENTIFICATION_MODES, true) ? $mode : 'optional';
        }

        return $fields;
    }

    private function normalizeName(string $name): string
    {
        return mb_strtoupper(trim($name), 'UTF-8');
    }
}
