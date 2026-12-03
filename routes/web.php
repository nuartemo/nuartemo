<?php

use App\Http\Controllers\Api\AccessRulesController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\KeyController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MovementController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\SpaceController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\AuthenticatedSessionController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\PublicEventController;
use App\Http\Controllers\SuapLoginController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'pages.home')->name('home');

Route::get('/eventos', [PublicEventController::class, 'index'])->name('events.public');
Route::get('/eventos/feed', [PublicEventController::class, 'feed'])->name('events.feed');
Route::get('/painel-chaves', [SuapLoginController::class, 'keyPanel'])
    ->middleware(['auth', 'active'])
    ->name('key-panel');
Route::get('/auth/suap/callback', [SuapLoginController::class, 'callback'])->name('suap.callback');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SuapLoginController::class, 'redirect'])->name('login');
    Route::get('/auth/suap', [SuapLoginController::class, 'redirect'])->name('suap.redirect');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'active', 'can:manage-events'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::resource('eventos', EventController::class)
        ->parameters(['eventos' => 'event'])
        ->only(['index', 'store', 'update', 'destroy'])
        ->names('events');
});

/*
 * API do painel de chaves: sessão web (cookie + CSRF), autorização por Policies.
 */
Route::middleware(['auth', 'active'])->prefix('api/v1')->name('api.')->group(function (): void {
    Route::get('/me', [MeController::class, 'show'])->name('me');
    Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');

    Route::get('/spaces', [SpaceController::class, 'index'])->name('spaces.index');
    Route::get('/spaces/{space}', [SpaceController::class, 'show'])->name('spaces.show');
    Route::get('/keys', [KeyController::class, 'index'])->name('keys.index');
    Route::get('/keys/{key}', [KeyController::class, 'show'])->name('keys.show');
    Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
    Route::get('/reservations/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');
    Route::get('/movements', [MovementController::class, 'index'])->name('movements.index');
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::get('/settings/access-rules', [AccessRulesController::class, 'show'])->name('settings.access-rules.show');

    Route::middleware('throttle:panel-writes')->group(function (): void {
        Route::post('/spaces', [SpaceController::class, 'store'])->name('spaces.store');
        Route::patch('/spaces/{space}', [SpaceController::class, 'update'])->name('spaces.update');
        Route::post('/spaces/{space}/archive', [SpaceController::class, 'archive'])->name('spaces.archive');

        Route::post('/keys', [KeyController::class, 'store'])->name('keys.store');
        Route::patch('/keys/{key}', [KeyController::class, 'update'])->name('keys.update');
        Route::post('/keys/{key}/archive', [KeyController::class, 'archive'])->name('keys.archive');
        Route::put('/keys/{key}/block', [KeyController::class, 'updateBlock'])->name('keys.block');

        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::patch('/reservations/{reservation}', [ReservationController::class, 'update'])->name('reservations.update');
        Route::post('/reservations/{reservation}/approve', [ReservationController::class, 'approve'])->name('reservations.approve');
        Route::post('/reservations/{reservation}/reject', [ReservationController::class, 'reject'])->name('reservations.reject');
        Route::post('/reservations/{reservation}/checkout', [ReservationController::class, 'checkout'])->name('reservations.checkout');
        Route::post('/reservations/{reservation}/return', [ReservationController::class, 'returnKey'])->name('reservations.return');
        Route::post('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->name('reservations.cancel');

        Route::patch('/users/{user}/role', [UserController::class, 'updateRole'])->name('users.role');
        Route::patch('/users/{user}/access', [UserController::class, 'updateAccess'])->name('users.access');

        Route::put('/settings/access-rules', [AccessRulesController::class, 'update'])->name('settings.access-rules.update');
    });
});

$institutionalPages = [
    'about' => '/sobre',
    'artevivencias' => '/artevivencias',
    'a_cicuta' => '/projetos/a-cicuta',
    'andaluz' => '/projetos/andaluz',
    'banda_descendentes' => '/projetos/banda-descendentes',
    'banda_sn' => '/projetos/banda-sn',
    'clube_de_escrita' => '/projetos/clube-de-escrita',
    'clube_do_livro' => '/projetos/clube-do-livro',
    'flauteando' => '/projetos/flauteando',
    'nuav' => '/projetos/nuav',
    'passocompasso' => '/projetos/passocompasso',
    'rabisco' => '/projetos/rabisco',
    'thank_you' => '/mensagem-enviada',
];

foreach ($institutionalPages as $name => $path) {
    Route::view($path, "pages.{$name}")->name($name);
    Route::redirect("/{$name}.html", $path, 302);
}

Route::redirect('/index.html', '/', 302);
Route::redirect('/eventos.php', '/eventos', 302);
Route::redirect('/eventos2.php', '/admin/eventos', 302);
Route::redirect('/login.php', '/login', 302);
Route::redirect('/listar_evento.php', '/eventos/feed', 302);
