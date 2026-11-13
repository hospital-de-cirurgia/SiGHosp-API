<?php

namespace Modules\Formularios\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Dashboards\Support\AnswerTone;
use Modules\Dashboards\Support\DashboardCache;
use Modules\Formularios\Models\Question;
use Throwable;

/**
 * Espelha o módulo Formulários do legado: setores, formulários, campos de identificação
 * (`formulario_campos_avaliacao` + colunas de `formulario_avaliacao`), perguntas, opções,
 * avaliações e respostas, mantendo os IDs do legado.
 *
 * O que só existe no app novo é preservado: vínculos usuário↔formulário, estrelas e
 * avaliações criadas no app (recebem IDs novos acima do maior ID importado).
 */
class ImportLegacyCommand extends Command
{
    protected $signature = 'formularios:import-legacy
                            {--source=snapshot : snapshot (base local de formularios:legacy-snapshot) ou live (Hostinger)}
                            {--timezone=America/Sao_Paulo : Fuso em que o legado gravou as datas (convertidas para UTC no app)}
                            {--dry-run : Só confere e reporta, sem gravar}
                            {--force : Confirma o espelhamento (apaga e recarrega as tabelas do módulo)}';

    protected $description = 'Espelha no banco local os dados de formulários do MySQL legado da intranet';

    private const ALLOWED_TYPES = ['text', 'textarea', 'number', 'date', 'time', 'datetime', 'select', 'radio', 'checkbox'];

    private const CHUNK = 1000;

    /** Colunas de `formulario_avaliacao` que podem virar campo de identificação. */
    private const EVALUATION_COLUMNS = [
        'setor', 'n_prontuario', 'nr_atendimento', 'paciente', 'data_nascimento_paciente', 'leito_paciente',
        'data_auditoria', 'lote', 'auditor_responsavel', 'turno', 'data_lab', 'setor_lab', 'n_prescricao',
        'colaborador_executante',
    ];

    private Connection $source;

    private string $timezone = 'America/Sao_Paulo';

    /** @var list<string> */
    private array $warnings = [];

    /** @var array<string, array{0: int, 1: int}> tabela => [legado, gravados] */
    private array $report = [];

    /** @var array<int, true> */
    private array $sectorIds = [];

    /** @var array<int, true> */
    private array $formIds = [];

    /** @var array<int, string> questionId => input_type */
    private array $questionTypes = [];

    /** @var array<int, array<int, array<string, mixed>>> formId => campos de identificação */
    private array $fieldsByForm = [];

    /** @var array<int, int> evaluationId => formId */
    private array $evaluationForms = [];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        if (! $dryRun && ! $this->option('force')) {
            $this->error('Use --force para espelhar, ou --dry-run para só conferir.');

            return self::FAILURE;
        }

        $connection = match ((string) $this->option('source')) {
            'snapshot' => 'legacy_snapshot',
            'live' => 'legacy',
            default => null,
        };
        if ($connection === null) {
            $this->error('--source deve ser snapshot ou live.');

            return self::FAILURE;
        }

        $this->timezone = (string) $this->option('timezone');
        if (! in_array($this->timezone, timezone_identifiers_list(), true)) {
            $this->error("Fuso inválido: {$this->timezone}.");

            return self::FAILURE;
        }

        try {
            $this->source = DB::connection($connection);
            $this->source->getPdo();
            if (! $this->source->getSchemaBuilder()->hasTable('formulario_avaliacao')) {
                throw new \RuntimeException('tabela formulario_avaliacao ausente. Rode formularios:legacy-snapshot antes.');
            }
        } catch (Throwable $e) {
            $this->error("Falha ao abrir a origem [{$connection}]: ".$e->getMessage());

            return self::FAILURE;
        }

        $this->info($dryRun ? "Conferência a partir de [{$connection}] (nada será gravado)…" : "Espelhando a partir de [{$connection}]…");

        try {
            if ($dryRun) {
                $this->preview();
            } else {
                $preserved = $this->collectAppData();
                DB::connection()->transaction(function () use ($preserved) {
                    $this->wipeLocal();
                    $this->importSectors();
                    $this->importForms();
                    $this->importIdentificationFields();
                    $this->importQuestions();
                    $this->importOptions();
                    $this->importEvaluations();
                    $this->importAnswers();
                    $this->restoreAppData($preserved);
                });
                $this->fixAutoIncrements();
            }
        } catch (Throwable $e) {
            $this->error('Importação interrompida (nada foi gravado): '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->table(['Tabela', 'Legado', $dryRun ? 'Local hoje' : 'Gravados'], collect($this->report)->map(fn ($pair, $table) => [$table, ...$pair])->values()->all());

        if ($this->warnings !== []) {
            $this->newLine();
            $this->warn('Avisos:');
            foreach (array_count_values($this->warnings) as $message => $times) {
                $this->line(' - '.$message.($times > 1 ? " ({$times}x)" : ''));
            }
        }

        if (! $dryRun) {
            DashboardCache::bump();
        }

        $this->info($dryRun ? 'Conferência concluída.' : 'Espelhamento concluído.');

        return self::SUCCESS;
    }

    private function preview(): void
    {
        $pairs = [
            'sectors' => ['setor', 'sectors'],
            'forms' => ['formulario', 'forms'],
            'identification_fields' => ['formulario_campos_avaliacao', 'form_identification_fields'],
            'questions' => ['formulario_perguntas', 'questions'],
            'question_options' => ['formulario_opcoes', 'question_options'],
            'evaluations' => ['formulario_avaliacao', 'evaluations'],
        ];
        foreach ($pairs as $label => [$legacy, $local]) {
            $this->report[$label] = [$this->source->table($legacy)->count(), DB::table($local)->count()];
        }

        $this->report['questions (excluídas)'] = [
            $this->source->table('formulario_perguntas')->whereNotNull('dt_delete')->count(),
            Schema::hasColumn('questions', 'deleted_at') ? DB::table('questions')->whereNotNull('deleted_at')->count() : 0,
        ];
        $this->report['answers (pergunta × avaliação)'] = [
            (int) $this->source->table('formulario_respostas')->where('resposta', '<>', '')->selectRaw('COUNT(DISTINCT id_avaliacao, id_pergunta) AS total')->value('total'),
            DB::table('answers')->count(),
        ];

        $columns = $this->source->table('formulario_campos_avaliacao')->distinct()->pluck('coluna_tabela_avaliacao')
            ->map(fn ($column) => strtolower(trim((string) $column)))->filter()->unique();
        foreach ($columns as $column) {
            if (! in_array($column, self::EVALUATION_COLUMNS, true)) {
                $this->warnings[] = "Campo aponta para a coluna desconhecida formulario_avaliacao.{$column}.";

                continue;
            }
            $forms = $this->source->table('formulario_campos_avaliacao')->whereRaw('LOWER(TRIM(coluna_tabela_avaliacao)) = ?', [$column])->pluck('id_formulario')->map(fn ($id) => (int) $id)->all();
            $filled = $this->source->table('formulario_avaliacao')->whereIn('id_formulario', $forms)->whereNotNull($column)->where($column, '<>', '')->count();
            $this->report["valores: {$column}"] = [$filled, 0];
        }
        $this->report['valores de identificação (total)'] = [
            array_sum(array_map(fn ($key) => str_starts_with($key, 'valores: ') ? $this->report[$key][0] : 0, array_keys($this->report))),
            DB::table('evaluation_identification_values')->count(),
        ];

        foreach ($this->source->table('formulario_avaliacao')->groupBy('status')->selectRaw('status, COUNT(*) AS total')->get() as $row) {
            $this->report['status: '.($row->status ?? '(vazio)')] = [(int) $row->total, 0];
        }

        $preserved = $this->collectAppData();
        $this->line(sprintf(
            'Dados do app que serão preservados: %d avaliação(ões) criadas no app, %d estrela(s), %d vínculo(s) usuário↔formulário.',
            count($preserved['evaluations']),
            count($preserved['stars']),
            count($preserved['form_user']),
        ));
    }

    /**
     * @return array{form_user: array<int, array<string, mixed>>, stars: array<int, string>, evaluations: array<int, array<string, mixed>>}
     */
    private function collectAppData(): array
    {
        $fieldKeys = DB::table('form_identification_fields')->pluck('key', 'id');

        $evaluations = DB::table('evaluations')->whereNotNull('created_by')->orderBy('id')->get()
            ->map(fn ($evaluation) => [
                'row' => (array) $evaluation,
                'answers' => DB::table('answers')->where('evaluation_id', $evaluation->id)->get()->map(fn ($row) => (array) $row)->all(),
                'values' => DB::table('evaluation_identification_values')->where('evaluation_id', $evaluation->id)->get()
                    ->map(fn ($row) => ['key' => $fieldKeys[$row->field_id] ?? null, 'value' => $row->value])->all(),
            ])->all();

        return [
            'form_user' => DB::table('form_user')->get()->map(fn ($row) => (array) $row)->all(),
            'stars' => DB::table('evaluations')->whereNull('created_by')->whereNotNull('starred_at')->pluck('starred_at', 'id')->all(),
            'evaluations' => $evaluations,
        ];
    }

    private function wipeLocal(): void
    {
        $this->warn('Limpando tabelas locais do módulo…');
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (['answers', 'evaluation_identification_values', 'evaluations', 'question_options', 'questions', 'form_identification_fields', 'form_sector', 'form_user', 'forms', 'sectors'] as $table) {
                DB::table($table)->delete();
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function importSectors(): void
    {
        $this->info('Setores…');
        $rows = [];
        foreach ($this->source->table('setor')->orderBy('idsetor')->get() as $row) {
            $id = (int) $row->idsetor;
            $created = $this->dateTime($row->dt_cadastro ?? null) ?? now()->toDateTimeString();
            $rows[] = [
                'id' => $id,
                'name' => trim((string) $row->descricao) ?: "Setor {$id}",
                'active' => $this->isYes($row->ativo ?? 'S'),
                'created_at' => $created,
                'updated_at' => $created,
            ];
            $this->sectorIds[$id] = true;
        }
        $this->insert('sectors', $rows, $this->source->table('setor')->count());
    }

    private function importForms(): void
    {
        $this->info('Formulários…');
        $rows = [];
        foreach ($this->source->table('formulario')->orderBy('idformulario')->get() as $row) {
            $id = (int) $row->idformulario;
            $sectorId = (int) ($row->idsetor_formulario ?? 0);
            if ($sectorId && ! isset($this->sectorIds[$sectorId])) {
                $this->warnings[] = "Formulário #{$id}: setor dono {$sectorId} não existe no legado.";
                $sectorId = 0;
            }
            $created = $this->dateTime($row->data_cadastro ?? null) ?? now()->toDateTimeString();
            $rows[] = [
                'id' => $id,
                'name' => trim((string) $row->nome_formulario) ?: "Formulário {$id}",
                'sector_id' => $sectorId ?: null,
                'active' => $this->isYes($row->situacao ?? 'S'),
                'identification' => json_encode(['patient' => 'off', 'sector' => 'off', 'attendance' => 'off']),
                'created_by' => null,
                'created_at' => $created,
                'updated_at' => $created,
                'deleted_at' => null,
            ];
            $this->formIds[$id] = true;
        }
        $this->insert('forms', $rows, $this->source->table('formulario')->count());
    }

    /**
     * Um campo por linha de `formulario_campos_avaliacao`, com o mesmo ID. As chaves de
     * paciente/setor/atendimento são fixas (patient/sector/attendance) porque o app as promove
     * para colunas da avaliação; as demais usam o nome da coluna legada.
     */
    private function importIdentificationFields(): void
    {
        $this->info('Campos de identificação…');
        $now = now()->toDateTimeString();
        $rows = [];
        $sectorPivot = [];
        $identification = [];
        $usedKeys = [];
        $optionCache = [];

        $campos = $this->source->table('formulario_campos_avaliacao')
            ->orderByRaw('CAST(id_formulario AS UNSIGNED)')
            ->orderByRaw('CAST(NULLIF(ordem, "") AS UNSIGNED)')
            ->orderBy('id')
            ->get();

        foreach ($campos as $campo) {
            $formId = (int) $campo->id_formulario;
            if (! isset($this->formIds[$formId])) {
                $this->warnings[] = "Campo #{$campo->id}: formulário {$formId} não existe.";

                continue;
            }

            $column = strtolower(trim((string) $campo->coluna_tabela_avaliacao));
            if (! in_array($column, self::EVALUATION_COLUMNS, true)) {
                $this->warnings[] = "Campo #{$campo->id} do form #{$formId}: coluna [{$column}] desconhecida; campo importado sem valores.";
            }

            $mapsTo = match ($column) {
                'paciente' => 'patient',
                'setor' => 'sector',
                'nr_atendimento' => 'attendance',
                default => null,
            };
            $key = $mapsTo ?? ($column !== '' ? $column : 'campo_'.$campo->id);
            if (isset($usedKeys[$formId][$key])) {
                $this->warnings[] = "Form #{$formId}: coluna [{$column}] repetida em mais de um campo.";
                $key .= '_'.$campo->id;
            }
            $usedKeys[$formId][$key] = true;

            $type = match (strtolower(trim((string) $campo->tipo_input))) {
                'select' => 'select',
                'date' => 'date',
                'datetime', 'datetime-local' => 'datetime',
                'number' => 'number',
                'textarea' => 'textarea',
                default => 'text',
            };
            $required = ! in_array(strtoupper(trim((string) $campo->obrigatorio)), ['NAO', 'NÃO', 'N', 'OFF', '0'], true);
            $label = trim((string) $campo->label) ?: ($column ?: 'Campo');
            $table = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', (string) $campo->tabela_select) ?? '');
            $ids = $this->idList((string) $campo->ids_select);

            $optionsSource = null;
            $optionIds = null;
            $options = null;
            if ($type === 'select' && ($mapsTo === 'sector' || $table === 'setor')) {
                $optionsSource = 'sectors';
                $optionIds = array_values(array_filter($ids, fn ($id) => isset($this->sectorIds[$id])));
                if ($mapsTo === 'sector') {
                    foreach ($optionIds as $sectorId) {
                        $sectorPivot[$formId.'-'.$sectorId] = ['form_id' => $formId, 'sector_id' => $sectorId];
                    }
                }
                $optionIds = $optionIds ?: null;
            } elseif ($type === 'select') {
                $optionsSource = 'static';
                $options = $this->selectOptions($table, (string) $campo->campo_1_select, (string) $campo->campo_2_select, $ids, $optionCache);
                if ($options === []) {
                    $this->warnings[] = "Campo \"{$label}\" do form #{$formId}: select sem opções na tabela [{$table}].";
                }
            }

            $field = [
                'id' => (int) $campo->id,
                'form_id' => $formId,
                'key' => mb_substr($key, 0, 64),
                'label' => mb_substr($label, 0, 255),
                'input_type' => $type,
                'required' => $required,
                'position' => count($usedKeys[$formId]) - 1,
                'col_size' => mb_substr(trim((string) $campo->tamanho_col), 0, 32) ?: null,
                'placeholder' => mb_substr(trim((string) $campo->placeholder), 0, 255) ?: null,
                'icon' => mb_substr(trim((string) $campo->icone), 0, 45) ?: null,
                'options_source' => $optionsSource,
                'option_ids' => $optionIds !== null ? json_encode($optionIds) : null,
                'options' => $options !== null ? json_encode($options, JSON_UNESCAPED_UNICODE) : null,
                'maps_to' => $mapsTo,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $rows[] = $field;
            $this->fieldsByForm[$formId][] = [...$field, 'column' => $column, 'options' => $options];

            if ($mapsTo !== null) {
                $identification[$formId][$mapsTo] = $required ? 'required' : 'optional';
            }
        }

        $this->insert('form_identification_fields', $rows, $campos->count());
        $this->insert('form_sector', array_values($sectorPivot), null);

        foreach ($identification as $formId => $modes) {
            DB::table('forms')->where('id', $formId)->update([
                'identification' => json_encode([...['patient' => 'off', 'sector' => 'off', 'attendance' => 'off'], ...$modes]),
            ]);
        }
    }

    private function importQuestions(): void
    {
        $this->info('Perguntas…');
        $groups = $this->source->table('formulario_perguntas_grupo')->pluck('grupo', 'id_grupo')->map(fn ($name) => trim((string) $name));
        $rows = [];
        $positions = [];

        $questions = $this->source->table('formulario_perguntas')
            ->orderBy('id_formulario')
            ->orderByRaw('CAST(NULLIF(ordem, "") AS UNSIGNED)')
            ->orderBy('id')
            ->get();

        foreach ($questions as $row) {
            $id = (int) $row->id;
            $formId = (int) $row->id_formulario;
            if (! isset($this->formIds[$formId])) {
                $this->warnings[] = "Pergunta #{$id}: formulário {$formId} não existe.";

                continue;
            }

            $type = strtolower(trim((string) $row->tipo_input));
            $type = match ($type) {
                'datetime-local' => 'datetime',
                'tel', 'email', 'url', '' => 'text',
                default => $type,
            };
            if (! in_array($type, self::ALLOWED_TYPES, true)) {
                $this->warnings[] = "Pergunta #{$id}: tipo [{$type}] não suportado; importada como text.";
                $type = 'text';
            }

            $rawGroup = trim((string) $row->grupo);
            $group = ctype_digit($rawGroup) ? ($groups[(int) $rawGroup] ?? null) : ($rawGroup ?: null);
            if (ctype_digit($rawGroup) && $group === null) {
                $this->warnings[] = "Pergunta #{$id}: grupo {$rawGroup} não existe.";
            }
            $group = $group ?: null;

            $created = $this->dateTime($row->dt_cadastro ?? null) ?? now()->toDateTimeString();
            $rows[] = [
                'id' => $id,
                'form_id' => $formId,
                'text' => trim((string) $row->pergunta) ?: "Pergunta {$id}",
                'group_name' => $group,
                'group_name_slim' => Question::slimOf($group),
                'input_type' => $type,
                'required' => $this->isYes($row->obrigatorio ?? 'N'),
                'position' => $positions[$formId] = ($positions[$formId] ?? 0) + 1,
                'created_at' => $created,
                'updated_at' => $this->dateTime($row->dt_alteracao ?? null) ?? $created,
                'deleted_at' => $this->dateTime($row->dt_delete ?? null),
            ];
            $this->questionTypes[$id] = $type;
        }

        $this->insert('questions', $rows, $questions->count());
    }

    private function importOptions(): void
    {
        $this->info('Opções…');
        $rows = [];
        $positions = [];
        $options = $this->source->table('formulario_opcoes')->orderByRaw('CAST(id_pergunta AS UNSIGNED)')->orderBy('id_opcao')->get();
        $now = now()->toDateTimeString();

        foreach ($options as $row) {
            $questionId = (int) $row->id_pergunta;
            $label = trim((string) $row->opcao);
            if (! isset($this->questionTypes[$questionId])) {
                $this->warnings[] = "Opção #{$row->id_opcao}: pergunta {$questionId} não existe.";

                continue;
            }
            if ($label === '') {
                $this->warnings[] = "Opção #{$row->id_opcao}: texto vazio, ignorada.";

                continue;
            }

            $rows[] = [
                'id' => (int) $row->id_opcao,
                'question_id' => $questionId,
                'label' => $label,
                'score' => $row->pontuacao !== null ? (int) $row->pontuacao : null,
                'position' => $positions[$questionId] = ($positions[$questionId] ?? 0) + 1,
                'active' => ! in_array(strtoupper(trim((string) $row->stts_opcao)), ['I', 'INATIVO', 'N', '0', 'FALSE'], true),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->insert('question_options', $rows, $options->count());
    }

    private function importEvaluations(): void
    {
        $this->info('Avaliações e valores de identificação…');
        $evaluations = [];
        $values = [];
        $total = 0;
        $valueTotal = 0;
        $legacyTotal = $this->source->table('formulario_avaliacao')->count();
        $bar = $this->output->createProgressBar($legacyTotal);

        $this->source->table('formulario_avaliacao')->chunkById(self::CHUNK, function ($chunk) use (&$evaluations, &$values, &$total, &$valueTotal, $bar) {
            foreach ($chunk as $row) {
                $bar->advance();
                $id = (int) $row->id_avaliacao;
                $formId = (int) $row->id_formulario;
                if (! isset($this->formIds[$formId])) {
                    $this->warnings[] = "Avaliação #{$id}: formulário {$formId} não existe.";

                    continue;
                }

                $sectorId = (int) ($row->setor ?? 0);
                if ($sectorId && ! isset($this->sectorIds[$sectorId])) {
                    $this->warnings[] = "Avaliação #{$id}: setor {$sectorId} não existe.";
                    $sectorId = 0;
                }

                $status = mb_strtolower(trim((string) $row->status));
                $confirmed = $status === 'confirmado';
                $created = $this->dateTime($row->dt_cadastro) ?? now()->toDateTimeString();

                $evaluations[] = [
                    'id' => $id,
                    'form_id' => $formId,
                    'sector_id' => $sectorId ?: null,
                    'patient_name' => $this->text($row->paciente),
                    'attendance_number' => $this->text($row->nr_atendimento),
                    'status' => str_contains($status, 'rascunho') ? 'draft' : 'saved',
                    'confirmed_at' => $confirmed ? ($this->dateTime($row->data_confirmacao) ?? $created) : null,
                    'confirmed_by' => null,
                    'created_by' => null,
                    'created_at' => $created,
                    'updated_at' => $this->dateTime($row->data_confirmacao) ?? $created,
                    'deleted_at' => $this->dateTime($row->data_delete),
                ];
                $this->evaluationForms[$id] = $formId;
                $total++;

                foreach ($this->fieldsByForm[$formId] ?? [] as $field) {
                    $value = $this->identificationValue($field, $row);
                    if ($value === null) {
                        continue;
                    }
                    $values[] = ['evaluation_id' => $id, 'field_id' => $field['id'], 'value' => $value, 'created_at' => $created, 'updated_at' => $created];
                    $valueTotal++;
                }
            }

            DB::table('evaluations')->insert($evaluations);
            foreach (array_chunk($values, self::CHUNK) as $part) {
                DB::table('evaluation_identification_values')->insert($part);
            }
            $evaluations = [];
            $values = [];
        }, 'id_avaliacao');

        $bar->finish();
        $this->newLine();
        $this->report['evaluations'] = [$legacyTotal, $total];
        $this->report['evaluation_identification_values'] = [$valueTotal, $valueTotal];
    }

    /**
     * Respostas lidas por faixa de avaliações. Mais de uma linha para a mesma pergunta:
     * checkbox junta os itens; os demais tipos ficam com a última resposta (maior id_resp).
     */
    private function importAnswers(): void
    {
        $this->info('Respostas…');
        $ids = array_keys($this->evaluationForms);
        $bar = $this->output->createProgressBar(count($ids));
        $written = 0;
        $legacyPairs = 0;

        foreach (array_chunk($ids, self::CHUNK) as $range) {
            $rows = $this->source->table('formulario_respostas')
                ->whereBetween('id_avaliacao', [$range[0], $range[count($range) - 1]])
                ->orderBy('id_avaliacao')
                ->orderByRaw('CAST(id_pergunta AS UNSIGNED)')
                ->orderBy('id_resp')
                ->get(['id_avaliacao', 'id_pergunta', 'resposta', 'dt_resp']);

            $grouped = [];
            foreach ($rows as $row) {
                $evaluationId = (int) $row->id_avaliacao;
                $questionId = (int) $row->id_pergunta;
                if (! isset($this->evaluationForms[$evaluationId])) {
                    continue;
                }
                if (! isset($this->questionTypes[$questionId])) {
                    $this->warnings[] = "Resposta para a pergunta {$questionId}, que não existe.";

                    continue;
                }
                $value = trim((string) $row->resposta);
                if ($value === '') {
                    continue;
                }
                $grouped[$evaluationId.'-'.$questionId][] = [$evaluationId, $questionId, $value, $row->dt_resp];
            }

            $batch = [];
            foreach ($grouped as $items) {
                $legacyPairs++;
                [$evaluationId, $questionId] = $items[0];
                $at = $this->dateTime(end($items)[3]) ?? now()->toDateTimeString();
                if ($this->questionTypes[$questionId] === 'checkbox') {
                    $parts = [];
                    foreach ($items as [, , $value]) {
                        if (in_array(strtolower($value), ['true', 'false'], true)) {
                            continue;
                        }
                        array_push($parts, ...array_filter(array_map('trim', explode(',', $value)), fn ($part) => $part !== ''));
                    }
                    $stored = $parts === [] ? null : json_encode(array_values(array_unique($parts)), JSON_UNESCAPED_UNICODE);
                } else {
                    $stored = end($items)[2];
                }
                if ($stored === null) {
                    continue;
                }
                $batch[] = [
                    'evaluation_id' => $evaluationId,
                    'question_id' => $questionId,
                    'value' => $stored,
                    'tone' => AnswerTone::classify(is_string($stored) ? $stored : null),
                    'created_at' => $at,
                    'updated_at' => $at,
                ];
            }

            foreach (array_chunk($batch, self::CHUNK) as $part) {
                DB::table('answers')->insert($part);
            }
            $written += count($batch);
            $bar->advance(count($range));
        }

        $bar->finish();
        $this->newLine();
        $this->report['answers (pergunta × avaliação)'] = [$legacyPairs, $written];
    }

    /**
     * @param  array{form_user: array<int, array<string, mixed>>, stars: array<int, string>, evaluations: array<int, array<string, mixed>>}  $preserved
     */
    private function restoreAppData(array $preserved): void
    {
        $this->info('Restaurando dados do app…');
        $userIds = DB::table('users')->pluck('id')->flip();
        $formUser = array_values(array_filter($preserved['form_user'], fn ($row) => isset($this->formIds[(int) $row['form_id']]) && isset($userIds[(int) $row['user_id']])));
        $this->insert('form_user', $formUser, count($preserved['form_user']));

        $stars = 0;
        foreach ($preserved['stars'] as $id => $at) {
            $stars += DB::table('evaluations')->where('id', $id)->update(['starred_at' => $at]);
        }
        $this->report['estrelas'] = [count($preserved['stars']), $stars];

        $fieldIds = DB::table('form_identification_fields')->get(['id', 'form_id', 'key'])->mapWithKeys(fn ($field) => [$field->form_id.'|'.$field->key => $field->id]);
        $restored = 0;
        foreach ($preserved['evaluations'] as $item) {
            $row = $item['row'];
            if (! isset($this->formIds[(int) $row['form_id']])) {
                $this->warnings[] = "Avaliação do app #{$row['id']}: formulário {$row['form_id']} não existe mais; descartada.";

                continue;
            }
            $oldId = $row['id'];
            unset($row['id']);
            $newId = DB::table('evaluations')->insertGetId($row);
            $restored++;

            foreach ($item['answers'] as $answer) {
                if (! isset($this->questionTypes[(int) $answer['question_id']])) {
                    $this->warnings[] = "Avaliação do app #{$oldId}: resposta para pergunta {$answer['question_id']} descartada (pergunta não existe no legado).";

                    continue;
                }
                unset($answer['id']);
                $answer['tone'] = AnswerTone::classify(isset($answer['value']) && is_string($answer['value']) ? $answer['value'] : null);
                DB::table('answers')->insert([...$answer, 'evaluation_id' => $newId]);
            }
            foreach ($item['values'] as $value) {
                $fieldId = $fieldIds[$row['form_id'].'|'.$value['key']] ?? null;
                if ($fieldId === null) {
                    $this->warnings[] = "Avaliação do app #{$oldId}: valor do campo [{$value['key']}] descartado (campo não existe no legado).";

                    continue;
                }
                DB::table('evaluation_identification_values')->insert(['evaluation_id' => $newId, 'field_id' => $fieldId, 'value' => $value['value'], 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($newId !== $oldId) {
                $this->warnings[] = "Avaliação do app #{$oldId} agora é #{$newId}.";
            }
        }
        $this->report['avaliações do app'] = [count($preserved['evaluations']), $restored];

        $orphans = DB::table('dashboard_form')->whereNotIn('form_id', array_keys($this->formIds))->count();
        if ($orphans > 0) {
            DB::table('dashboard_form')->whereNotIn('form_id', array_keys($this->formIds))->delete();
            $this->warnings[] = "{$orphans} vínculo(s) de dashboard apontavam para formulários que não existem no legado e foram removidos.";
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function identificationValue(array $field, object $row): ?string
    {
        $column = $field['column'];
        if (! in_array($column, self::EVALUATION_COLUMNS, true)) {
            return null;
        }
        $raw = trim((string) ($row->{$column} ?? ''));
        if ($raw === '' || str_starts_with($raw, '0000-00-00')) {
            return null;
        }

        if ($field['input_type'] === 'date') {
            return $this->format($raw, 'd/m/Y') ?? $raw;
        }
        if ($field['input_type'] === 'datetime') {
            return $this->format($raw, 'd/m/Y H:i') ?? $raw;
        }
        if ($field['options_source'] === 'sectors') {
            $id = (int) $raw;
            if (! isset($this->sectorIds[$id])) {
                $this->warnings[] = "Campo {$column}: setor {$raw} não existe.";

                return null;
            }

            return (string) $id;
        }
        if ($field['options_source'] === 'static' && $field['options']) {
            foreach ($field['options'] as $option) {
                if ($option['value'] === $raw) {
                    return $raw;
                }
            }
            foreach ($field['options'] as $option) {
                if (mb_strtolower($option['label']) === mb_strtolower($raw)) {
                    return $option['value'];
                }
            }
            $this->warnings[] = "Campo {$column} (form #{$field['form_id']}): valor fora das opções do select, mantido como está.";
        }

        return $raw;
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<string, array<int, array{value: string, label: string}>>  $cache
     * @return array<int, array{value: string, label: string}>
     */
    private function selectOptions(string $table, string $valueColumn, string $labelColumn, array $ids, array &$cache): array
    {
        $valueColumn = preg_replace('/[^a-zA-Z0-9_]/', '', $valueColumn) ?? '';
        $labelColumn = preg_replace('/[^a-zA-Z0-9_]/', '', $labelColumn) ?? '';
        if ($table === '' || $valueColumn === '' || $labelColumn === '') {
            return [];
        }

        $key = "{$table}|{$valueColumn}|{$labelColumn}|".implode(',', $ids);
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        if (! $this->source->getSchemaBuilder()->hasTable($table)) {
            $this->warnings[] = "Tabela de opções [{$table}] não está na origem.";

            return $cache[$key] = [];
        }

        $query = $this->source->table($table)->select([$valueColumn, $labelColumn])->orderBy($labelColumn);
        if ($ids !== []) {
            $query->whereIn($valueColumn, $ids);
        }

        return $cache[$key] = $query->get()
            ->map(fn ($row) => ['value' => trim((string) $row->{$valueColumn}), 'label' => trim((string) $row->{$labelColumn})])
            ->filter(fn ($option) => $option['value'] !== '')
            ->map(fn ($option) => ['value' => $option['value'], 'label' => $option['label'] !== '' ? $option['label'] : $option['value']])
            ->values()->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function insert(string $table, array $rows, ?int $legacyTotal): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $part) {
            DB::table($table)->insert($part);
        }
        $this->report[$table] = [$legacyTotal ?? count($rows), count($rows)];
    }

    private function fixAutoIncrements(): void
    {
        foreach (['sectors', 'forms', 'questions', 'question_options', 'evaluations', 'answers', 'form_identification_fields', 'evaluation_identification_values'] as $table) {
            DB::statement("ALTER TABLE {$table} AUTO_INCREMENT = ".((int) DB::table($table)->max('id') + 1));
        }
    }

    /**
     * @return array<int, int>
     */
    private function idList(string $raw): array
    {
        $ids = array_map('intval', preg_split('/\s*,\s*/', trim($raw)) ?: []);

        return array_values(array_unique(array_filter($ids, fn ($id) => $id > 0)));
    }

    private function isYes(mixed $value): bool
    {
        return in_array(strtoupper(trim((string) $value)), ['S', 'SIM', '1', 'TRUE', 'A', 'ATIVO'], true);
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * Carimbo de sistema (cadastro, confirmação, exclusão): convertido para UTC.
     */
    private function dateTime(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return Carbon::parse($value, $this->timezone)->utc()->format('Y-m-d H:i:s');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Data digitada pelo usuário (identificação): só muda o formato, sem trocar de fuso.
     */
    private function format(string $value, string $format): ?string
    {
        $value = trim($value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        try {
            return Carbon::parse($value)->format($format);
        } catch (Throwable) {
            return null;
        }
    }
}
