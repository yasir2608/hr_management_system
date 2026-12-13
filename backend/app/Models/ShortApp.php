<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Passport\Client;

/**
 * Another Short app registered with Short HR (Short Ticketing, later Short Messaging): Passport's OAuth client plus the
 * product it is and where it receives change notices. Registered with `php artisan platform:register-app`.
 *
 * @property ?string $product
 * @property ?string $notice_url
 * @property ?string $notice_secret
 */
class ShortApp extends Client
{
    protected $hidden = ['secret', 'notice_secret'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['notice_secret' => 'encrypted'];
    }

    /**
     * Active apps of the product that asked for change notices.
     */
    #[Scope]
    protected function receivingNotices(Builder $query, ?string $product = null): void
    {
        $query->where('revoked', false)->whereNotNull('notice_url')->whereNotNull('product')
            ->when($product !== null, fn (Builder $query) => $query->where('product', $product));
    }
}
