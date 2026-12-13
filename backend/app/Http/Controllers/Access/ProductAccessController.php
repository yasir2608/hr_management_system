<?php

namespace App\Http\Controllers\Access;

use App\Http\Controllers\Controller;
use App\Models\CompanyUser;
use App\Models\ProductAccess;
use App\Support\Activity;
use App\Support\Products;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Which people in the company may use a Short product other than Short HR. Open whichever products the company
 * has, so a company that only takes Ticketing can manage it too. Every change is written to the activity history.
 */
class ProductAccessController extends Controller
{
    public function __construct(private readonly CurrentCompany $currentCompany) {}

    public function index(string $product): JsonResponse
    {
        $company = $this->currentCompany->require();
        $granted = ProductAccess::query()->active()->where('company_id', $company->id)->where('product', $product)
            ->get()->keyBy('company_user_id');

        $people = CompanyUser::query()->with('user:id,name,email')->where('company_id', $company->id)
            ->where('status', '!=', CompanyUser::STATUS_REMOVED)->get()
            ->sortBy(fn (CompanyUser $membership): string => mb_strtolower($membership->user->name))
            ->map(fn (CompanyUser $membership): array => [
                'membership_id' => $membership->id,
                'user_id' => $membership->user_id,
                'name' => $membership->user->name,
                'email' => $membership->user->email,
                'membership_status' => $membership->status,
                'has_access' => $granted->has($membership->id),
                'access_since' => $granted->get($membership->id)?->created_at?->toIso8601String(),
            ])->values();

        return response()->json([
            'product' => $product,
            'name' => Products::ALL[$product],
            'subscribed' => $company->canUse($product),
            'people' => $people,
        ]);
    }

    /**
     * Gives or removes access for several people at once. Giving access needs the company to have the product;
     * removing it is always possible.
     */
    public function update(Request $request, string $product): JsonResponse
    {
        $company = $this->currentCompany->require();
        $data = $request->validate([
            'membership_ids' => ['required', 'array', 'min:1', 'max:500'],
            'membership_ids.*' => ['required', 'string', 'distinct', Rule::exists('company_users', 'id')->where('company_id', $company->id)->whereNot('status', CompanyUser::STATUS_REMOVED)],
            'access' => ['required', 'boolean'],
        ], ['membership_ids.*.exists' => 'Choose people from this company.']);

        $name = Products::ALL[$product];
        if ($data['access'] && ! $company->canUse($product)) {
            return response()->json(['message' => "This company does not have {$name} yet.", 'code' => 'PRODUCT_NOT_SUBSCRIBED'], 422);
        }

        $memberships = CompanyUser::query()->with('user:id,name')->whereKey($data['membership_ids'])->get();
        $active = ProductAccess::query()->active()->where('product', $product)->whereIn('company_user_id', $memberships->modelKeys())->get()->keyBy('company_user_id');
        $changed = 0;

        DB::transaction(function () use ($memberships, $active, $data, $product, $name, $company, $request, &$changed): void {
            foreach ($memberships as $membership) {
                $current = $active->get($membership->id);

                if ($data['access'] && $current === null) {
                    ProductAccess::query()->create([
                        'company_id' => $company->id, 'company_user_id' => $membership->id, 'product' => $product, 'granted_by' => $request->user()->id,
                    ]);
                    Activity::record('product.access_given', "{$name} access given to {$membership->user->name}", $membership, ['product' => $product]);
                    $changed++;
                } elseif (! $data['access'] && $current !== null) {
                    $current->forceFill(['revoked_at' => now(), 'revoked_by' => $request->user()->id])->save();
                    Activity::record('product.access_removed', "{$name} access removed from {$membership->user->name}", $membership, ['product' => $product]);
                    $changed++;
                }
            }
        });

        $message = match (true) {
            $changed === 0 => 'Nothing changed.',
            $data['access'] => "{$changed} ".str('person')->plural($changed)." can now use {$name}.",
            default => "{$changed} ".str('person')->plural($changed)." can no longer use {$name}.",
        };

        return response()->json(['message' => $message, 'changed' => $changed]);
    }
}
