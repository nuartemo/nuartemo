<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SuapLoginController extends Controller
{
    private const AUTHORIZE_URL = 'https://suap.ifrn.edu.br/o/authorize/';

    private const TOKEN_URL = 'https://suap.ifrn.edu.br/o/token/';

    private const PROFILE_URL = 'https://suap.ifrn.edu.br/api/rh/eu/';

    public function redirect(Request $request): RedirectResponse
    {
        return $this->startAuthorization($request);
    }

    public function keyPanel(): Response
    {
        return response()->view('pages.key-panel')->header('Cache-Control', 'private, no-store');
    }

    private function startAuthorization(Request $request): RedirectResponse
    {
        abort_unless(config('services.suap.enabled'), 404);

        $state = Str::random(64);
        $verifier = Str::random(64);
        $request->session()->put('suap.oauth', [
            'state' => $state,
            'verifier' => $verifier,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->away(self::AUTHORIZE_URL.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.suap.client_id'),
            'redirect_uri' => $this->callbackUrl(),
            'scope' => config('services.suap.scope'),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function callback(Request $request): Response|RedirectResponse
    {
        abort_unless(config('services.suap.enabled'), 404);

        $attempt = $request->session()->pull('suap.oauth');
        $state = $request->query('state');
        $code = $request->query('code');

        $retry = 'suap.redirect';

        if (! $attempt || $attempt['expires_at'] <= now()->timestamp ||
            ! is_string($state) || ! hash_equals($attempt['state'], $state)) {
            return $this->failed('A sessão de autenticação SUAP expirou. Tente novamente.', $retry);
        }

        if ($request->query('error') === 'invalid_scope') {
            return $this->failed('O SUAP recusou o escopo de acesso solicitado. Confirme o escopo permitido para este cliente.', $retry);
        }

        if ($request->query->has('error') || ! is_string($code) || $code === '') {
            return $this->failed('A autorização no SUAP foi cancelada ou não pôde ser concluída.', $retry);
        }

        try {
            $client = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(10);

            $tokenResponse = $client->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->callbackUrl(),
                'client_id' => config('services.suap.client_id'),
                'client_secret' => config('services.suap.client_secret'),
                'code_verifier' => $attempt['verifier'],
            ]);

            $token = $tokenResponse->json('access_token');

            if (! $tokenResponse->successful() || ! is_string($token) || $token === '') {
                return $this->failed('Não foi possível concluir a autenticação com o SUAP. Tente novamente.', $retry);
            }

            $profile = $client->withToken($token)->get(self::PROFILE_URL);
        } catch (ConnectionException) {
            return $this->failed('Não foi possível conectar ao SUAP. Tente novamente.', $retry);
        }

        $identifier = $profile->json('identificacao');

        if (! $profile->successful() || ! is_string($identifier) || trim($identifier) === '') {
            return $this->failed('O SUAP não retornou uma identificação válida.', $retry);
        }

        $identifier = strtoupper(trim($identifier));

        if (! preg_match('/\A[A-Z0-9]{1,64}\z/', $identifier)) {
            return $this->failed('O SUAP não retornou uma identificação válida.', $retry);
        }

        // O vínculo é sempre pelo identificador SUAP, nunca pelo e-mail. Contas novas
        // entram como estudante; cargos só mudam pela gestão de equipe.
        $user = User::query()->firstOrCreate(
            ['suap_identifier' => $identifier],
            ['name' => $this->displayName($profile->json(), $identifier), 'role' => Role::Estudante],
        );

        // Administradores iniciais não dependem do seed ter rodado antes do primeiro login.
        if (array_key_exists($identifier, config('services.suap.initial_admins')) && $user->role !== Role::Admin) {
            $user->update(['role' => Role::Admin]);
        }

        if (! $user->hasActiveAccess()) {
            return $this->failed('Seu acesso ao NUARTE está suspenso ou desativado. Procure a coordenação.', $retry);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('key-panel', absolute: false));
    }

    /**
     * @param  array<string, mixed>|null  $profile
     */
    private function displayName(?array $profile, string $identifier): string
    {
        foreach (['nome_usual', 'nome_social', 'nome', 'nome_registro'] as $field) {
            $value = $profile[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return mb_substr(trim($value), 0, 255);
            }
        }

        return $identifier;
    }

    private function callbackUrl(): string
    {
        return rtrim(config('app.url'), '/').route('suap.callback', absolute: false);
    }

    private function failed(string $message, string $retry): Response
    {
        return response()->view('auth.suap-error', compact('message', 'retry'), 400)
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}
