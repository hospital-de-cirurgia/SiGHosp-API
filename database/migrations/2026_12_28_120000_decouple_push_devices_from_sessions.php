<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_devices', function (Blueprint $table) {
            $table->dropForeign(['access_token_id']);
        });
        Schema::table('push_devices', function (Blueprint $table) {
            $table->unsignedBigInteger('access_token_id')->nullable()->change();
            $table->foreign('access_token_id')->references('id')->on('personal_access_tokens')->nullOnDelete();
            $table->timestampTz('last_seen_at')->nullable()->index();
        });
        DB::table('push_devices')->update(['last_seen_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        DB::table('push_devices')->whereNull('access_token_id')->delete();
        Schema::table('push_devices', function (Blueprint $table) {
            $table->dropForeign(['access_token_id']);
            $table->dropIndex(['last_seen_at']);
            $table->dropColumn('last_seen_at');
        });
        Schema::table('push_devices', function (Blueprint $table) {
            $table->unsignedBigInteger('access_token_id')->nullable(false)->change();
            $table->foreign('access_token_id')->references('id')->on('personal_access_tokens')->cascadeOnDelete();
        });
    }
};
