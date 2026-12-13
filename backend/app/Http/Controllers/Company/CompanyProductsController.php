<?php

namespace App\Http\Controllers\Company;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\CompanySubscription;
use App\Models\CompanyUser;
use App\Models\PlatformActivity;
use App\Models\ProductAccess;
use App\Models\ProductRequest;
use App\Support\Activity;
use App\Support\Products;
use App\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The company's Short products, as its administrators see them: one line per product with its agreement and state,
 * and requests to add or drop a product. While billing is manual, a request goes to Short Teams operations, who record
 * or end the agreement in the staff console. Internal notes operations keep are never shown here.
 */
class CompanyProductsController extends Controller
{
    public function __construct(private readonly CurrentCompany $currentCompany) {}

    public function index(Access $access): JsonResponse
    {
        $company = $this->currentCompany->require();
        $today = CarbonImmutable::today();

        $agreements = CompanySubscription::query()->where('company_id', $company->id)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $today->toDateString()))
            ->orderBy('starts_on')->get()->groupBy('product');
        $openRequests = ProductRequest::query()->open()->with('requester:id,name')->where('company_id', $company->id)->get()->keyBy('product');
        $people = ProductAccess::query()->active()->where('company_id', $company->id)
            ->whereHas('membership', fn ($query) => $query->where('status', CompanyUser::STATUS_ACTIVE))
            ->selectRaw('product, count(*) as total')->groupBy('product')->pluck('total', 'product');

        $products = collect(Products::OFFERED)->map(function (string $product) use ($company, $agreements, $openRequests, $people, $today): array {
            $list = $agreements->get($product, collect());
            $current = $list->first(fn (CompanySubscription $agreement): bool => ! $agreement->starts_on->gt($today));
            $upcoming = $list->first(fn (CompanySubscription $agreement): bool => $agreement->starts_on->gt($today));
            $inUse = $company->canUse($product, $today);

            return [
                'product' => $product,
                'name' => Products::ALL[$product],
                'in_use' => $inUse,
                // active | trial: an agreement is in force. unbilled: in use while the plan is not recorded yet.
                'state' => match (true) {
                    $current !== null => $current->status === 'trial' ? 'trial' : 'active',
                    $inUse => 'unbilled',
                    $upcoming !== null => 'upcoming',
                    default => 'not_subscribed',
                },
                'current' => $current ? $this->agreement($current, $today) : null,
                'upcoming' => $upcoming ? $this->agreement($upcoming, $today) : null,
                'per_person' => in_array($product, Products::PER_PERSON, true),
                'people_with_access' => in_array($product, Products::PER_PERSON, true) ? (int) ($people[$product] ?? 0) : null,
                'open_request' => $openRequests->get($product)?->summary(),
            ];
        })->values();

        return response()->json([
            'company' => $company->name,
            'products' => $products,
            'can_manage_people' => $access->can('users.manage'),
        ]);
    }

    /**
     * Asks Short Teams to add a product the company does not use, or to drop one it uses. One open request per
     * product at a time.
     */
    public function storeRequest(Request $request, string $product): JsonResponse
    {
        $company = $this->currentCompany->require();
        $data = $request->validate([
            'action' => ['required', Rule::in([ProductRequest::ADD, ProductRequest::DROP])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $name = Products::ALL[$product];

        if (ProductRequest::query()->open()->where('company_id', $company->id)->where('product', $product)->exists()) {
            return $this->refuse("There is already an open request about {$name}. Withdraw it first to ask something else.", 'REQUEST_ALREADY_OPEN');
        }

        $inUse = $company->canUse($product);
        if ($data['action'] === ProductRequest::ADD && $inUse) {
            return $this->refuse("Your company already has {$name}.", 'PRODUCT_ALREADY_IN_USE');
        }
        if ($data['action'] === ProductRequest::DROP && ! $inUse) {
            return $this->refuse("Your company does not have {$name}.", 'PRODUCT_NOT_SUBSCRIBED');
        }

        $productRequest = ProductRequest::query()->create([
            'company_id' => $company->id, 'product' => $product, 'action' => $data['action'], 'note' => $data['note'] ?? null,
            'requested_by' => $request->user()->id,
        ]);
        $verb = $data['action'] === ProductRequest::ADD ? 'add' : 'drop';
        Activity::record("product.{$verb}_requested", "Asked Short Teams to {$verb} {$name}", $productRequest, ['product' => $product]);
        PlatformActivity::record("product.{$verb}_requested", "{$company->name} asked to {$verb} {$name}", $company->id, properties: ['request_id' => $productRequest->id, 'product' => $product]);

        $message = $data['action'] === ProductRequest::ADD
            ? "Your request to add {$name} was sent. Short Teams will contact you to agree a plan."
            : "Your request to drop {$name} was sent. Short Teams will confirm when access ends; your other products are not affected.";

        return response()->json(['message' => $message, 'request' => $productRequest->load('requester:id,name')->summary()], 201);
    }

    public function withdrawRequest(string $requestId): JsonResponse
    {
        $company = $this->currentCompany->require();
        $productRequest = ProductRequest::query()->open()->where('company_id', $company->id)->findOrFail($requestId);

        $productRequest->forceFill(['status' => ProductRequest::WITHDRAWN])->save();
        $name = Products::ALL[$productRequest->product];
        Activity::record('product.request_withdrawn', "Withdrew the request to {$productRequest->action} {$name}", $productRequest, ['product' => $productRequest->product]);
        PlatformActivity::record('product.request_withdrawn', "{$company->name} withdrew its request to {$productRequest->action} {$name}", $company->id, properties: ['request_id' => $productRequest->id]);

        return response()->json(['message' => 'Request withdrawn.']);
    }

    /**
     * An agreement as the company sees it: no internal notes, no record of who entered it.
     *
     * @return array<string, mixed>
     */
    private function agreement(CompanySubscription $subscription, CarbonImmutable $today): array
    {
        return [
            ...$subscription->only(['plan_name', 'price_basis', 'price', 'discount_percent', 'currency', 'billing_period', 'employee_limit']),
            'net_price' => $subscription->netPrice(),
            'state' => $subscription->stateOn($today),
            'starts_on' => $subscription->starts_on->toDateString(),
            'ends_on' => $subscription->ends_on?->toDateString(),
            'next_period_starts' => $subscription->nextPeriodStart($today)?->toDateString(),
        ];
    }

    private function refuse(string $message, string $code): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], 422);
    }
}
