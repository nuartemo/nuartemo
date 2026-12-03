<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SuapLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_routes_are_disabled_without_credentials(): void
    {
        config(['services.suap.enabled' => false]);

        $this->get('/login')->assertNotFound();
        $this->get('/auth/suap')->assertNotFound();
        $this->get('/auth/suap/callback')->assertNotFound();
    }

    public function test_suap_logs_in_the_linked_account_with_state_and_pkce(): void
    {
        $user = User::factory()->bolsista()->create(['suap_identifier' => null]);
        $this->artisan('suap:link', ['email' => $user->email, 'identificador' => 'A123'])->assertSuccessful();

        $query = $this->startLogin();
        $callback = 'https://nuartemo.ifrn.edu.br/auth/suap/callback';
        $this->assertSame($callback, $query['redirect_uri']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('S256', $query['code_challenge_method']);
        Http::preventStrayRequests();
        Http::fake([
            'https://suap.ifrn.edu.br/o/token/' => Http::response(['access_token' => 'test-token']),
            'https://suap.ifrn.edu.br/api/rh/eu/' => Http::response(['identificacao' => 'A123']),
        ]);

        $this->get(route('suap.callback', ['code' => 'test-code', 'state' => $query['state']], false))
            ->assertRedirect('/painel-chaves')
            ->assertSessionMissing('suap.oauth');

        $this->assertAuthenticatedAs($user);
        Http::assertSent(function (Request $request) use ($query, $callback): bool {
            return $request->url() === 'https://suap.ifrn.edu.br/o/token/'
                && $request['redirect_uri'] === $callback
                && $request['code'] === 'test-code'
                && $request['client_secret'] === 'test-secret'
                && rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '=') === $query['code_challenge'];
        });
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://suap.ifrn.edu.br/api/rh/eu/'
            && $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_callback_rejects_an_invalid_or_consumed_state_before_contacting_suap(): void
    {
        $query = $this->startLogin();
        Http::preventStrayRequests();

        foreach (['invalid-state', $query['state']] as $state) {
            $this->get(route('suap.callback', ['code' => 'test-code', 'state' => $state], false))
                ->assertBadRequest()
                ->assertSee('A sessão de autenticação SUAP expirou.');
        }

        Http::assertNothingSent();
        $this->assertGuest();
    }

    public function test_first_suap_login_creates_a_student_without_claiming_an_account_by_email(): void
    {
        $existing = User::factory()->admin()->create(['suap_identifier' => null]);
        $this->completeLogin(['identificacao' => 'b456', 'nome_usual' => 'Ana Lima', 'email' => $existing->email])
            ->assertRedirect('/painel-chaves');

        $student = User::query()->where('suap_identifier', 'B456')->sole();
        $this->assertAuthenticatedAs($student);
        $this->assertSame(Role::Estudante, $student->role);
        $this->assertSame('Ana Lima', $student->name);
        $this->assertNull($existing->refresh()->suap_identifier);
    }

    public function test_role_is_never_taken_from_the_suap_profile(): void
    {
        $this->completeLogin(['identificacao' => 'C789', 'role' => 'admin', 'tipo_vinculo' => 'Servidor']);

        $this->assertSame(Role::Estudante, User::query()->where('suap_identifier', 'C789')->sole()->role);
    }

    public function test_initial_admin_is_promoted_on_login_even_without_seed(): void
    {
        $student = User::factory()->create(['suap_identifier' => '20241024010003']);

        $this->completeLogin(['identificacao' => '20241024010003'])->assertRedirect('/painel-chaves');

        $this->assertAuthenticatedAs($student);
        $this->assertSame(Role::Admin, $student->refresh()->role);
        $this->get('/painel-chaves')->assertHeader('X-Nuartemo-Build', config('app.build'));
    }

    public function test_suspended_or_revoked_accounts_cannot_log_in(): void
    {
        User::factory()->bolsista()->suspended()->create(['suap_identifier' => 'S1']);
        User::factory()->bolsista()->revoked()->create(['suap_identifier' => 'R1']);

        foreach (['S1', 'R1'] as $identifier) {
            $this->completeLogin(['identificacao' => $identifier])
                ->assertBadRequest()
                ->assertSee('Seu acesso ao NUARTE está suspenso ou desativado.');
            $this->assertGuest();
        }
    }

    public function test_expired_temporary_suspension_allows_login(): void
    {
        $user = User::factory()->bolsista()->suspended(now()->subMinute())->create(['suap_identifier' => 'T1']);

        $this->completeLogin(['identificacao' => 'T1'])->assertRedirect('/painel-chaves');
        $this->assertAuthenticatedAs($user);
    }

    public function test_suap_outage_shows_a_retryable_error(): void
    {
        $query = $this->startLogin();
        Http::preventStrayRequests();
        Http::fake(['https://suap.ifrn.edu.br/o/token/' => Http::failedConnection()]);

        $this->get(route('suap.callback', ['code' => 'test-code', 'state' => $query['state']], false))
            ->assertBadRequest()
            ->assertSee('Não foi possível conectar ao SUAP.');
        $this->assertGuest();
    }

    public function test_key_panel_requires_a_local_session_and_returns_after_login(): void
    {
        config(['services.suap.enabled' => true, 'services.suap.client_id' => 'test-client', 'services.suap.client_secret' => 'test-secret']);

        $this->get('/painel-chaves')->assertRedirect('/login');
        $query = $this->startLogin('/login');
        Http::preventStrayRequests();
        Http::fake([
            'https://suap.ifrn.edu.br/o/token/' => Http::response(['access_token' => 'test-token']),
            'https://suap.ifrn.edu.br/api/rh/eu/' => Http::response(['identificacao' => 'B456']),
        ]);

        $this->get(route('suap.callback', ['code' => 'test-code', 'state' => $query['state']], false))
            ->assertRedirect('/painel-chaves');

        $this->get('/painel-chaves')->assertOk()->assertSee('ChaveNUARTE');
        $this->get('/admin/eventos')->assertForbidden();
    }

    public function test_suspension_ends_an_already_open_session(): void
    {
        $user = User::factory()->bolsista()->create();
        $this->actingAs($user)->getJson('/api/v1/me')->assertOk();

        $user->update(['access_status' => 'suspended']);

        $this->getJson('/api/v1/me')->assertForbidden();
        $this->assertGuest();
    }

    public function test_rejected_scope_explains_the_error_and_offers_retry(): void
    {
        $query = $this->startLogin();
        Http::preventStrayRequests();

        $this->get(route('suap.callback', ['error' => 'invalid_scope', 'state' => $query['state']], false))
            ->assertBadRequest()
            ->assertSee('O SUAP recusou o escopo de acesso solicitado.')
            ->assertSee(route('suap.redirect'))
            ->assertDontSee('Senha');

        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    private function completeLogin(array $profile): TestResponse
    {
        $query = $this->startLogin();
        Http::preventStrayRequests();
        Http::fake([
            'https://suap.ifrn.edu.br/o/token/' => Http::response(['access_token' => 'test-token']),
            'https://suap.ifrn.edu.br/api/rh/eu/' => Http::response($profile),
        ]);

        return $this->get(route('suap.callback', ['code' => 'test-code', 'state' => $query['state']], false));
    }

    private function startLogin(string $path = '/auth/suap'): array
    {
        config([
            'app.url' => 'https://nuartemo.ifrn.edu.br',
            'services.suap.enabled' => true,
            'services.suap.client_id' => 'test-client',
            'services.suap.client_secret' => 'test-secret',
        ]);

        $response = $this->get($path);
        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://suap.ifrn.edu.br/o/authorize/?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        return $query;
    }
}
