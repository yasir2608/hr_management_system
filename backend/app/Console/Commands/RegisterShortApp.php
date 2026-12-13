<?php

namespace App\Console\Commands;

use App\Models\PlatformActivity;
use App\Support\Products;
use App\Support\ShortAccounts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;

/**
 * Registers another Short app (Short Ticketing, later Short Messaging) with Short HR. The app can then sign people in
 * ("Sign in with Short") and, with its own id and secret, read its customer companies through the accounts API. The
 * secret is shown once; Short HR keeps only a hash of it.
 */
#[Signature('platform:register-app {product : tickets or messages} {--redirect_uri=* : Address where the app receives sign-ins (repeat for more than one)} {--replace : Revoke the app\'s current registration and its tokens first}')]
#[Description('Register a Short app (such as Short Ticketing) for Sign in with Short and the accounts API')]
class RegisterShortApp extends Command
{
    public function handle(): int
    {
        $product = (string) $this->argument('product');
        if (! in_array($product, ShortAccounts::APP_PRODUCTS, true)) {
            $this->error('The product must be one of: '.implode(', ', ShortAccounts::APP_PRODUCTS).'.');

            return self::FAILURE;
        }

        $addresses = array_values(array_filter((array) $this->option('redirect_uri')));
        if ($addresses === []) {
            $this->error('Give the address where the app receives sign-ins, for example --redirect_uri=https://tickets.shortteams.com/auth/callback');

            return self::FAILURE;
        }
        foreach ($addresses as $address) {
            if (! self::isValidAddress($address)) {
                $this->error("Not a valid sign-in address: {$address}. Use a full http(s) address without a # part.");

                return self::FAILURE;
            }
        }

        $name = Products::ALL[$product];
        $current = Passport::client()->newQuery()->where('product', $product)->where('revoked', false)->get();
        if ($current->isNotEmpty() && ! $this->option('replace')) {
            $this->error("{$name} is already registered (client {$current->first()->getKey()}). Run again with --replace to revoke it and register a new one.");

            return self::FAILURE;
        }
        $current->each(fn (Client $app) => self::revoke($app));

        /** @var Client $app */
        $app = Passport::client()->newQuery()->forceCreate([
            'name' => $name,
            'product' => $product,
            'secret' => Str::random(40),
            'redirect_uris' => $addresses,
            'grant_types' => ['authorization_code', 'refresh_token', 'client_credentials'],
            'revoked' => false,
        ]);

        PlatformActivity::record('app.registered', "{$name} registered for Sign in with Short".($current->isNotEmpty() ? ', replacing its earlier registration' : ''), properties: [
            'client_id' => $app->getKey(),
            'redirect_uris' => $addresses,
            'replaced' => $current->modelKeys(),
        ]);

        $this->info("{$name} is registered.");
        $this->line('Client ID:     '.$app->getKey());
        $this->line('Client secret: '.$app->plainSecret);
        $this->warn('Put the secret in the app\'s settings now. It is not shown again.');
        $this->line("To send it change notices, run: php artisan platform:app-notices {$product} <address>");

        return self::SUCCESS;
    }

    /**
     * Ends an earlier registration and every sign-in made through it.
     */
    private static function revoke(Client $app): void
    {
        $app->forceFill(['revoked' => true])->save();

        $tokens = Passport::token()->newQuery()->where('client_id', $app->getKey());
        Passport::refreshToken()->newQuery()->whereIn('access_token_id', (clone $tokens)->select('id'))->update(['revoked' => true]);
        $tokens->update(['revoked' => true]);
        Passport::authCode()->newQuery()->where('client_id', $app->getKey())->update(['revoked' => true]);
    }

    private static function isValidAddress(string $address): bool
    {
        $parts = parse_url($address);

        return filter_var($address, FILTER_VALIDATE_URL) !== false
            && is_array($parts)
            && in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            && ! isset($parts['fragment']);
    }
}
