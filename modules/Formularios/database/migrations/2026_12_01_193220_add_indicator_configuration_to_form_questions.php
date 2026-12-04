<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->boolean('generates_indicator')->nullable();
        });

        Schema::table('question_options', function (Blueprint $table): void {
            $table->string('indicator_tone', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('question_options', function (Blueprint $table): void {
            $table->dropColumn('indicator_tone');
        });

        Schema::table('questions', function (Blueprint $table): void {
            $table->dropColumn('generates_indicator');
        });
    }
};
