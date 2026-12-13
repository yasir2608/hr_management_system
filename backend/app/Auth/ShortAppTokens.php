<?php

namespace App\Auth;

use Http\Discovery\Psr17FactoryDiscovery;
use Illuminate\Contracts\Encryption\Encrypter;
use Laravel\Passport\Bridge\ClientRepository as ClientCredentials;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use League\OAuth2\Server\CryptTrait;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Throwable;

/**
 * The tokens and addresses of other Short apps (Short Ticketing) that sign people in through "Sign in with Short".
 *
 * When a person signs out of an app, the app ends its own Short sign-in by revoking its tokens (OAuth 2 token
 * revocation, RFC 7009), then sends the browser to Short HR's sign-out page, which ends the shared Short HR sign-in and
 * returns the person to an address of that app.
 */
class ShortAppTokens
{
    use CryptTrait;

    public function __construct(
        Encrypter $encrypter,
        private readonly ResourceServer $resourceServer,
        private readonly ClientRepository $clients,
        private readonly ClientCredentials $credentials,
    ) {
        // Refresh tokens are encrypted with the same key Passport's token endpoint uses.
        $this->setEncryptionKey(Passport::tokenEncryptionKey($encrypter));
    }

    /**
     * The app, if the id and secret are right and it has not been revoked.
     */
    public function authenticatedApp(?string $clientId, ?string $secret): ?Client
    {
        if (blank($clientId) || blank($secret) || ! $this->credentials->validateClient($clientId, $secret, null)) {
            return null;
        }

        return $this->clients->findActive($clientId);
    }

    /**
     * An active app by id, for the sign-out page.
     */
    public function activeApp(?string $clientId): ?Client
    {
        return blank($clientId) ? null : $this->clients->findActive($clientId);
    }

    /**
     * Revokes a refresh token or an access token of this app, together with the rest of that sign-in: the access
     * token and every refresh token issued with it. Unknown, expired or another app's tokens are ignored, as the
     * standard asks, so the answer never tells the caller whether a token existed.
     */
    public function revoke(Client $app, string $token, ?string $hint = null): void
    {
        $accessTokenId = $hint === 'access_token'
            ? $this->accessTokenIdOf($app, $token) ?? $this->accessTokenIdFromRefreshToken($app, $token)
            : $this->accessTokenIdFromRefreshToken($app, $token) ?? $this->accessTokenIdOf($app, $token);

        if ($accessTokenId === null) {
            return;
        }

        Passport::token()->newQuery()->whereKey($accessTokenId)->where('client_id', $app->getKey())->update(['revoked' => true]);
        Passport::refreshToken()->newQuery()->where('access_token_id', $accessTokenId)->update(['revoked' => true]);
    }

    /**
     * Where to send the person after Short HR's sign-out page: an address on the same site as one of the app's
     * registered sign-in return addresses, with the app's state added. Anything else is refused, so the page can never
     * be used to send people to another site.
     */
    public function returnAddress(Client $app, string $address, ?string $state = null): ?string
    {
        $origin = self::originOf($address);
        if ($origin === null || str_contains($address, '#') || ! collect($app->redirect_uris)->contains(fn (string $registered): bool => self::originOf($registered) === $origin)) {
            return null;
        }

        if (blank($state)) {
            return $address;
        }

        return $address.(str_contains($address, '?') ? '&' : '?').http_build_query(['state' => $state]);
    }

    private function accessTokenIdFromRefreshToken(Client $app, string $token): ?string
    {
        try {
            $payload = json_decode($this->decrypt($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (! is_array($payload) || ($payload['client_id'] ?? null) !== $app->getKey() || ! is_string($payload['access_token_id'] ?? null)) {
            return null;
        }

        return $payload['access_token_id'];
    }

    private function accessTokenIdOf(Client $app, string $token): ?string
    {
        $request = Psr17FactoryDiscovery::findServerRequestFactory()
            ->createServerRequest('POST', '/')
            ->withHeader('Authorization', 'Bearer '.$token);

        try {
            $validated = $this->resourceServer->validateAuthenticatedRequest($request);
        } catch (OAuthServerException) {
            return null;
        }

        return $validated->getAttribute('oauth_client_id') === $app->getKey() ? $validated->getAttribute('oauth_access_token_id') : null;
    }

    private static function originOf(string $address): ?string
    {
        $parts = parse_url($address);
        if ($parts === false || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || blank($parts['host'] ?? null) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return strtolower($parts['scheme'].'://'.$parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
