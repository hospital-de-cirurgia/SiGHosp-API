<?php

namespace Modules\Formularios\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Copia as tabelas do módulo do MySQL legado (Hostinger) para uma base local.
 * O usuário remoto tem limite de conexões por hora compartilhado com o BI: o dump
 * usa uma conexão para as tabelas fixas e outra para as tabelas de opções dos selects.
 */
class LegacySnapshotCommand extends Command
{
    protected $signature = 'formularios:legacy-snapshot';

    protected $description = 'Copia as tabelas de formulários do banco legado para a base local de snapshot';

    private const TABLES = [
        'setor',
        'formulario',
        'formulario_perguntas',
        'formulario_perguntas_grupo',
        'formulario_opcoes',
        'formulario_campos_avaliacao',
        'formulario_avaliacao',
        'formulario_respostas',
        'formulario_turnos',
    ];

    public function handle(): int
    {
        $remote = config('database.connections.legacy');
        $local = config('database.connections.legacy_snapshot');
        if (! $remote['database'] || ! $remote['username']) {
            $this->error('Configure LEGACY_DB_* no .env.');

            return self::FAILURE;
        }

        $bin = $this->mysqlBin();
        $dir = storage_path('app/legacy');
        File::ensureDirectoryExists($dir);
        $stamp = now()->format('Ymd-His');

        $this->info("Criando base local {$local['database']}…");
        $this->localStatement("CREATE DATABASE IF NOT EXISTS `{$local['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $main = "{$dir}/snapshot-{$stamp}.sql";
        if (! $this->dump($bin, $remote, self::TABLES, $main) || ! $this->load($bin, $local, $main)) {
            return self::FAILURE;
        }

        $extra = DB::connection('legacy_snapshot')->table('formulario_campos_avaliacao')
            ->whereNotNull('tabela_select')->where('tabela_select', '<>', '')
            ->distinct()->pluck('tabela_select')
            ->map(fn ($table) => preg_replace('/[^a-zA-Z0-9_]/', '', strtolower(trim((string) $table))))
            ->filter(fn ($table) => $table !== '' && ! in_array($table, self::TABLES, true))
            ->values()->all();

        if ($extra !== []) {
            $file = "{$dir}/snapshot-{$stamp}-opcoes.sql";
            $this->line('Tabelas de opções: '.implode(', ', $extra));
            if (! $this->dump($bin, $remote, $extra, $file) || ! $this->load($bin, $local, $file)) {
                return self::FAILURE;
            }
        }

        $rows = collect([...self::TABLES, ...$extra])->map(fn ($table) => [$table, DB::connection('legacy_snapshot')->table($table)->count()]);
        $this->table(['Tabela', 'Linhas'], $rows->all());
        $this->info("Snapshot pronto em {$local['database']} ({$main}).");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $remote
     * @param  array<int, string>  $tables
     */
    private function dump(string $bin, array $remote, array $tables, string $file): bool
    {
        $this->info('Baixando '.count($tables).' tabela(s) do legado…');
        $result = Process::timeout(1800)
            ->env(['MYSQL_PWD' => (string) $remote['password']])
            ->run([
                "{$bin}mysqldump",
                '--host='.$remote['host'],
                '--port='.$remote['port'],
                '--user='.$remote['username'],
                '--default-character-set=utf8mb4',
                '--single-transaction',
                '--skip-lock-tables',
                '--no-tablespaces',
                '--quick',
                '--skip-triggers',
                '--result-file='.$file,
                $remote['database'],
                ...$tables,
            ]);

        if ($result->failed()) {
            $this->error('mysqldump falhou: '.trim($result->errorOutput()));

            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $local
     */
    private function load(string $bin, array $local, string $file): bool
    {
        // Hostinger (MySQL 8) emite utf8mb4_0900_*; o XAMPP local é MariaDB 10.4 e rejeita.
        $sql = str_replace(
            ['utf8mb4_0900_ai_ci', 'utf8mb4_0900_as_ci', 'utf8mb4_0900_as_cs', 'utf8mb4_0900_bin'],
            'utf8mb4_unicode_ci',
            (string) file_get_contents($file),
        );

        $result = Process::timeout(1800)
            ->env(['MYSQL_PWD' => (string) $local['password']])
            ->input($sql)
            ->run([
                "{$bin}mysql",
                '--host='.$local['host'],
                '--port='.$local['port'],
                '--user='.$local['username'],
                '--default-character-set=utf8mb4',
                $local['database'],
            ]);

        if ($result->failed()) {
            $this->error('Falha ao carregar o snapshot: '.trim($result->errorOutput()));

            return false;
        }

        return true;
    }

    private function localStatement(string $sql): void
    {
        $config = config('database.connections.legacy_snapshot');
        $pdo = new \PDO("mysql:host={$config['host']};port={$config['port']}", $config['username'], $config['password']);
        $pdo->exec($sql);
    }

    private function mysqlBin(): string
    {
        $dir = (string) env('MYSQL_BIN_DIR', PHP_OS_FAMILY === 'Windows' && is_dir('C:\\xampp\\mysql\\bin') ? 'C:\\xampp\\mysql\\bin' : '');

        return $dir === '' ? '' : rtrim($dir, '\\/').DIRECTORY_SEPARATOR;
    }
}
