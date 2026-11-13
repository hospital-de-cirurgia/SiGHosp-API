<?php

namespace Modules\Formularios\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Modules\Formularios\Models\Form;

class LinkFormUsersCommand extends Command
{
    protected $signature = 'formularios:link-forms
        {--email= : Limita ao usuário com este e-mail}
        {--form= : ID do formulário (senão todos os ativos)}
        {--all-users : Vincula a todos os usuários com módulo formularios}';

    protected $description = 'Vincula formulários a usuários (form_user) em lote';

    public function handle(): int
    {
        $formQuery = Form::query()->where('active', true);
        if ($this->option('form')) {
            $formQuery->where('id', (int) $this->option('form'));
        }
        $forms = $formQuery->get();
        if ($forms->isEmpty()) {
            $this->warn('Nenhum formulário encontrado.');

            return self::FAILURE;
        }

        $users = collect();
        if ($email = $this->option('email')) {
            $user = User::query()->where('email', $email)->first();
            if (! $user) {
                $this->error("Usuário {$email} não encontrado.");

                return self::FAILURE;
            }
            $users = collect([$user]);
        } elseif ($this->option('all-users')) {
            $users = User::query()->whereHas('modules', fn ($q) => $q->where('module', 'formularios'))->get();
        } else {
            $this->error('Informe --email=... ou --all-users.');

            return self::FAILURE;
        }

        $count = 0;
        foreach ($forms as $form) {
            $form->users()->syncWithoutDetaching($users->pluck('id')->all());
            $count += $users->count();
        }

        $this->info("Vínculos aplicados: {$forms->count()} formulário(s) × {$users->count()} usuário(s) (~{$count} relações).");

        return self::SUCCESS;
    }
}
