<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'username')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('username')->nullable()->unique()->after('name');
            });
        }

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('users', function (Blueprint $table) {
                $table->string('email')->nullable()->change();
            });
        } else {
            DB::statement('ALTER TABLE users MODIFY email VARCHAR(255) NULL');
        }

        $used = [];
        foreach (DB::table('users')->orderBy('id')->get(['id', 'email', 'username']) as $row) {
            if (filled($row->username)) {
                $used[Str::lower((string) $row->username)] = true;
            }
        }

        foreach (DB::table('users')->orderBy('id')->get(['id', 'email', 'username']) as $row) {
            $raw = trim((string) $row->email);
            $current = trim((string) $row->username);

            if ($current !== '') {
                $username = Str::lower($current);
            } else {
                $base = str_contains($raw, '@') ? Str::before($raw, '@') : $raw;
                $base = Str::lower(Str::transliterate($base !== '' ? $base : 'user'.$row->id));
                $base = preg_replace('/[^a-z0-9._-]+/', '', $base) ?: 'user'.$row->id;
                $username = $base;
                $n = 2;
                while (isset($used[$username])) {
                    $username = $base.$n;
                    $n++;
                }
            }

            $used[$username] = true;

            DB::table('users')->where('id', $row->id)->update([
                'username' => $username,
                'email' => str_contains($raw, '@') ? $raw : null,
            ]);
        }

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('users', function (Blueprint $table) {
                $table->string('username')->nullable(false)->change();
            });
        } else {
            DB::statement('ALTER TABLE users MODIFY username VARCHAR(255) NOT NULL');
        }
    }

    public function down(): void
    {
        foreach (DB::table('users')->whereNull('email')->orderBy('id')->get(['id', 'username']) as $row) {
            DB::table('users')->where('id', $row->id)->update([
                'email' => $row->username.'@formularios.local',
            ]);
        }

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('users', function (Blueprint $table) {
                $table->string('email')->nullable(false)->change();
            });
        } else {
            DB::statement('ALTER TABLE users MODIFY email VARCHAR(255) NOT NULL');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
