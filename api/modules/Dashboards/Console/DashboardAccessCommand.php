<?php

namespace Modules\Dashboards\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Modules\Dashboards\Models\Dashboard;

class DashboardAccessCommand extends Command
{
    protected $signature = 'dashboard:access
        {action : grant | revoke | list}
        {email? : E-mail do usuário}
        {dashboard?* : IDs dos dashboards (grant/revoke)}';

    protected $description = 'Concede, revoga ou lista o acesso de um usuário aos dashboards';

    public function handle(): int
    {
        $action = (string) $this->argument('action');
        if (! in_array($action, ['grant', 'revoke', 'list'], true)) {
            $this->error('Ação deve ser grant, revoke ou list.');

            return self::FAILURE;
        }

        $email = $this->argument('email');
        if (! $email) {
            Dashboard::query()->withCount(['users', 'forms'])->orderBy('id')->get()
                ->each(fn (Dashboard $dashboard) => $this->line("#{$dashboard->id} {$dashboard->name} ({$dashboard->forms_count} formulário(s), {$dashboard->users_count} usuário(s))"));

            return self::SUCCESS;
        }

        $user = User::query()
            ->where('username', $email)
            ->orWhere('email', $email)
            ->first();
        if (! $user) {
            $this->error("Usuário {$email} não encontrado.");

            return self::FAILURE;
        }

        if ($action === 'list') {
            $dashboards = Dashboard::query()->visibleTo($user)->orderBy('id')->get();
            $this->line($dashboards->isEmpty() ? 'Nenhum dashboard.' : $dashboards->map(fn (Dashboard $d) => "#{$d->id} {$d->name}")->implode(PHP_EOL));

            return self::SUCCESS;
        }

        $ids = array_map('intval', (array) $this->argument('dashboard'));
        $dashboards = Dashboard::query()->whereIn('id', $ids)->get();
        $found = $dashboards->pluck('id')->all();
        $missing = array_diff($ids, $found);
        if ($ids === [] || $missing !== []) {
            $this->error($ids === [] ? 'Informe ao menos um ID de dashboard.' : 'Dashboards inexistentes: '.implode(', ', $missing));

            return self::FAILURE;
        }

        $dashboards->each(fn (Dashboard $dashboard) => $action === 'grant'
            ? $dashboard->users()->syncWithoutDetaching([$user->id])
            : $dashboard->users()->detach($user->id));

        $this->info(($action === 'grant' ? 'Acesso concedido' : 'Acesso revogado')." a {$email}: #".implode(', #', $found));

        return self::SUCCESS;
    }
}
