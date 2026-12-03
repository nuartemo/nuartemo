<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\ReservationWorkflow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('suap:link {email} {identificador}', function (): int {
    $identifier = strtoupper(trim($this->argument('identificador')));

    if (! preg_match('/\A[A-Z0-9]{1,64}\z/', $identifier)) {
        $this->error('Informe um identificador SUAP alfanumérico válido.');

        return 1;
    }

    $user = User::query()->where('email', $this->argument('email'))->first();

    if (! $user) {
        $this->error('Conta local não encontrada.');

        return 1;
    }

    try {
        $user->suap_identifier = $identifier;
        $user->save();
    } catch (UniqueConstraintViolationException) {
        $this->error('Este identificador SUAP já está associado a outra conta.');

        return 1;
    }

    $this->info('Conta vinculada ao SUAP.');

    return 0;
})->purpose('Vincula uma conta local autorizada ao identificador do SUAP');

Artisan::command('usuarios:cargo {identificador} {cargo} {--nome=}', function (): int {
    $identifier = strtoupper(trim($this->argument('identificador')));
    $role = Role::tryFrom($this->argument('cargo'));

    if (! preg_match('/\A[A-Z0-9]{1,64}\z/', $identifier)) {
        $this->error('Informe um identificador SUAP alfanumérico válido.');

        return 1;
    }

    if (! $role) {
        $this->error('Cargo inválido. Use: '.implode(', ', array_column(Role::cases(), 'value')).'.');

        return 1;
    }

    $user = User::query()->firstOrNew(['suap_identifier' => $identifier]);
    $user->name ??= $this->option('nome') ?: $identifier;
    $user->role = $role;
    $user->save();

    $this->info("{$user->name} ({$identifier}) agora é {$role->label()}.");

    return 0;
})->purpose('Define o cargo de uma conta SUAP, criando-a se necessário (uso inicial e emergencial)');

Artisan::command('reservations:expire', function (): int {
    $this->info(ReservationWorkflow::expireOverdue().' reserva(s) expirada(s).');

    return 0;
})->purpose('Marca como expiradas as reservas aprovadas cujo período terminou sem retirada');

Schedule::command('reservations:expire')->everyMinute()->withoutOverlapping();
