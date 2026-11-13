<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Em bases novas a coluna já nasce como attendance_number; só renomeia no legado.
        if (Schema::hasColumn('evaluations', 'record_number') && ! Schema::hasColumn('evaluations', 'attendance_number')) {
            Schema::table('evaluations', function (Blueprint $table) {
                $table->renameColumn('record_number', 'attendance_number');
            });
        }

        $forms = DB::table('forms')->whereNotNull('identification')->get(['id', 'identification']);

        foreach ($forms as $form) {
            $data = json_decode((string) $form->identification, true);
            if (! is_array($data) || ! array_key_exists('record', $data)) {
                continue;
            }

            $data['attendance'] = $data['record'];
            unset($data['record']);

            DB::table('forms')->where('id', $form->id)->update([
                'identification' => json_encode($data, JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('evaluations', 'attendance_number') && ! Schema::hasColumn('evaluations', 'record_number')) {
            Schema::table('evaluations', function (Blueprint $table) {
                $table->renameColumn('attendance_number', 'record_number');
            });
        }

        $forms = DB::table('forms')->whereNotNull('identification')->get(['id', 'identification']);

        foreach ($forms as $form) {
            $data = json_decode((string) $form->identification, true);
            if (! is_array($data) || ! array_key_exists('attendance', $data)) {
                continue;
            }

            $data['record'] = $data['attendance'];
            unset($data['attendance']);

            DB::table('forms')->where('id', $form->id)->update([
                'identification' => json_encode($data, JSON_UNESCAPED_UNICODE),
            ]);
        }
    }
};
