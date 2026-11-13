<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('module', 50);
            $table->timestamps();
            $table->unique(['user_id', 'module']);
        });

        $now = now();
        DB::table('user_modules')->insertUsing(
            ['user_id', 'module', 'created_at', 'updated_at'],
            DB::table('users')->selectRaw("id, 'formularios', ?, ?", [$now, $now]),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('user_modules');
    }
};
