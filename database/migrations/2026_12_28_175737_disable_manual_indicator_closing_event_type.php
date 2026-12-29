<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->setEnabled(false);
    }

    public function down(): void
    {
        $this->setEnabled(true);
    }

    private function setEnabled(bool $enabled): void
    {
        DB::table('event_types')->whereNull('code')
            ->where('name', 'Fechamento de indicadores')
            ->update(['enabled' => $enabled]);
    }
};
