<?php

namespace App\Http\Middleware;

use App\Support\Products;
use App\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits a company route to companies that may use the product (`product:hr`). Runs after `company`, which sets
 * the current company. See Company::canUse for who may use what.
 */
class RequireProduct
{
    public const CODE = 'PRODUCT_NOT_SUBSCRIBED';

    public function __construct(private readonly CurrentCompany $currentCompany) {}

    public function handle(Request $request, Closure $next, string $product): Response
    {
        if (! $this->currentCompany->require()->canUse($product)) {
            $name = Products::ALL[$product];

            return response()->json([
                'message' => "This company does not have {$name}. Contact your company owner or Short Teams support.",
                'code' => self::CODE,
                'product' => $product,
            ], 403);
        }

        return $next($request);
    }
}
