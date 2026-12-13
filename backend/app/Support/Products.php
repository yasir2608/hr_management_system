<?php

namespace App\Support;

/**
 * The Short products a company can subscribe to. Each one is subscribed, changed and dropped on its own.
 */
final class Products
{
    public const HR = 'hr';

    public const TICKETS = 'tickets';

    public const MESSAGES = 'messages';

    /** key => display name */
    public const ALL = [
        self::HR => 'Short HR',
        self::TICKETS => 'Short Ticketing',
        self::MESSAGES => 'Short Messaging',
    ];

    /** Products where each person is given access (every member uses Short HR). */
    public const PER_PERSON = [self::TICKETS, self::MESSAGES];

    /** Products customers can take today. Short Messaging is planned but not built yet. */
    public const OFFERED = [self::HR, self::TICKETS];

    /**
     * Where a product that is its own app lives (the product switcher links there). Null for Short HR, which is this
     * app, and for a product whose address is not set.
     */
    public static function appUrl(string $product): ?string
    {
        $url = match ($product) {
            self::TICKETS => config('app.tickets_url'),
            default => null,
        };

        return filled($url) ? (string) $url : null;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }
}
