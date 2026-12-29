<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Cadastra os coordenadores dos setores clínicos (aba Planilha1: Alas, CC, SCIH e UTIs),
 * cria o perfil somente-leitura `coordenador` (apenas módulo `dashboards`),
 * vincula `sector_managers` e libera os dashboards correspondentes (`dashboard_user`).
 *
 * Idempotente: pode ser executado localmente e em produção sem sobrescrever senhas
 * nem papéis de usuários já existentes.
 *
 * Uso: php artisan db:seed --class=SectorManagersSeeder --force
 */
class SectorManagersSeeder extends Seeder
{
    public const ROLE_SLUG = 'coordenador';

    /** @var list<array{name: string, cpf: string, sectors: list<string>, dashboards: list<string>}> */
    private const COORDINATORS = [
        ['name' => 'THAMIRES SOUZA RODRIGUES', 'cpf' => '022.439.715-00', 'sectors' => ['ALA A', 'ALA E'], 'dashboards' => ['NSP']],
        ['name' => 'CARINE CRUZ GONCALVES SILVA', 'cpf' => '018.675.595-36', 'sectors' => ['ALA B'], 'dashboards' => ['NSP']],
        ['name' => 'CLEVERTON DE JESUS DA PAIXAO', 'cpf' => '055.417.595-95', 'sectors' => ['ALA D'], 'dashboards' => ['NSP']],
        ['name' => 'LORENA PINA GALDINO', 'cpf' => '074.594.395-09', 'sectors' => ['ALA F'], 'dashboards' => ['NSP']],
        ['name' => 'NATALIE OLIVEIRA SANTANA', 'cpf' => '049.078.655-38', 'sectors' => ['ALA G', 'ALA I'], 'dashboards' => ['NSP']],
        ['name' => 'VANESSA COSTA SANTOS', 'cpf' => '039.576.625-75', 'sectors' => ['ALA H', 'UTI Z'], 'dashboards' => ['NSP']],
        ['name' => 'MARIA CLAUDIA PEREIRA FARIAS', 'cpf' => '045.198.185-59', 'sectors' => ['ALA J'], 'dashboards' => ['NSP']],
        ['name' => 'SAMARA MONTEIRO COSTA', 'cpf' => '046.576.865-26', 'sectors' => ['ALA K'], 'dashboards' => ['NSP']],
        ['name' => 'LUANA LUIZA DE OLIVEIRA', 'cpf' => '046.058.605-09', 'sectors' => ['CENTRO CIRURGICO DA CARDIO', 'CENTRO CIRURGICO GERAL'], 'dashboards' => ['NSP']],
        ['name' => 'ALESSANDRA IGNACIO COSTA', 'cpf' => '053.153.405-70', 'sectors' => ['SCIH'], 'dashboards' => ['SCIH']],
        ['name' => 'JOSE YURI SILVA SANTOS', 'cpf' => '084.384.055-25', 'sectors' => ['UTI U', 'UTI X'], 'dashboards' => ['NSP']],
        ['name' => 'ALINE CARDOSO OLIVEIRA PORTUGAL', 'cpf' => '000.703.675-23', 'sectors' => ['UTI V', 'UTI W'], 'dashboards' => ['NSP']],
        ['name' => 'PEDRO VENICIUS SANTOS LIMA', 'cpf' => '074.648.085-76', 'sectors' => ['UTI Y'], 'dashboards' => ['NSP']],
    ];

    public function run(): void
    {
        $role = Role::query()->firstOrCreate(
            ['slug' => self::ROLE_SLUG],
            [
                'name' => 'Coordenador de Setor',
                'description' => 'Acesso de leitura aos dashboards dos setores coordenados e recebimento de notificações de indicadores.',
            ],
        );

        // Mapa de setores normalizado (independe de IDs entre local e produção).
        $sectorMap = [];
        foreach (DB::table('sectors')->orderBy('id')->get(['id', 'name']) as $sector) {
            $key = $this->normalize((string) $sector->name);
            $sectorMap[$key] ??= (int) $sector->id;
        }

        // Mapa de dashboards por palavra-chave (NSP / SCIH).
        $dashboardMap = [];
        foreach (DB::table('dashboards')->get(['id', 'name']) as $dashboard) {
            $norm = $this->normalize((string) $dashboard->name);
            if (str_contains($norm, 'nsp') || str_contains($norm, 'nucleo de seguranca')) {
                $dashboardMap['NSP'] = (int) $dashboard->id;
            }
            if (str_contains($norm, 'scih')) {
                $dashboardMap['SCIH'] = (int) $dashboard->id;
            }
        }

        $existingByName = [];
        foreach (User::query()->get() as $u) {
            $existingByName[$this->normalize($u->name)] = $u;
        }

        $created = 0;
        $reused = 0;
        $linkedSectors = 0;
        $missingSectors = [];

        DB::transaction(function () use ($role, $sectorMap, $dashboardMap, &$existingByName, &$created, &$reused, &$linkedSectors, &$missingSectors): void {
            $now = now();

            foreach (self::COORDINATORS as $entry) {
                $digits = preg_replace('/\D/', '', $entry['cpf']) ?? '';
                if (strlen($digits) < 4) {
                    $this->command?->warn("Pulado sem CPF válido: {$entry['name']}");
                    continue;
                }

                $sectorIds = [];
                foreach ($entry['sectors'] as $sectorName) {
                    $sectorId = $sectorMap[$this->normalize($sectorName)] ?? null;
                    if ($sectorId === null) {
                        $missingSectors[] = $sectorName;
                        continue;
                    }
                    $sectorIds[] = $sectorId;
                }

                $normName = $this->normalize($entry['name']);
                $username = $this->usernameFromName($entry['name']);
                $user = $existingByName[$normName] ?? User::query()->where('username', $username)->first();

                if ($user === null) {
                    $user = User::query()->create([
                        'name' => $entry['name'],
                        'username' => $username,
                        'email' => null,
                        'password' => substr($digits, 0, 4),
                        'sector_id' => $sectorIds[0] ?? null,
                    ]);
                    $existingByName[$normName] = $user;
                    $created++;

                    // Apenas usuários novos recebem o papel somente-leitura `coordenador`.
                    DB::table('user_role')->insertOrIgnore([
                        'user_id' => $user->id,
                        'role_id' => $role->id,
                    ]);
                } else {
                    $reused++;
                    if ($user->sector_id === null && isset($sectorIds[0])) {
                        $user->sector_id = $sectorIds[0];
                        $user->save();
                    }
                }

                // Garante acesso ao módulo `dashboards`.
                $hasDashboardsModule = DB::table('user_modules')
                    ->where('user_id', $user->id)
                    ->where('module', 'dashboards')
                    ->exists();
                if (! $hasDashboardsModule) {
                    DB::table('user_modules')->insert([
                        'user_id' => $user->id,
                        'module' => 'dashboards',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                // Vincula os setores gerenciados em `sector_managers`.
                foreach ($sectorIds as $sectorId) {
                    $linkedSectors += DB::table('sector_managers')->insertOrIgnore([
                        'user_id' => $user->id,
                        'sector_id' => $sectorId,
                    ]);
                }

                // Vincula aos dashboards correspondentes (`dashboard_user`).
                foreach ($entry['dashboards'] as $code) {
                    $dashboardId = $dashboardMap[$code] ?? null;
                    if ($dashboardId === null) {
                        continue;
                    }
                    DB::table('dashboard_user')->insertOrIgnore([
                        'dashboard_id' => $dashboardId,
                        'user_id' => $user->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });

        $this->command?->info("Coordenadores criados: {$created} | Reaproveitados: {$reused} | Novos vínculos sector_managers: {$linkedSectors}");
        if ($missingSectors !== []) {
            $this->command?->warn('Setores não encontrados: '.implode(', ', array_unique($missingSectors)));
        }
    }

    private function normalize(string $text): string
    {
        $clean = trim(str_replace("\xc2\xa0", ' ', $text));
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $clean);

        return mb_strtolower(trim($ascii === false ? $clean : $ascii));
    }

    private function usernameFromName(string $name): string
    {
        $parts = preg_split('/\s+/', $this->normalize($name)) ?: [];
        $first = preg_replace('/[^a-z]/', '', $parts[0] ?? '') ?? '';
        $last = preg_replace('/[^a-z]/', '', end($parts) ?: '') ?? '';

        return $first.'.'.$last;
    }
}
