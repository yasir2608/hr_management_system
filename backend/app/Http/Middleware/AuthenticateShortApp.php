<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\ClientRepository;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accepts an access token that another Short app (Short Ticketing) received through "Sign in with Short", and signs the
 * request in as that person. Separate from the Short HR session tokens (Sanctum): those never work here and these
 * tokens never open Short HR pages. A disabled account is refused even while its token is still valid.
 */
class AuthenticateShortApp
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
            return $this->refuse('The access token is missing, expired or revoked.', 'INVALID_TOKEN');
        }

        // An app's own token (client credentials) names the app as its subject and is not a person's sign-in.
        $clientId = $validated->getAttribute('oauth_client_id');
        $app = $this->clients->findActive($clientId);
        if ($app === null || $validated->getAttribute('oauth_user_id') === $clientId) {
            return $this->refuse('The access token is missing, expired or revoked.', 'INVALID_TOKEN');
        }

        $user = User::query()->find($validated->getAttribute('oauth_user_id'));
        if ($user === null || ! $user->isActive() || $user->platform_role !== null) {
            return $this->refuse('This account cannot use Short apps.', 'ACCOUNT_DISABLED');
        }

        $request->setUserResolver(fn (): User => $user);
        $request->attributes->set('short_app', $app);
        $request->attributes->set('oauth_scopes', $validated->getAttribute('oauth_scopes'));

        return $next($request);
    }

    private function refuse(string $message, string $code): Response
    {
        return response()->json(['message' => $message, 'code' => $code], 401, ['WWW-Authenticate' => 'Bearer']);
    }
}
