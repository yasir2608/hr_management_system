<?php

namespace App\Http\Middleware;

use App\Support\ShortAccounts;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\ClientRepository;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;

/**
 * For the accounts API: accepts only an app's own access token (OAuth 2 client credentials, requested by the app's
 * server with its id and secret), never a token for a signed-in person. The app must be registered for a Short product,
 * which decides what it may read.
 */
class AuthenticateShortAppServer
{
    public function __construct(
        private readonly ResourceServer $server,
        private readonly ClientRepository $clients,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $validated = $this->server->validateAuthenticatedRequest((new PsrHttpFactory)->createRequest($request));
        } catch (OAuthServerException) {
            return $this->refuse('The access token is missing, expired or revoked.', 'INVALID_TOKEN', 401);
        }

        // An app's own token names the app as its subject; a person's sign-in token names the person.
        $clientId = $validated->getAttribute('oauth_client_id');
        if ($validated->getAttribute('oauth_user_id') !== $clientId) {
            return $this->refuse('Use the app\'s own token (client credentials), not a person\'s sign-in token.', 'APP_TOKEN_REQUIRED', 403);
        }

        $app = $this->clients->findActive($clientId);
        if ($app === null) {
            return $this->refuse('The access token is missing, expired or revoked.', 'INVALID_TOKEN', 401);
        }
        if (! in_array($app->product, ShortAccounts::APP_PRODUCTS, true)) {
            return $this->refuse('This app is not registered for a Short product.', 'APP_NOT_REGISTERED', 403);
        }

        $request->attributes->set('short_app', $app);

        return $next($request);
    }

    private function refuse(string $message, string $code, int $status): Response
    {
        return response()->json(['message' => $message, 'code' => $code], $status, $status === 401 ? ['WWW-Authenticate' => 'Bearer'] : []);
    }
}
