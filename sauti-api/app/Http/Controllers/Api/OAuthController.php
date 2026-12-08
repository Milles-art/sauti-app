<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OAuthAccount;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Config-driven OAuth for the three providers shown on the sign-in page.
 *
 * No SDK dependency: authorization, token exchange and profile lookup are
 * plain HTTP calls. Providers become live as soon as their client id/secret
 * are set in the environment; until then the endpoints explain what is
 * missing instead of failing silently.
 */
class OAuthController extends Controller
{
    private const PROVIDERS = ['google', 'apple', 'microsoft'];

    private const STATE_TTL_SECONDS = 600;

    /** Which provider buttons are live, so the UI never offers a dead link. */
    public function providers(): JsonResponse
    {
        $status = [];
        foreach (self::PROVIDERS as $provider) {
            $status[$provider] = $this->configFor($provider) !== null;
        }

        return response()->json(['providers' => $status]);
    }

    /** Step 1: send the browser to the provider's consent screen. */
    public function redirect(Request $request, string $provider): JsonResponse|RedirectResponse
    {
        $this->assertProvider($provider);
        $config = $this->configFor($provider);
        if ($config === null) {
            return $this->notConfigured($provider);
        }

        $state = Str::random(40);
        Cache::put("oauth:state:{$state}", $provider, self::STATE_TTL_SECONDS);

        $query = http_build_query([
            'client_id' => $config['client_id'],
            'redirect_uri' => $config['redirect_uri'],
            'response_type' => 'code',
            'scope' => $config['scopes'],
            'state' => $state,
            ...($provider === 'apple' ? ['response_mode' => 'query'] : []),
        ]);

        return redirect($config['auth_url'].'?'.$query);
    }

    /** Step 2: exchange the code, resolve the person, issue a Sanctum token. */
    public function callback(Request $request, string $provider): JsonResponse|RedirectResponse
    {
        $this->assertProvider($provider);
        $config = $this->configFor($provider);
        if ($config === null) {
            return $this->notConfigured($provider);
        }

        $state = (string) $request->query('state', '');
        $cached = $state !== '' ? Cache::pull("oauth:state:{$state}") : null;
        if ($cached !== $provider) {
            throw ValidationException::withMessages(['state' => 'This sign-in attempt expired. Please try again.']);
        }
        if ($request->filled('error') || ! $request->filled('code')) {
            throw ValidationException::withMessages(['code' => 'Sign-in was cancelled or refused.']);
        }

        $token = $this->exchange($config, $provider, (string) $request->query('code'));
        $profile = $this->profile($config, $provider, $token);

        $account = OAuthAccount::where('provider', $provider)
            ->where('provider_user_id', $profile['id'])
            ->first();

        $user = $account?->user ?? User::where('email', $profile['email'])->first();
        if ($user === null) {
            $user = User::create([
                'name' => $profile['name'] ?: Str::title(Str::before((string) $profile['email'], '@')),
                'email' => $profile['email'],
                'password' => Hash::make(Str::random(40)),
            ]);
        }

        OAuthAccount::updateOrCreate(
            ['provider' => $provider, 'provider_user_id' => $profile['id']],
            ['user_id' => $user->id, 'email' => $profile['email']],
        );

        $plain = $user->createToken('sauti')->plainTextToken;

        return redirect($this->frontendUrl().'/auth/callback?token='.urlencode($plain));
    }

    /**
     * @return array{client_id: string, client_secret: string, auth_url: string, token_url: string, user_url: ?string, scopes: string, redirect_uri: string}|null
     */
    private function configFor(string $provider): ?array
    {
        $cfg = config("services.oauth.{$provider}");
        if (! is_array($cfg) || empty($cfg['client_id']) || empty($cfg['client_secret'])) {
            return null;
        }

        return [...$cfg, 'redirect_uri' => rtrim((string) config('app.url'), '/').'/api/auth/'.$provider.'/callback'];
    }

    /** @param array{client_id: string, client_secret: string, token_url: string, redirect_uri: string} $config */
    private function exchange(array $config, string $provider, string $code): string
    {
        $response = Http::asForm()->post($config['token_url'], [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri' => $config['redirect_uri'],
        ]);

        if (! $response->successful()) {
            throw ValidationException::withMessages(['code' => 'The provider could not complete sign-in.']);
        }

        return (string) ($response->json('access_token') ?? $response->json('id_token') ?? '');
    }

    /**
     * @param array{user_url: ?string, ...} $config
     * @return array{id: string, email: ?string, name: ?string}
     */
    private function profile(array $config, string $provider, string $token): array
    {
        if ($provider === 'apple') {
            // Apple returns the person in a signed id_token; the payload is
            // base64 JSON. Production should verify the signature against
            // Apple's JWKS before trusting it.
            $parts = explode('.', $token);
            $payload = isset($parts[1]) ? json_decode(base64_decode(strtr($parts[1], '-_', '+/')) ?: '', true) : null;
            $email = is_array($payload) ? ($payload['email'] ?? null) : null;

            return ['id' => (string) ($payload['sub'] ?? ''), 'email' => $email, 'name' => null];
        }

        $response = Http::withToken($token)->get((string) $config['user_url']);
        if (! $response->successful()) {
            throw ValidationException::withMessages(['code' => 'Could not read your profile from the provider.']);
        }

        $data = $response->json();
        $id = (string) ($data['sub'] ?? $data['id'] ?? '');
        $email = $data['email'] ?? $data['mail'] ?? $data['userPrincipalName'] ?? null;

        return [
            'id' => $id,
            'email' => $email,
            'name' => $data['name'] ?? $data['displayName'] ?? null,
        ];
    }

    private function assertProvider(string $provider): void
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);
    }

    private function notConfigured(string $provider): JsonResponse
    {
        return response()->json([
            'message' => Str::title($provider).' sign-in is not configured yet.',
            'setup' => "Set ".strtoupper($provider)."_CLIENT_ID and ".strtoupper($provider)."_CLIENT_SECRET in .env, then clear config cache.",
        ], 503);
    }

    private function frontendUrl(): string
    {
        return rtrim((string) (config('app.frontend_url') ?: 'http://127.0.0.1:5190'), '/');
    }
}
