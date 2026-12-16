<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('james:admin {email} {--remove : Tirar o acesso de admin}', function (string $email) {
    $user = User::query()->where('email', $email)->first();

    if (! $user) {
        $this->error("Não existe nenhum utilizador com o email {$email}.");

        return 1;
    }

    $user->forceFill(['is_admin' => ! $this->option('remove')])->save();
    $this->info($user->is_admin ? "{$user->name} é agora admin." : "{$user->name} deixou de ser admin.");

    return 0;
})->purpose('Dá (ou tira) a um utilizador o acesso de admin: moderar POIs da comunidade');
