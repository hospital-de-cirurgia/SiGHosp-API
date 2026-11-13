<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A soma do painel lê evaluation_id + question_id + tone.
 * Sem o tom no índice, o MariaDB busca a linha inteira (o TEXT de value) em cada resposta.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('answers', 'answers_eval_question_tone')) {
            return;
        }

        Schema::table('answers', function (Blueprint $table) {
            $table->index(['evaluation_id', 'question_id', 'tone'], 'answers_eval_question_tone');
        });
    }

    public function down(): void
    {
        if (! Schema::hasIndex('answers', 'answers_eval_question_tone')) {
            return;
        }

        Schema::table('answers', function (Blueprint $table) {
            $table->dropIndex('answers_eval_question_tone');
        });
    }
};
