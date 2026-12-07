<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reaplica o recorte da Meta 5: só "AÇÃO DE HIGIENIZAÇÃO" gera indicador.
 * O import legado zera generates_indicator (NULL) e a Meta 5 voltava a somar
 * técnica/adornos/orientação — taxa > 100% com denominador de avaliações.
 */
return new class extends Migration
{
    private const FORM_ID = 18;

    private const ACTION_ID = 1111135;

    /** @var list<int> */
    private const OTHER_IDS = [1111133, 1111134, 1111136, 1111137, 1111138];

    public function up(): void
    {
        DB::table('questions')->where('id', self::ACTION_ID)->where('form_id', self::FORM_ID)
            ->update(['generates_indicator' => null]);

        DB::table('questions')->whereIn('id', self::OTHER_IDS)->where('form_id', self::FORM_ID)
            ->update(['generates_indicator' => false]);
    }

    public function down(): void
    {
        DB::table('questions')->whereIn('id', [self::ACTION_ID, ...self::OTHER_IDS])
            ->where('form_id', self::FORM_ID)
            ->update(['generates_indicator' => null]);
    }
};
