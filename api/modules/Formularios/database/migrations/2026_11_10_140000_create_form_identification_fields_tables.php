<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_identification_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('label');
            $table->string('input_type', 20);
            $table->boolean('required')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('col_size', 32)->nullable();
            $table->string('placeholder')->nullable();
            $table->string('icon', 45)->nullable();
            $table->string('options_source', 32)->nullable();
            $table->json('option_ids')->nullable();
            $table->json('options')->nullable();
            $table->string('maps_to', 20)->nullable();
            $table->timestamps();
            $table->unique(['form_id', 'key']);
        });

        Schema::create('evaluation_identification_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('field_id')->constrained('form_identification_fields')->restrictOnDelete();
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['evaluation_id', 'field_id']);
        });

        $this->backfillFromIdentificationJson();
        $this->backfillEvaluationValues();
    }

    public function down(): void
    {
        Schema::dropIfExists('evaluation_identification_values');
        Schema::dropIfExists('form_identification_fields');
    }

    private function backfillFromIdentificationJson(): void
    {
        $now = now();
        $rows = [];

        foreach (DB::table('forms')->whereNull('deleted_at')->orderBy('id')->get(['id', 'identification']) as $form) {
            $raw = is_string($form->identification) ? json_decode($form->identification, true) : $form->identification;
            $raw = is_array($raw) ? $raw : [];
            if (array_key_exists('record', $raw) && ! array_key_exists('attendance', $raw)) {
                $raw['attendance'] = $raw['record'];
            }

            $defaults = [
                'patient' => ['label' => 'Paciente', 'input_type' => 'text', 'icon' => 'person', 'placeholder' => 'Nome do paciente'],
                'sector' => ['label' => 'Setor', 'input_type' => 'select', 'icon' => 'building', 'placeholder' => 'Selecione o setor', 'options_source' => 'sectors'],
                'attendance' => ['label' => 'Atendimento', 'input_type' => 'text', 'icon' => 'hash', 'placeholder' => 'Ex: 12345'],
            ];

            $position = 0;
            foreach ($defaults as $key => $meta) {
                $mode = $raw[$key] ?? 'optional';
                if (! in_array($mode, ['off', 'optional', 'required'], true)) {
                    $mode = 'optional';
                }
                if ($mode === 'off') {
                    continue;
                }

                $rows[] = [
                    'form_id' => $form->id,
                    'key' => $key,
                    'label' => $meta['label'],
                    'input_type' => $meta['input_type'],
                    'required' => $mode === 'required',
                    'position' => $position++,
                    'col_size' => 'col-md-4',
                    'placeholder' => $meta['placeholder'],
                    'icon' => $meta['icon'],
                    'options_source' => $meta['options_source'] ?? null,
                    'option_ids' => null,
                    'options' => null,
                    'maps_to' => $key,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('form_identification_fields')->insert($chunk);
        }
    }

    private function backfillEvaluationValues(): void
    {
        $fields = DB::table('form_identification_fields')
            ->whereIn('maps_to', ['patient', 'sector', 'attendance'])
            ->get(['id', 'form_id', 'maps_to'])
            ->groupBy('form_id');

        $now = now();
        $buffer = [];

        DB::table('evaluations')->whereNull('deleted_at')->orderBy('id')->chunkById(200, function ($evaluations) use ($fields, $now, &$buffer) {
            foreach ($evaluations as $evaluation) {
                $formFields = $fields->get($evaluation->form_id) ?? collect();
                foreach ($formFields as $field) {
                    $value = match ($field->maps_to) {
                        'patient' => $evaluation->patient_name,
                        'attendance' => $evaluation->attendance_number,
                        'sector' => $evaluation->sector_id !== null ? (string) $evaluation->sector_id : null,
                        default => null,
                    };
                    if ($value === null || $value === '') {
                        continue;
                    }
                    $buffer[] = [
                        'evaluation_id' => $evaluation->id,
                        'field_id' => $field->id,
                        'value' => (string) $value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            if (count($buffer) >= 500) {
                DB::table('evaluation_identification_values')->insert($buffer);
                $buffer = [];
            }
        });

        if ($buffer !== []) {
            DB::table('evaluation_identification_values')->insert($buffer);
        }
    }
};
