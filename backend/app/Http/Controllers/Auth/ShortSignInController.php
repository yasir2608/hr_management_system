<?php

namespace App\Http\Controllers\Auth;

use App\Auth\ShortAppTokens;
use App\Http\Controllers\Controller;
use App\Models\CompanyUser;
use App\Models\ProductAccess;
use App\Models\User;
use App\Support\ShortAccounts;
use Http\Discovery\Psr17FactoryDiscovery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Passport\Bridge\User as PassportUser;
use Laravel\Passport\Client;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;

/**
 * "Sign in with Short": Short HR signs people in for the other Short apps (Short Ticketing first), using the OAuth 2
 * authorization code flow with PKCE.
 *
 * 1. The app sends the person to Short HR's /oauth/authorize page. If they are not signed in, Short HR's own sign-in
 *    runs first, with its two-step sign-in and company single sign-on rules.
 * 2. That page calls authorize() with the person's Short HR session. Short HR checks the app and its return address,
 *    then hands back the app's address with a one-time code. Every app in oauth_clients is a Short app created by
 *    Short Teams, so there is no consent screen.
 * 3. The app's server exchanges the code (with its PKCE verifier and secret) at /api/oauth/token.
 * 4. The app reads who signed in from userInfo() with the access token.
 * 5. When the person signs out of the app, the app's server revokes its tokens (revoke()) and sends the browser to
 *    Short HR's /oauth/sign-out page, which ends the Short HR sign-in and returns to the app (signOutReturn()).
 */
class ShortSignInController extends Controller
{
    public function authorize(Request $request, AuthorizationServer $server): JsonResponse
    {
        $data = $request->validate([
            'response_type' => ['required', 'string'],
            'client_id' => ['required', 'string', 'max:100'],
            'redirect_uri' => ['required', 'string', 'max:2000'],
            'state' => ['nullable', 'string', 'max:500'],
            'scope' => ['nullable', 'string', 'max:500'],
            'code_challenge' => ['required', 'string', 'max:128'],
            'code_challenge_method' => ['required', 'in:S256'],
        ]);

        /** @var User $user */
        $user = $request->user();
        if ($user->platform_role !== null) {
            return response()->json(['message' => 'Short Teams staff accounts cannot sign in to Short apps.', 'code' => 'USE_STAFF_CONSOLE'], 403);
        }

        $psrRequest = Psr17FactoryDiscovery::findServerRequestFactory()->createServerRequest('GET', '/oauth/authorize')->withQueryParams(array_filter($data, fn ($value) => $value !== null));

        try {
            // Checks the app, that the return address is one registered for it, the scopes and the PKCE challenge.
            $authRequest = $server->validateAuthorizationRequest($psrRequest);
            $authRequest->setUser(new PassportUser($user->getAuthIdentifier()));
            $authRequest->setAuthorizationApproved(true);
            $response = $server->completeAuthorizationRequest($authRequest, Psr17FactoryDiscovery::findResponseFactory()->createResponse());
        } catch (OAuthServerException $exception) {
            // Never send the person to an address that was not checked: errors are shown on the Short HR page.
            return response()->json([
                'message' => $exception->getHint() ?: $exception->getMessage(),
                'code' => 'OAUTH_'.strtoupper($exception->getErrorType()),
            ], 400);
        }

        return response()->json([
            'redirect_to' => $response->getHeaderLine('Location'),
            'app' => Client::query()->whereKey($data['client_id'])->value('name'),
        ]);
    }

    /**
     * OAuth 2 token revocation (RFC 7009), called by the app's server when the person signs out there. The app
     * authenticates with its id and secret (form fields or HTTP Basic) and sends its refresh token (or access token).
     */
    public function revoke(Request $request, ShortAppTokens $tokens): JsonResponse
    {
        $clientId = $request->getUser() !== null ? urldecode($request->getUser()) : $request->input('client_id');
        $secret = $request->getPassword() !== null ? urldecode($request->getPassword()) : $request->input('client_secret');

        $app = $tokens->authenticatedApp(is_string($clientId) ? $clientId : null, is_string($secret) ? $secret : null);
        if ($app === null) {
            return response()->json(['error' => 'invalid_client', 'error_description' => 'Client authentication failed.', 'message' => 'Client authentication failed.'], 401);
        }

        $token = $request->input('token');
        if (! is_string($token) || $token === '') {
            return response()->json(['error' => 'invalid_request', 'error_description' => 'The token to revoke is missing.', 'message' => 'The token to revoke is missing.'], 400);
        }

        $hint = $request->input('token_type_hint');
        $tokens->revoke($app, $token, is_string($hint) ? $hint : null);

        return response()->json([]);
    }

    /**
     * For Short HR's sign-out page: where to send the person once they are signed out. Only an address on the app's
     * own site is accepted; otherwise the page asks the person instead of signing them out.
     */
    public function signOutReturn(Request $request, ShortAppTokens $tokens): JsonResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:100'],
            'post_logout_redirect_uri' => ['required', 'string', 'max:2000'],
            'state' => ['nullable', 'string', 'max:500'],
        ]);

        $app = $tokens->activeApp($data['client_id']);
        $address = $app === null ? null : $tokens->returnAddress($app, $data['post_logout_redirect_uri'], $data['state'] ?? null);
        if ($address === null) {
            return response()->json(['message' => 'This app or its return address is not registered with Short.', 'code' => 'UNKNOWN_SIGN_OUT_RETURN'], 400);
        }

        return response()->json(['redirect_to' => $address, 'app' => $app->name]);
    }

    /**
     * Who signed in, for the app holding the access token: OpenID Connect style claims, plus the companies where the
     * person may use the app's product (active membership, active company that has the product, access given).
     */
    public function userInfo(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Client $app */
        $app = $request->attributes->get('short_app');
        $product = $app->product;
        if (! in_array($product, ShortAccounts::APP_PRODUCTS, true)) {
            $product = null;
        }

        $withAccess = $product === null ? collect() : ProductAccess::query()->active()->where('product', $product)->pluck('company_user_id');
        $companies = CompanyUser::query()->with('company')
            ->where('user_id', $user->id)->where('status', CompanyUser::STATUS_ACTIVE)->whereIn('id', $withAccess)->get()
            ->filter(fn (CompanyUser $membership): bool => $membership->company->isActive() && $membership->company->canUse($product))
            ->sortBy(fn (CompanyUser $membership): string => $membership->company->name)
            ->map(fn (CompanyUser $membership): array => [
                'id' => $membership->company->id,
                'name' => $membership->company->name,
                'country_code' => $membership->company->country_code,
            ])->values();

        return response()->json([
            'sub' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
            'companies' => $companies,
        ]);
    }
}
