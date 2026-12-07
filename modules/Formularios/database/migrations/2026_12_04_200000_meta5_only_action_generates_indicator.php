<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Meta 5 (form 18) no NSP deve espelhar o BI / SCIH:
 * só a pergunta "AÇÃO DE HIGIENIZAÇÃO" gera indicador.
 * Água e sabão / Álcool gel = conforme; não higienizou (+ luvas) = não conforme.
 * Técnica, adornos e orientação saem da Meta 5 (continuam na aba SCIH).
 */
return new class extends Migration
{
    private const FORM_ID = 18;

    private const ACTION_ID = 1111135;

    /** @var list<int> */
    private const OTHER_IDS = [1111133, 1111134, 1111136, 1111137, 1111138];

    public function up(): void
    {
        // Ação: usa answers.tone (rótulos já classificados em AnswerTone).
        DB::table('questions')->where('id', self::ACTION_ID)->where('form_id', self::FORM_ID)
            ->update(['generates_indicator' => null]);

        DB::table('questions')->whereIn('id', self::OTHER_IDS)->where('form_id', self::FORM_ID)
            ->update(['generates_indicator' => false]);

        // Tones explícitos nas opções da ação (quando generates_indicator=true no futuro).
        foreach ([
            'ÁLCOOL GEL/ESPUMA' => 'yes',
            'ALCOOL GEL/ESPUMA' => 'yes',
            'ÁGUA E SABÃO' => 'yes',
            'AGUA E SABAO' => 'yes',
            'NÃO HIGIENIZOU' => 'no',
            'NAO HIGIENIZOU' => 'no',
            'NÃO HIGIENIZOU, MAS ESTAVA COM LUVAS' => 'no',
            'NAO HIGIENIZOU, MAS ESTAVA COM LUVAS' => 'no',
        ] as $label => $tone) {
            DB::table('question_options')
                ->where('question_id', self::ACTION_ID)
                ->whereRaw('UPPER(TRIM(label)) = ?', [mb_strtoupper($label)])
                ->update(['indicator_tone' => $tone]);
        }
    }

    public function down(): void
    {
        DB::table('questions')->whereIn('id', [self::ACTION_ID, ...self::OTHER_IDS])
            ->where('form_id', self::FORM_ID)
            ->update(['generates_indicator' => null]);

        DB::table('question_options')->where('question_id', self::ACTION_ID)
            ->update(['indicator_tone' => null]);
    }
};
