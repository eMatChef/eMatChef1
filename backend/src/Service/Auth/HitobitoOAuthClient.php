<?php

declare(strict_types=1);

namespace App\Service\Auth;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class HitobitoOAuthClient
{
    private const SCOPES = ['openid', 'email', 'with_roles', 'groups', 'people'];

    /**
     * OIDC prompt=login: Hitobito signs out an existing MiData browser session and shows its login form.
     * Other prompt values are not configured by Hitobito (select_account fails there).
     */
    public const PROMPT_LOGIN = 'login';

    private readonly string $frontendBaseUrl;
    private readonly OAuthProviderConfig $envConfig;

    /** @var array<string, mixed>|null */
    private ?array $discoveryDocument = null;
    private ?string $discoveryIssuer = null;

    /**
     * Die skalaren Parameter sind der Fallback ohne MiDataOAuthSettings (Tests). Im Container liefert
     * MiDataOAuthSettings die wirksame Konfiguration (Superadmin-Einstellung, sonst Umgebungsvariablen).
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        string $frontendBaseUrl,
        #[Autowire('%env(MIDATA_OAUTH_ISSUER)%')]
        string $issuer,
        #[Autowire('%env(MIDATA_OAUTH_CLIENT_ID)%')]
        string $clientId = '',
        #[Autowire('%env(MIDATA_OAUTH_CLIENT_SECRET)%')]
        #[\SensitiveParameter]
        string $clientSecret = '',
        #[Autowire('%env(MIDATA_OAUTH_REDIRECT_URI)%')]
        string $redirectUri = '',
        private readonly ?MiDataOAuthSettings $settings = null,
    ) {
        $this->frontendBaseUrl = rtrim(trim($frontendBaseUrl), '/');
        $this->envConfig = new OAuthProviderConfig(
            MiDataOAuthSettings::SOURCE_ENV,
            true,
            MiDataOAuthSettings::normalizeUrl($issuer),
            trim($clientId),
            trim($clientSecret),
            trim($redirectUri),
        );
    }

    public function config(): OAuthProviderConfig
    {
        return $this->settings?->effective() ?? $this->envConfig;
    }

    public function isConfigured(): bool
    {
        $config = $this->config();

        return $this->frontendBaseUrl !== ''
            && $config->enabled
            && $this->isHttpsUrl($config->issuer)
            && $config->clientId !== ''
            && $config->clientSecret !== '';
    }

    /** Wirksame Redirect-URI: konfiguriert oder APP_FRONTEND_URL + /api/auth/midata/callback. */
    public function redirectUri(): string
    {
        $configured = $this->config()->redirectUri;

        return $configured !== '' ? $configured : $this->frontendBaseUrl . '/api/auth/midata/callback';
    }

    private function issuer(): string
    {
        return $this->config()->issuer;
    }

    private function clientId(): string
    {
        return $this->config()->clientId;
    }

    public function getFrontendBaseUrl(): string
    {
        return $this->frontendBaseUrl;
    }

    /**
     * @param array{token: string, nonce: string, codeVerifier: string} $state
     * @param string|null $prompt only {@see self::PROMPT_LOGIN} is supported
     */
    public function buildAuthorizationUrl(array $state, ?string $prompt = null): string
    {
        if (!$this->isConfigured()) {
            throw new MiDataOAuthException('not_configured', 'MiData OAuth is not configured');
        }
        if ($prompt !== null && $prompt !== self::PROMPT_LOGIN) {
            throw new \InvalidArgumentException('Unsupported MiData OIDC prompt value');
        }

        $discovery = $this->getDiscoveryDocument();
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $state['codeVerifier'], true)), '+/', '-_'), '=');

        $query = [
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'state' => $state['token'],
            'nonce' => $state['nonce'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ];
        if ($prompt !== null) {
            $query['prompt'] = $prompt;
        }

        return $this->requiredEndpoint($discovery, 'authorization_endpoint') . '?' . http_build_query($query);
    }

    public function fetchUserInfo(string $code, string $codeVerifier, string $expectedNonce): HitobitoOAuthSession
    {
        if (!$this->isConfigured()) {
            throw new MiDataOAuthException('not_configured', 'MiData OAuth is not configured');
        }
        if ($code === '') {
            throw new MiDataOAuthException('failed', 'Missing MiData authorization code');
        }

        $discovery = $this->getDiscoveryDocument();
        try {
            $tokenResponse = $this->httpClient->request('POST', $this->requiredEndpoint($discovery, 'token_endpoint'), [
                'body' => [
                    'code' => $code,
                    'client_id' => $this->clientId(),
                    'client_secret' => $this->config()->clientSecret,
                    'redirect_uri' => $this->redirectUri(),
                    'grant_type' => 'authorization_code',
                    'code_verifier' => $codeVerifier,
                ],
                'max_redirects' => 0,
            ]);
            $tokenData = $tokenResponse->toArray(false);
        } catch (\Throwable $exception) {
            throw new MiDataOAuthException('failed', 'MiData token exchange failed', previous: $exception);
        }

        $accessToken = $tokenData['access_token'] ?? null;
        $idToken = $tokenData['id_token'] ?? null;
        if (!is_string($accessToken) || $accessToken === '' || !is_string($idToken) || $idToken === '') {
            // OAuth-Fehlercode (z. B. invalid_client = Client-ID/Secret falsch, invalid_grant = Redirect-URI/Code) nur als Code loggen.
            $oauthError = is_string($tokenData['error'] ?? null) ? preg_replace('/[^a-z_]/', '', $tokenData['error']) : null;
            throw new MiDataOAuthException('failed', sprintf(
                'MiData token response is missing required tokens (HTTP %d%s)',
                $tokenResponse->getStatusCode(),
                $oauthError !== null && $oauthError !== '' ? ', error ' . $oauthError : '',
            ));
        }

        $idClaims = $this->verifyIdToken(
            $idToken,
            $expectedNonce,
            $discovery,
        );

        try {
            $userinfoResponse = $this->httpClient->request('GET', $this->requiredEndpoint($discovery, 'userinfo_endpoint'), [
                'headers' => ['Authorization' => 'Bearer ' . $accessToken],
                'max_redirects' => 0,
            ]);
            $userinfo = $userinfoResponse->toArray(false);
        } catch (\Throwable $exception) {
            throw new MiDataOAuthException('failed', 'MiData userinfo request failed', previous: $exception);
        }

        $subject = $userinfo['sub'] ?? null;
        if (!is_string($subject) || $subject === '' || !hash_equals($idClaims['sub'], $subject)) {
            throw new MiDataOAuthException('failed', 'MiData userinfo subject does not match the ID token');
        }

        $email = strtolower(trim((string) ($userinfo['email'] ?? $userinfo['with_roles_email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = null;
        }
        $firstName = trim((string) ($userinfo['given_name'] ?? $userinfo['first_name'] ?? $userinfo['with_roles_first_name'] ?? ''));
        $lastName = trim((string) ($userinfo['family_name'] ?? $userinfo['last_name'] ?? $userinfo['with_roles_last_name'] ?? ''));
        $roles = $userinfo['roles'] ?? null;
        if (!is_array($roles) || !array_is_list($roles)) {
            throw new MiDataOAuthException('failed', 'MiData userinfo roles are malformed');
        }
        try {
            $normalizedRoles = array_map(
                static function (mixed $role) use ($subject): HitobitoRole {
                    if (!is_array($role)) {
                        throw new \UnexpectedValueException('MiData userinfo role is malformed');
                    }

                    return HitobitoRole::fromUserInfo($role, $subject);
                },
                $roles,
            );
        } catch (\UnexpectedValueException $exception) {
            throw new MiDataOAuthException('failed', 'MiData userinfo roles are malformed', previous: $exception);
        }

        return new HitobitoOAuthSession(
            'midata',
            $accessToken,
            new MiDataOAuthUserInfo(
                $subject,
                $email,
                filter_var($userinfo['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
                $firstName !== '' ? $firstName : null,
                $lastName !== '' ? $lastName : null,
                $normalizedRoles,
                is_string($userinfo['nickname'] ?? null) ? $userinfo['nickname'] : null,
                self::normalizeOptionalId($userinfo['primary_group_id'] ?? null),
            ),
        );
    }

    private static function normalizeOptionalId(mixed $value): ?string
    {
        if (is_int($value) && $value > 0) {
            return (string) $value;
        }
        if (is_string($value) && $value !== '') {
            return $value;
        }

        return null;
    }

    /**
     * Verbindungstest für das Superadmin-UI: lädt das Discovery-Dokument und prüft jede Anforderung einzeln.
     * Gibt keine Secrets zurück und ändert nichts.
     *
     * @return array{ok: bool, issuer: string, redirect_uri: string, checks: list<array{key: string, ok: bool, detail: string}>}
     */
    public function diagnose(): array
    {
        $config = $this->config();
        $checks = [
            ['key' => 'enabled', 'ok' => $config->enabled, 'detail' => $config->enabled ? '' : 'MiData-Login ist ausgeschaltet.'],
            ['key' => 'issuer', 'ok' => $this->isHttpsUrl($config->issuer), 'detail' => $config->issuer],
            ['key' => 'client_id', 'ok' => $config->clientId !== '', 'detail' => ''],
            ['key' => 'client_secret', 'ok' => $config->clientSecret !== '', 'detail' => $config->secretUnreadable ? 'Secret nicht lesbar (APP_SECRET geändert?), bitte neu eingeben.' : ''],
            ['key' => 'frontend_url', 'ok' => $this->frontendBaseUrl !== '', 'detail' => $this->frontendBaseUrl],
        ];
        if ($this->isHttpsUrl($config->issuer)) {
            try {
                $document = $this->fetchDiscoveryDocument($config->issuer);
                $checks[] = ['key' => 'discovery', 'ok' => true, 'detail' => $config->issuer . '/.well-known/openid-configuration'];
                $problems = $this->discoveryProblems($document, $config->issuer);
                foreach ($problems as $key => $problem) {
                    $checks[] = ['key' => $key, 'ok' => $problem === null, 'detail' => $problem ?? ''];
                }
                if ($problems['endpoints'] === null && $config->clientId !== '' && $config->clientSecret !== '') {
                    $checks[] = $this->clientCredentialsCheck((string) $document['token_endpoint'], $config->clientId, $config->clientSecret);
                }
            } catch (MiDataOAuthException $exception) {
                $checks[] = ['key' => 'discovery', 'ok' => false, 'detail' => $exception->getMessage()];
            }
        }

        return [
            'ok' => array_reduce($checks, static fn (bool $carry, array $check): bool => $carry && $check['ok'], true),
            'issuer' => $config->issuer,
            'redirect_uri' => $this->redirectUri(),
            'checks' => $checks,
        ];
    }

    /**
     * Ein ungültiger Code zeigt, ob MiData den Client kennt: invalid_grant = Client bekannt, invalid_client = nicht.
     *
     * @return array{key: string, ok: bool, detail: string}
     */
    private function clientCredentialsCheck(string $tokenEndpoint, string $clientId, string $clientSecret): array
    {
        try {
            $response = $this->httpClient->request('POST', $tokenEndpoint, [
                'body' => [
                    'code' => 'ematchef-connection-test',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'redirect_uri' => $this->redirectUri(),
                    'grant_type' => 'authorization_code',
                    'code_verifier' => str_repeat('a', 43),
                ],
                'max_redirects' => 0,
                'timeout' => 10,
            ]);
            $data = $response->toArray(false);
            $error = \is_string($data['error'] ?? null) ? $data['error'] : '';
        } catch (\Throwable $exception) {
            return ['key' => 'client_credentials', 'ok' => false, 'detail' => 'MiData-Token-Endpoint nicht erreichbar: ' . $exception->getMessage()];
        }
        if ($error === 'invalid_grant') {
            return ['key' => 'client_credentials', 'ok' => true, 'detail' => ''];
        }

        return ['key' => 'client_credentials', 'ok' => false, 'detail' => $error === 'invalid_client'
            ? 'MiData kennt Client-ID/Secret nicht (invalid_client). Passt die Issuer-URL zur App (Test: pbs.puzzle.ch, Prod: db.scout.ch)?'
            : sprintf('Unerwartete Antwort von MiData (HTTP %d%s).', $response->getStatusCode(), $error !== '' ? ', ' . preg_replace('/[^a-z_]/', '', $error) : '')];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDiscoveryDocument(): array
    {
        $issuer = $this->issuer();
        if ($this->discoveryDocument !== null && $this->discoveryIssuer === $issuer) {
            return $this->discoveryDocument;
        }

        $document = $this->fetchDiscoveryDocument($issuer);
        foreach ($this->discoveryProblems($document, $issuer) as $problem) {
            if ($problem !== null) {
                throw new MiDataOAuthException('failed', 'MiData OIDC discovery: ' . $problem);
            }
        }
        $this->discoveryIssuer = $issuer;

        return $this->discoveryDocument = $document;
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchDiscoveryDocument(string $issuer): array
    {
        try {
            $response = $this->httpClient->request('GET', $issuer . '/.well-known/openid-configuration', [
                'max_redirects' => 0,
                'timeout' => 10,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new MiDataOAuthException('failed', sprintf('MiData OIDC discovery failed (HTTP %d)', $status));
            }
            $document = $response->toArray(false);
        } catch (MiDataOAuthException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new MiDataOAuthException('failed', 'MiData OIDC discovery failed: ' . $exception->getMessage(), previous: $exception);
        }

        return $document;
    }

    /**
     * Prüft das Discovery-Dokument; null = in Ordnung, sonst eine lesbare Meldung (ohne Secrets).
     *
     * @param array<string, mixed> $document
     * @return array<string, string|null>
     */
    private function discoveryProblems(array $document, string $issuer): array
    {
        $problems = [];
        $documentIssuer = $document['issuer'] ?? null;
        $problems['discovery_issuer'] = is_string($documentIssuer) && rtrim($documentIssuer, '/') === $issuer
            ? null
            : sprintf('issuer im Discovery-Dokument (%s) passt nicht zur konfigurierten Issuer-URL (%s)', is_string($documentIssuer) ? $documentIssuer : '-', $issuer);
        $badEndpoints = [];
        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri'] as $endpointName) {
            $endpoint = $document[$endpointName] ?? null;
            if (!is_string($endpoint) || !$this->isProviderUrl($endpoint)) {
                $badEndpoints[] = $endpointName;
            }
        }
        $problems['endpoints'] = $badEndpoints === [] ? null : 'fehlende oder fremde Endpoints: ' . implode(', ', $badEndpoints);
        $supportedScopes = $document['scopes_supported'] ?? [];
        $missingScopes = is_array($supportedScopes) ? array_values(array_diff(self::SCOPES, $supportedScopes)) : self::SCOPES;
        $problems['scopes'] = $missingScopes === [] ? null : 'Scopes nicht angeboten: ' . implode(', ', $missingScopes);
        $problems['signing_alg'] = $this->listContains($document, 'id_token_signing_alg_values_supported', 'RS256') ? null : 'RS256 für ID-Tokens nicht angeboten';
        $problems['response_type'] = $this->listContains($document, 'response_types_supported', 'code') ? null : 'response_type code nicht angeboten';
        $problems['grant_type'] = $this->listContains($document, 'grant_types_supported', 'authorization_code') ? null : 'grant_type authorization_code nicht angeboten';
        $problems['pkce'] = $this->listContains($document, 'code_challenge_methods_supported', 'S256') ? null : 'PKCE S256 nicht angeboten';
        $problems['token_auth'] = $this->listContains($document, 'token_endpoint_auth_methods_supported', 'client_secret_post') ? null : 'client_secret_post nicht angeboten';

        return $problems;
    }

    /**
     * Fehlt grant_types_supported, gilt der OIDC-Standardwert (authorization_code, implicit; Discovery 1.0, Abschnitt 3).
     * Alle anderen Listen müssen den Wert explizit enthalten.
     *
     * @param array<string, mixed> $document
     */
    private function listContains(array $document, string $key, string $value): bool
    {
        if (!array_key_exists($key, $document)) {
            return $key === 'grant_types_supported' && $value === 'authorization_code';
        }
        $list = $document[$key];

        return is_array($list) && in_array($value, $list, true);
    }

    /**
     * @param array<string, mixed> $discovery
     */
    private function requiredEndpoint(array $discovery, string $name): string
    {
        $endpoint = $discovery[$name] ?? null;
        if (!is_string($endpoint) || !$this->isProviderUrl($endpoint)) {
            throw new MiDataOAuthException('failed', 'MiData OIDC endpoint is invalid');
        }

        return $endpoint;
    }

    /**
     * @param array<string, mixed> $discovery
     * @return array{sub: string}
     */
    private function verifyIdToken(string $idToken, string $expectedNonce, array $discovery): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new MiDataOAuthException('failed', 'MiData ID token is malformed');
        }

        $header = $this->decodeJwtSegment($parts[0]);
        $claims = $this->decodeJwtSegment($parts[1]);
        $signature = $this->base64UrlDecode($parts[2]);
        if (
            !is_array($header)
            || !is_array($claims)
            || $signature === null
            || ($header['alg'] ?? null) !== 'RS256'
            || !is_string($header['kid'] ?? null)
        ) {
            throw new MiDataOAuthException('failed', 'MiData ID token header or claims are invalid');
        }

        try {
            $jwksResponse = $this->httpClient->request('GET', $this->requiredEndpoint($discovery, 'jwks_uri'), [
                'max_redirects' => 0,
            ]);
            $jwks = $jwksResponse->toArray(false);
        } catch (\Throwable $exception) {
            throw new MiDataOAuthException('failed', 'MiData signing keys could not be loaded', previous: $exception);
        }

        $key = null;
        foreach (($jwks['keys'] ?? []) as $candidate) {
            if (
                is_array($candidate)
                && ($candidate['kid'] ?? null) === $header['kid']
                && ($candidate['kty'] ?? null) === 'RSA'
                && (($candidate['use'] ?? 'sig') === 'sig')
                && (($candidate['alg'] ?? 'RS256') === 'RS256')
                && is_string($candidate['n'] ?? null)
                && is_string($candidate['e'] ?? null)
            ) {
                $key = $candidate;
                break;
            }
        }
        if ($key === null) {
            throw new MiDataOAuthException('failed', 'MiData ID token signing key was not found');
        }

        $publicKey = openssl_pkey_get_public($this->rsaJwkToPem($key['n'], $key['e']));
        $keyDetails = $publicKey !== false ? openssl_pkey_get_details($publicKey) : false;
        if (
            $publicKey === false
            || !is_array($keyDetails)
            || ($keyDetails['bits'] ?? 0) < 2048
            || openssl_verify($parts[0] . '.' . $parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1
        ) {
            throw new MiDataOAuthException('failed', 'MiData ID token signature is invalid');
        }

        $issuer = $discovery['issuer'];
        $audience = $claims['aud'] ?? null;
        $audiences = is_string($audience) ? [$audience] : $audience;
        $hasMultipleAudiences = is_array($audiences) && count($audiences) > 1;
        $now = time();
        if (
            ($claims['iss'] ?? null) !== $issuer
            || !is_array($audiences)
            || !in_array($this->clientId(), $audiences, true)
            || ($hasMultipleAudiences && !is_string($claims['azp'] ?? null))
            || (isset($claims['azp']) && $claims['azp'] !== $this->clientId())
            || !is_numeric($claims['exp'] ?? null)
            || (int) $claims['exp'] <= $now
            || !is_numeric($claims['iat'] ?? null)
            || (int) $claims['iat'] > $now + 60
            || (isset($claims['nbf']) && (!is_numeric($claims['nbf']) || (int) $claims['nbf'] > $now + 60))
            || !is_string($claims['nonce'] ?? null)
            || !hash_equals($expectedNonce, $claims['nonce'])
            || !is_string($claims['sub'] ?? null)
            || $claims['sub'] === ''
        ) {
            throw new MiDataOAuthException('failed', 'MiData ID token claims are invalid');
        }

        return ['sub' => $claims['sub']];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJwtSegment(string $segment): ?array
    {
        $json = $this->base64UrlDecode($segment);
        if ($json === null) {
            return null;
        }

        try {
            $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($value) ? $value : null;
    }

    private function base64UrlDecode(string $value): ?string
    {
        $base64 = strtr($value, '-_', '+/');
        $remainder = strlen($base64) % 4;
        if ($remainder !== 0) {
            $base64 .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode($base64, true);

        return $decoded === false ? null : $decoded;
    }

    private function rsaJwkToPem(string $modulus, string $exponent): string
    {
        $modulusBytes = $this->base64UrlDecode($modulus);
        $exponentBytes = $this->base64UrlDecode($exponent);
        if ($modulusBytes === null || $exponentBytes === null || $modulusBytes === '' || $exponentBytes === '') {
            throw new MiDataOAuthException('failed', 'MiData RSA key is invalid');
        }

        $rsaKey = $this->derSequence($this->derInteger($modulusBytes) . $this->derInteger($exponentBytes));
        $algorithm = hex2bin('300d06092a864886f70d0101010500');
        if ($algorithm === false) {
            throw new MiDataOAuthException('failed', 'Unable to encode MiData RSA key');
        }
        $subjectPublicKey = "\x03" . $this->derLength(strlen($rsaKey) + 1) . "\x00" . $rsaKey;
        $der = $this->derSequence($algorithm . $subjectPublicKey);

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function derInteger(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        } elseif ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }

        return "\x02" . $this->derLength(strlen($bytes)) . $bytes;
    }

    private function derSequence(string $bytes): string
    {
        return "\x30" . $this->derLength(strlen($bytes)) . $bytes;
    }

    private function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $encoded = '';
        while ($length > 0) {
            $encoded = chr($length & 0xff) . $encoded;
            $length >>= 8;
        }

        return chr(0x80 | strlen($encoded)) . $encoded;
    }

    private function isHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && is_string($parts['host'] ?? null)
            && $parts['host'] !== '';
    }

    private function isProviderUrl(string $url): bool
    {
        if (!$this->isHttpsUrl($url)) {
            return false;
        }

        $urlHost = parse_url($url, PHP_URL_HOST);
        $issuerHost = parse_url($this->issuer(), PHP_URL_HOST);

        return is_string($urlHost)
            && is_string($issuerHost)
            && strcasecmp($urlHost, $issuerHost) === 0;
    }
}
