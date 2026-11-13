<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Avaliações existentes passaram por assertComplete; tratá-las como salvas.
        DB::table('evaluations')->where('status', 'draft')->update(['status' => 'saved']);
    }

    public function down(): void
    {
        // Não reverte o backfill: o estado anterior era indistinguível.
    }
};
