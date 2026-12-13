<?php

namespace App\Console\Commands;

use App\Models\PlatformActivity;
use App\Models\ShortApp;
use App\Support\Products;
use App\Support\ShortAccounts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Passport\Passport;

/**
 * Sets where another Short app receives change notices and gives it a new signing key, shown once. The app checks every
 * notice's signature with this key. Running it again changes the key; --off stops the notices.
 */
#[Signature('platform:app-notices {product : tickets or messages} {url? : Address where the app receives notices} {--off : Stop sending notices to the app}')]
#[Description('Set where a Short app receives change notices (and give it a new signing key)')]
class SetAppNoticeAddress extends Command
{
    public function handle(): int
    {
        $product = (string) $this->argument('product');
        if (! in_array($product, ShortAccounts::APP_PRODUCTS, true)) {
            $this->error('The product must be one of: '.implode(', ', ShortAccounts::APP_PRODUCTS).'.');

            return self::FAILURE;
        }

        /** @var ShortApp|null $app */
        $app = Passport::client()->newQuery()->where('product', $product)->where('revoked', false)->first();
        $name = Products::ALL[$product];
        if ($app === null) {
            $this->error("{$name} is not registered yet. Register it first with platform:register-app.");

            return self::FAILURE;
        }

        if ($this->option('off')) {
            $app->forceFill(['notice_url' => null, 'notice_secret' => null])->save();
            PlatformActivity::record('app.notices_stopped', "Change notices to {$name} stopped", properties: ['client_id' => $app->getKey()]);
            $this->info("Change notices to {$name} are stopped. Notices already waiting are dropped.");

            return self::SUCCESS;
        }

        $url = (string) $this->argument('url');
        $parts = parse_url($url);
        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! is_array($parts) || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true)) {
            $this->error('Give the full http(s) address where the app receives notices, for example https://tickets.shortteams.com/short/notices');

            return self::FAILURE;
        }

        // The Standard Webhooks form, so the app can check signatures with any library for it.
        $secret = 'whsec_'.base64_encode(random_bytes(32));
        $app->forceFill(['notice_url' => $url, 'notice_secret' => $secret])->save();
        PlatformActivity::record('app.notices_set', "Change notices to {$name} go to {$url}", properties: ['client_id' => $app->getKey(), 'url' => $url]);

        $this->info("Change notices to {$name} go to {$url}.");
        $this->line('Signing key: '.$secret);
        $this->warn('Put the signing key in the app\'s settings now. It is not shown again; running this command again gives a new one.');

        return self::SUCCESS;
    }
}
