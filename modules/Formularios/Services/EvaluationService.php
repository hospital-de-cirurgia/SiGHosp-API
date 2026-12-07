<?php

namespace Modules\Formularios\Services;

use App\Exceptions\DomainException;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Dashboards\Support\AnswerTone;
use Modules\Dashboards\Support\DashboardCache;
use Modules\Formularios\Models\Answer;
use Modules\Formularios\Models\Evaluation;
use Modules\Formularios\Models\EvaluationIdentificationValue;
use Modules\Formularios\Models\Form;
use Modules\Formularios\Models\FormIdentificationField;
use Modules\Formularios\Support\VisibilityEngine;

class EvaluationService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $starredOnly = (bool) ($filters['starred'] ?? false);
        $status = array_key_exists('status', $filters)
            ? $filters['status']
            : ($starredOnly ? null : 'saved');

        $query = Evaluation::query()
            ->visibleTo($user)
            ->with([
                'form:id,name,identification,sector_id,active',
                'form.identificationFieldDefs',
                'identificationValues.field:id,key,label',
                'sector:id,name,active',
                'author:id,name,email',
            ])
            ->when($status !== null, fn ($builder) => $builder->where('status', $status))
            ->when($starredOnly, fn ($builder) => $builder->whereNotNull('starred_at'))
            ->when(! empty($filters['confirmed']), fn ($builder) => $builder->whereNotNull('confirmed_at'))
            ->when($filters['form_id'] ?? null, fn ($builder, $id) => $builder->where('form_id', $id))
            ->when($filters['sector_id'] ?? null, fn ($builder, $id) => $builder->where('sector_id', $id))
            ->when($filters['created_from'] ?? null, fn ($builder, $from) => $builder->where('created_at', '>=', Carbon::parse($from)->utc()))
            ->when($filters['created_to'] ?? null, fn ($builder, $to) => $builder->where('created_at', '<=', Carbon::parse($to)->utc()))
            ->when(trim($filters['search'] ?? '') !== '', function ($builder) use ($filters) {
                $term = '%'.addcslashes(trim($filters['search']), '%_\\').'%';
                $builder->where(fn ($inner) => $inner->where('patient_name', 'like', $term)->orWhere('attendance_number', 'like', $term));
            })
            ->when($starredOnly, fn ($builder) => $builder->orderByDesc('starred_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return $query->paginate(
            $filters['per_page'] ?? 20,
            ['*'],
            'page',
            $filters['page'] ?? 1,
        );
    }

    /**
     * Contagem das salvas no mesmo recorte da lista, sem o filtro do card (confirmada / estrela).
     *
     * @param  array<string, mixed>  $filters
     * @return array{total: int, confirmed: int, starred: int}
     */
    public function savedTally(User $user, array $filters): array
    {
        $counts = Evaluation::query()
            ->visibleTo($user)
            ->where('status', 'saved')
            ->when($filters['form_id'] ?? null, fn ($builder, $id) => $builder->where('form_id', $id))
            ->when($filters['sector_id'] ?? null, fn ($builder, $id) => $builder->where('sector_id', $id))
            ->when($filters['created_from'] ?? null, fn ($builder, $from) => $builder->where('created_at', '>=', Carbon::parse($from)->utc()))
            ->when($filters['created_to'] ?? null, fn ($builder, $to) => $builder->where('created_at', '<=', Carbon::parse($to)->utc()))
            ->when(trim($filters['search'] ?? '') !== '', function ($builder) use ($filters) {
                $term = '%'.addcslashes(trim($filters['search']), '%_\\').'%';
                $builder->where(fn ($inner) => $inner->where('patient_name', 'like', $term)->orWhere('attendance_number', 'like', $term));
            })
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when confirmed_at is not null then 1 else 0 end) as confirmed')
            ->selectRaw('sum(case when starred_at is not null then 1 else 0 end) as starred')
            ->first();

        return [
            'total' => (int) ($counts->total ?? 0),
            'confirmed' => (int) ($counts->confirmed ?? 0),
            'starred' => (int) ($counts->starred ?? 0),
        ];
    }

    /**
     * @return array{saved: int, today: int, drafts: int, starred: int}
     */
    public function summary(User $user): array
    {
        $make = function () use ($user) {
            $startOfDay = Carbon::now()->startOfDay();
            $counts = Evaluation::query()
                ->visibleTo($user)
                ->selectRaw("sum(case when status = 'draft' then 1 else 0 end) as drafts")
                ->selectRaw("sum(case when status = 'saved' then 1 else 0 end) as saved")
                ->selectRaw('sum(case when status = ? and created_at >= ? then 1 else 0 end) as today', ['saved', $startOfDay])
                ->selectRaw('sum(case when starred_at is not null then 1 else 0 end) as starred')
                ->first();

            return [
                'saved' => (int) ($counts->saved ?? 0),
                'today' => (int) ($counts->today ?? 0),
                'drafts' => (int) ($counts->drafts ?? 0),
                'starred' => (int) ($counts->starred ?? 0),
            ];
        };

        if (app()->runningUnitTests()) {
            return $make();
        }

        return Cache::remember('formularios.evaluation.summary.'.$user->id.'.'.hash('sha256', implode(',', Form::idsVisibleTo($user))), 20, $make);
    }

    /**
     * @param  array<int|string, string>|null  $knownForms
     */
    public function show(Evaluation $evaluation, ?array $knownForms = null): Evaluation
    {
        $evaluation->load('form');
        $version = is_array($knownForms) && $evaluation->form
            ? ($knownForms[$evaluation->form->id] ?? null)
            : null;
        $formFresh = is_string($version) && $version === $evaluation->form?->updated_at?->toIso8601String();

        $evaluation->load([
            ...($formFresh ? [] : ['form.questions.options', 'form.allowedSectors', 'form.sector', 'form.visibilityRules.questions:id']),
            'form.identificationFieldDefs',
            'sector',
            'answers',
            'identificationValues.field:id,key,label,maps_to',
            'author:id,name,email',
        ]);

        return $evaluation;
    }

    public function delete(Evaluation $evaluation): void
    {
        $evaluation->delete();
        DashboardCache::bump();
    }

    public function toggleStar(Evaluation $evaluation): Evaluation
    {
        $evaluation->loadMissing([
            'form:id,name,identification,sector_id,active',
            'form.identificationFieldDefs',
            'sector:id,name,active',
            'author:id,name,email',
        ]);

        $evaluation->starred_at = $evaluation->isStarred() ? null : now();
        $evaluation->save();

        return $evaluation;
    }

    public function toggleConfirm(Evaluation $evaluation, User $user): Evaluation
    {
        $evaluation->loadMissing([
            'form:id,name,identification,sector_id,active',
            'form.identificationFieldDefs',
            'sector:id,name,active',
            'author:id,name,email',
        ]);

        if ($evaluation->status === 'draft') {
            throw new DomainException('Rascunho não pode ser confirmado.');
        }

        if ($evaluation->isConfirmed()) {
            $evaluation->confirmed_at = null;
            $evaluation->confirmed_by = null;
        } else {
            $evaluation->confirmed_at = now();
            $evaluation->confirmed_by = $user->id;
        }
        $evaluation->save();

        return $evaluation;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Evaluation
    {
        $form = Form::query()->with(['questions.options', 'allowedSectors', 'identificationFieldDefs', 'visibilityRules.questions:id'])->find($data['form_id']);

        if (! $form || ! $form->active) {
            throw new DomainException('Formulário indisponível.');
        }

        if (! $form->isVisibleTo($user)) {
            throw new DomainException('Você não tem acesso a este formulário.');
        }

        $status = ($data['status'] ?? 'saved') === 'draft' ? 'draft' : 'saved';

        $evaluation = DB::transaction(function () use ($user, $form, $data, $status) {
            $promoted = $this->promotedFromPayload($form, $data);

            $evaluation = Evaluation::query()->create([
                'form_id' => $form->id,
                'sector_id' => $promoted['sector_id'],
                'patient_name' => $promoted['patient_name'],
                'attendance_number' => $promoted['attendance_number'],
                'status' => $status,
                'created_by' => $user->id,
            ]);

            $this->saveIdentificationValues($evaluation, $form, $data);
            $answered = $this->saveAnswers($evaluation, $form, $data['answers'] ?? []);

            if ($status === 'saved') {
                $this->assertComplete($evaluation, $form, $answered);
            } else {
                $this->assertDraftSector($evaluation, $form);
            }

            return $evaluation->load($this->eager());
        });
        DashboardCache::bump();

        return $evaluation;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Evaluation $evaluation, array $data): Evaluation
    {
        $form = $evaluation->form()->with(['questions.options', 'allowedSectors', 'identificationFieldDefs', 'visibilityRules.questions:id'])->first();
        $previousSectorId = $evaluation->sector_id ? (int) $evaluation->sector_id : null;
        $currentStatus = $evaluation->status === 'saved' ? 'saved' : 'draft';
        $requested = ($data['status'] ?? $currentStatus) === 'draft' ? 'draft' : 'saved';
        $status = $currentStatus === 'saved' ? 'saved' : $requested;

        $evaluation = DB::transaction(function () use ($evaluation, $form, $data, $previousSectorId, $status) {
            $promoted = $this->promotedFromPayload($form, $data, $evaluation);

            $evaluation->fill([
                'sector_id' => $promoted['sector_id'],
                'patient_name' => $promoted['patient_name'],
                'attendance_number' => $promoted['attendance_number'],
                'status' => $status,
                'confirmed_at' => null,
                'confirmed_by' => null,
            ])->save();

            if (array_key_exists('identification', $data) || array_key_exists('patient_name', $data) || array_key_exists('attendance_number', $data) || array_key_exists('sector_id', $data)) {
                $evaluation->identificationValues()->delete();
                $this->saveIdentificationValues($evaluation, $form, $data);
            }

            $answered = null;
            if (array_key_exists('answers', $data)) {
                $evaluation->answers()->delete();
                $answered = $this->saveAnswers($evaluation, $form, $data['answers']);
            }

            if ($status === 'saved') {
                $this->assertComplete($evaluation, $form, $answered, $previousSectorId);
            } else {
                $this->assertDraftSector($evaluation, $form, $previousSectorId);
            }

            return $evaluation->fresh()->load($this->eager());
        });
        DashboardCache::bump();

        return $evaluation;
    }

    /**
     * @return array<int, string|array<string, mixed>>
     */
    private function eager(): array
    {
        return [
            'form:id,name,identification,sector_id,active',
            'form.identificationFieldDefs',
            'sector:id,name,active',
            'answers',
            'identificationValues.field:id,key,label,maps_to',
            'author:id,name,email',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{sector_id: int|null, patient_name: string|null, attendance_number: string|null}
     */
    private function promotedFromPayload(Form $form, array $data, ?Evaluation $current = null): array
    {
        $bag = $this->identificationBag($form, $data, $current);
        $defs = $form->identificationFieldDefs;

        $sectorId = $current?->sector_id ? (int) $current->sector_id : null;
        $patient = $current?->patient_name;
        $attendance = $current?->attendance_number;

        if ($defs->isEmpty()) {
            return [
                'sector_id' => $form->asks('sector') ? ($data['sector_id'] ?? $sectorId) : null,
                'patient_name' => $form->asks('patient') ? ($data['patient_name'] ?? $patient) : null,
                'attendance_number' => $form->asks('attendance') ? ($data['attendance_number'] ?? $attendance) : null,
            ];
        }

        $sectorId = null;
        $patient = null;
        $attendance = null;

        foreach ($defs as $field) {
            $value = $bag[$field->key] ?? null;
            $text = is_scalar($value) ? trim((string) $value) : '';
            if ($text === '') {
                continue;
            }
            match ($field->maps_to) {
                'sector' => $sectorId = (int) $text,
                'patient' => $patient = $text,
                'attendance' => $attendance = $text,
                default => null,
            };
        }

        // Compat: payload legado ainda pode mandar só as colunas promovidas.
        if ($sectorId === null && array_key_exists('sector_id', $data) && $form->asks('sector')) {
            $sectorId = $data['sector_id'] !== null ? (int) $data['sector_id'] : null;
        }
        if ($patient === null && array_key_exists('patient_name', $data) && $form->asks('patient')) {
            $patient = $data['patient_name'] !== null ? trim((string) $data['patient_name']) : null;
            $patient = $patient !== '' ? $patient : null;
        }
        if ($attendance === null && array_key_exists('attendance_number', $data) && $form->asks('attendance')) {
            $attendance = $data['attendance_number'] !== null ? trim((string) $data['attendance_number']) : null;
            $attendance = $attendance !== '' ? $attendance : null;
        }

        return [
            'sector_id' => $sectorId,
            'patient_name' => $patient,
            'attendance_number' => $attendance,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function identificationBag(Form $form, array $data, ?Evaluation $current = null): array
    {
        $bag = [];
        if ($current) {
            $current->loadMissing('identificationValues.field');
            foreach ($current->identificationValues as $row) {
                if ($row->field?->key) {
                    $bag[$row->field->key] = $row->value;
                }
            }
        }

        if (isset($data['identification']) && is_array($data['identification'])) {
            foreach ($data['identification'] as $key => $value) {
                $bag[(string) $key] = $value;
            }
        }

        foreach ($form->identificationFieldDefs as $field) {
            if ($field->maps_to === 'patient' && array_key_exists('patient_name', $data)) {
                $bag[$field->key] = $data['patient_name'];
            }
            if ($field->maps_to === 'attendance' && array_key_exists('attendance_number', $data)) {
                $bag[$field->key] = $data['attendance_number'];
            }
            if ($field->maps_to === 'sector' && array_key_exists('sector_id', $data)) {
                $bag[$field->key] = $data['sector_id'];
            }
        }

        return $bag;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveIdentificationValues(Evaluation $evaluation, Form $form, array $data): void
    {
        $defs = $form->identificationFieldDefs;
        if ($defs->isEmpty()) {
            return;
        }

        $bag = $this->identificationBag($form, $data, null);
        $now = now();
        $rows = [];

        foreach ($defs as $field) {
            $raw = $bag[$field->key] ?? null;
            $value = $this->normalizeIdentificationValue($field, $raw, $form);

            $rows[] = [
                'evaluation_id' => $evaluation->id,
                'field_id' => $field->id,
                'value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            EvaluationIdentificationValue::query()->insert($rows);
        }
    }

    private function normalizeIdentificationValue(FormIdentificationField $field, mixed $raw, Form $form): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $text = is_scalar($raw) ? trim((string) $raw) : null;
        if ($text === null || $text === '') {
            return null;
        }

        if ($field->input_type === 'select' || $field->options_source === 'sectors') {
            if ($field->options_source === 'sectors' || $field->maps_to === 'sector') {
                $sectorId = (int) $text;
                if ($sectorId <= 0) {
                    return null;
                }
                if (! $form->allowsSector($sectorId)) {
                    throw new DomainException('Este setor não está liberado para este formulário.');
                }
                $allowed = $field->option_ids ?? [];
                if ($allowed !== [] && ! in_array($sectorId, array_map('intval', $allowed), true)) {
                    throw new DomainException('Setor inválido para este campo.');
                }

                return (string) $sectorId;
            }

            $options = collect($field->options ?? [])->map(fn ($option) => (string) ($option['value'] ?? ''))->filter()->all();
            if ($options !== [] && ! in_array($text, $options, true)) {
                throw new DomainException("Opção inválida para {$field->label}.");
            }
        }

        return $text;
    }

    private function assertDraftSector(Evaluation $evaluation, Form $form, ?int $previousSectorId = null): void
    {
        $sectorId = $evaluation->sector_id ? (int) $evaluation->sector_id : null;

        if ($sectorId && $sectorId !== $previousSectorId && ! $form->allowsSector($sectorId)) {
            throw new DomainException('Este setor não está liberado para este formulário.');
        }
    }

    /**
     * @param  array<int, int>|null  $answered
     */
    private function assertComplete(Evaluation $evaluation, Form $form, ?array $answered = null, ?int $previousSectorId = null): void
    {
        $sectorId = $evaluation->sector_id ? (int) $evaluation->sector_id : null;

        if ($form->asks('sector') && $sectorId !== $previousSectorId && ! $form->allowsSector($sectorId)) {
            throw new DomainException('Este setor não está liberado para este formulário.');
        }

        $evaluation->loadMissing('identificationValues');
        $valuesByField = $evaluation->identificationValues->keyBy('field_id');

        foreach ($form->identificationFieldDefs as $field) {
            if (! $field->required) {
                continue;
            }
            $value = $valuesByField->get($field->id)?->value;
            if (trim((string) $value) === '') {
                throw new DomainException("Informe: {$field->label}.");
            }
        }

        if ($form->identificationFieldDefs->isEmpty()) {
            $identification = $form->identificationFields();
            $values = [
                'attendance' => [$evaluation->attendance_number, 'Informe o atendimento.'],
                'patient' => [$evaluation->patient_name, 'Informe o paciente.'],
                'sector' => [$evaluation->sector_id, 'Informe o setor.'],
            ];
            foreach ($values as $field => [$value, $message]) {
                if ($identification[$field] === 'required' && trim((string) $value) === '') {
                    throw new DomainException($message);
                }
            }
        }

        $answeredIds = $answered ?? $evaluation->answers()
            ->whereNotNull('value')
            ->where('value', '!=', '')
            ->pluck('question_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $evaluation->loadMissing('sector:id,name');
        $form->loadMissing('visibilityRules.questions:id');
        $visible = array_fill_keys(VisibilityEngine::visibleQuestionIds($form, [
            'sector_id' => $evaluation->sector_id ? (int) $evaluation->sector_id : null,
            'sector_name' => $evaluation->sector?->name,
        ]), true);

        foreach ($form->questions as $question) {
            if (! isset($visible[(int) $question->id])) {
                continue;
            }
            if ($question->required && ! in_array((int) $question->id, $answeredIds, true)) {
                throw new DomainException('Responda as perguntas obrigatórias antes de salvar.');
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $answers
     * @return array<int, int>
     */
    private function saveAnswers(Evaluation $evaluation, Form $form, array $answers): array
    {
        $questions = $form->questions->keyBy('id');
        $seen = [];
        $rows = [];
        $answered = [];
        $now = now();

        foreach ($answers as $answer) {
            $question = $questions->get($answer['question_id'] ?? 0);

            if (! $question) {
                throw new DomainException('Uma das perguntas não pertence a este formulário.');
            }

            if (isset($seen[$question->id])) {
                throw new DomainException('Cada pergunta só pode ser respondida uma vez.');
            }

            $seen[$question->id] = true;
            $value = $this->normalizeValue($question->input_type, $answer['value'] ?? null, $question->options->pluck('label')->all());

            if ($value !== null && $value !== '') {
                $answered[] = (int) $question->id;
            }

            $rows[] = [
                'evaluation_id' => $evaluation->id,
                'question_id' => $question->id,
                'value' => $value,
                'tone' => AnswerTone::classify(is_string($value) ? $value : null),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            Answer::query()->insert($rows);
        }

        return $answered;
    }

    /**
     * @param  array<int, string>  $labels
     */
    private function normalizeValue(string $type, mixed $value, array $labels): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        if ($type === 'checkbox') {
            $items = is_array($value) ? $value : [$value];

            // Sem opções = interruptor booleano (portão de risco legado: true/false).
            if ($labels === []) {
                $on = false;
                foreach ($items as $item) {
                    if (is_bool($item)) {
                        $on = $on || $item;

                        continue;
                    }
                    $token = mb_strtolower(trim((string) $item));
                    if (in_array($token, ['true', '1', 'sim', 'yes', 'on'], true)) {
                        $on = true;
                    } elseif (in_array($token, ['false', '0', 'nao', 'não', 'no', 'off', ''], true)) {
                        continue;
                    } else {
                        throw new DomainException('Opção inválida para a pergunta.');
                    }
                }

                return $on ? json_encode(['true'], JSON_UNESCAPED_UNICODE) : null;
            }

            foreach ($items as $item) {
                if (! in_array((string) $item, $labels, true)) {
                    throw new DomainException('Opção inválida para a pergunta.');
                }
            }

            return json_encode(array_values($items), JSON_UNESCAPED_UNICODE);
        }

        $text = is_scalar($value) ? (string) $value : null;

        if ($text === null) {
            throw new DomainException('Resposta inválida.');
        }

        if (in_array($type, ['select', 'radio'], true) && ! in_array($text, $labels, true)) {
            throw new DomainException('Opção inválida para a pergunta.');
        }

        return $text;
    }
}
