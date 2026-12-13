<?php

namespace App\Http\Controllers\ShortApps;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Support\Products;
use App\Support\ShortAccounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Laravel\Passport\Client;

/**
 * The accounts API for other Short apps, called app to app (not for a person) with the app's own token. An app reads
 * only the companies that have its product (ShortAccounts::customersOf) and, in them, only the people given access to
 * its product. Any other company is refused.
 */
class AccountsController extends Controller
{
    private const MAX_PER_PAGE = 500;

    public function __construct(private readonly ShortAccounts $accounts) {}

    /**
     * Every company that has the app's product, for the app's regular full check.
     */
    public function companies(Request $request): JsonResponse
    {
        $product = $this->product($request);
        $page = ShortAccounts::customersOf($product)->orderBy('id')->paginate($this->perPage($request, 100));

        return $this->page($page, fn (Company $company): array => $this->accounts->company($company, $product));
    }

    /**
     * One company: its details and where it stands with the app's product.
     */
    public function company(Request $request, Company $company): JsonResponse
    {
        $product = $this->product($request);
        if (! ShortAccounts::isCustomer($company, $product)) {
            return $this->refuse($product);
        }

        return response()->json(['data' => $this->accounts->company($company, $product)]);
    }

    /**
     * The company's people who were given access to the app's product.
     */
    public function people(Request $request, Company $company): JsonResponse
    {
        $product = $this->product($request);
        if (! ShortAccounts::isCustomer($company, $product)) {
            return $this->refuse($product);
        }

        $owners = $this->accounts->ownerMembershipIds($company);
        $page = ShortAccounts::peopleWithAccess($company, $product)->orderBy('id')->paginate($this->perPage($request, 200));

        return $this->page($page, fn (CompanyUser $membership): array => ShortAccounts::person($membership, $owners));
    }

    private function product(Request $request): string
    {
        /** @var Client $app */
        $app = $request->attributes->get('short_app');

        return $app->product;
    }

    private function perPage(Request $request, int $default): int
    {
        return max(1, min(self::MAX_PER_PAGE, (int) $request->query('per_page', (string) $default)));
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     */
    private function page(LengthAwarePaginator $page, callable $present): JsonResponse
    {
        return response()->json([
            'data' => collect($page->items())->map($present)->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    private function refuse(string $product): JsonResponse
    {
        return response()->json([
            'message' => 'This company does not have '.Products::ALL[$product].'.',
            'code' => 'PRODUCT_NOT_SUBSCRIBED',
        ], 403);
    }
}
