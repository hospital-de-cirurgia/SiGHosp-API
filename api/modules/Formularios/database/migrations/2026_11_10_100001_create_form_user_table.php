<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_user', function (Blueprint $table) {
            $table->foreignId('form_id')->constrained('forms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['form_id', 'user_id']);
        });

        $now = now();

        // Sem lockout: vincula todos os forms (não deletados) aos usuários do módulo.
        $userIds = DB::table('user_modules')->where('module', 'formularios')->pluck('user_id');
        $formIds = DB::table('forms')->whereNull('deleted_at')->pluck('id');

        $rows = [];
        foreach ($formIds as $formId) {
            foreach ($userIds as $userId) {
                $rows[] = [
                    'form_id' => $formId,
                    'user_id' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('form_user')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('form_user');
    }
};
