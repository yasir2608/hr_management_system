<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\BillingPlan;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Employee;
use App\Models\PlatformActivity;
use App\Support\Products;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Manual subscription billing in the staff console: the plans Short Teams offers and each company's agreed plan and
 * billing period over time. Any staff member can view; operations staff record changes. Every change is logged in
 * the platform activity. This is Short Teams' own billing, separate from company payroll and contractor invoices.
 */
class BillingController extends Controller
{
    public function overview(): JsonResponse
    {
        $today = CarbonImmutable::today();
        $current = CompanySubscription::inForce(CompanySubscription::query(), $today)->get()->groupBy('company_id');
        $upcoming = CompanySubscription::query()->where('starts_on', '>', $today->toDateString())->orderBy('starts_on')->get()->groupBy('company_id');
        $employees = Employee::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('current_status', '!=', Employee::STATUS_ENDED)
            ->groupBy('company_id')->selectRaw('company_id, count(*) as total')->pluck('total', 'company_id');

        $companies = Company::query()->orderBy('name')->get(['id', 'name', 'status'])->map(function (Company $company) use ($current, $upcoming, $employees, $today): array {
            $inForce = ($current->get($company->id) ?? collect())->keyBy('product');
            $next = ($upcoming->get($company->id) ?? collect())->groupBy('product')->map->first();

            // One line per product the company has, or will have.
            $products = collect(Products::keys())
                ->filter(fn (string $product): bool => $inForce->has($product) || $next->has($product))
                ->mapWithKeys(fn (string $product): array => [$product => [
                    'current' => $inForce->has($product) ? $this->present($inForce->get($product), $today) : null,
                    'upcoming' => $next->has($product) ? $this->present($next->get($product), $today) : null,
                ]]);

            return [
                'id' => $company->id,
                'name' => $company->name,
                'status' => $company->status,
                'employees' => (int) ($employees[$company->id] ?? 0),
                'products' => (object) $products->all(),
                // The Short HR line, as before products were billed separately.
                'subscription' => $products[Products::HR]['current'] ?? null,
                'upcoming' => $products[Products::HR]['upcoming'] ?? null,
                'has_plan' => $inForce->isNotEmpty(),
                'on_trial' => $inForce->contains(fn (CompanySubscription $subscription): bool => $subscription->status === 'trial'),
            ];
        });

        return response()->json([
            'companies' => $companies,
            'totals' => [
                'companies' => $companies->count(),
                'with_plan' => $companies->where('has_plan', true)->count(),
                'without_plan' => $companies->where('has_plan', false)->count(),
                'on_trial' => $companies->where('on_trial', true)->count(),
            ],
            // Companies with an agreement in force, per product.
            'product_totals' => collect(Products::keys())->mapWithKeys(fn (string $product): array => [
                $product => $companies->filter(fn (array $row): bool => ($row['products']->{$product}['current'] ?? null) !== null)->count(),
            ]),
            'products' => Products::ALL,
            'can_manage' => auth()->user()->canManageBilling(),
        ]);
    }

    public function plans(): JsonResponse
    {
        return response()->json([
            'data' => BillingPlan::query()->withCount(['subscriptions as companies' => fn ($query) => CompanySubscription::inForce($query, CarbonImmutable::today())])
                ->orderByDesc('is_active')->orderBy('name')->get(),
            'bases' => BillingPlan::BASES,
            'periods' => BillingPlan::PERIODS,
            'products' => Products::ALL,
        ]);
    }

    public function storePlan(Request $request): JsonResponse
    {
        $plan = BillingPlan::query()->create($this->validatedPlan($request));
        PlatformActivity::record('billing.plan_created', "Billing plan “{$plan->name}” created", properties: $plan->only(['price_basis', 'price', 'currency', 'billing_period']));

        return response()->json($plan, 201);
    }

    public function updatePlan(Request $request, BillingPlan $plan): JsonResponse
    {
        $plan->fill($this->validatedPlan($request, $plan))->save();
        PlatformActivity::record('billing.plan_updated', "Billing plan “{$plan->name}” updated", properties: ['changes' => $plan->getChanges()]);

        return response()->json($plan);
    }

    public function subscriptions(Company $company): JsonResponse
    {
        $today = CarbonImmutable::today();
        $history = CompanySubscription::query()->with('recorder:id,name')->where('company_id', $company->id)->orderByDesc('starts_on')->get();
        $inForce = CompanySubscription::inForce(CompanySubscription::query()->with('recorder:id,name')->where('company_id', $company->id), $today)->get()->keyBy('product');

        return response()->json([
            'company' => $company->only(['id', 'name', 'status']),
            // The Short HR agreement in force, as before products were billed separately.
            'current' => $inForce->has(Products::HR) ? $this->present($inForce->get(Products::HR), $today) : null,
            // One billing line per product: the agreement in force for each product, or null.
            'current_by_product' => collect(Products::keys())->mapWithKeys(fn (string $product): array => [
                $product => $inForce->has($product) ? $this->present($inForce->get($product), $today) : null,
            ]),
            'products' => Products::ALL,
            'history' => $history->map(fn (CompanySubscription $subscription): array => $this->present($subscription, $today))->values(),
            'plans' => BillingPlan::query()->where('is_active', true)->orderBy('name')->get(),
            'can_manage' => auth()->user()->canManageBilling(),
        ]);
    }

    /**
     * Records a new agreement for the chosen plan's product. Any agreement for the same product still running on the
     * start date ends the day before, so there is one agreement per product at a time and the history is kept.
     * Agreements for other products are left alone.
     */
    public function storeSubscription(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate([
            'billing_plan_id' => ['required', 'ulid', Rule::exists(BillingPlan::class, 'id')->where('is_active', true)],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            // For example the bundle discount for taking more than one Short product.
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'billing_period' => ['nullable', Rule::in(BillingPlan::PERIODS)],
            'employee_limit' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'starts_on' => ['required', 'date'],
            'status' => ['required', Rule::in(CompanySubscription::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['billing_plan_id.exists' => 'Choose an active plan.']);

        $plan = BillingPlan::query()->findOrFail($data['billing_plan_id']);
        $start = CarbonImmutable::parse($data['starts_on']);
        abort_if(CompanySubscription::query()->where('company_id', $company->id)->forProduct($plan->product)->where('starts_on', '>=', $start->toDateString())->exists(), 422,
            'An agreement already starts on or after this date. End or correct it first.');

        $subscription = DB::transaction(function () use ($company, $plan, $data, $start, $request): CompanySubscription {
            $previous = CompanySubscription::query()->where('company_id', $company->id)->forProduct($plan->product)->where('starts_on', '<', $start->toDateString())
                ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $start->toDateString()))->get();
            foreach ($previous as $running) {
                $running->forceFill(['ends_on' => $start->subDay()->toDateString(), 'end_reason' => $running->end_reason ?? 'Replaced by a new agreement'])->save();
            }

            return CompanySubscription::query()->create([
                'company_id' => $company->id, 'product' => $plan->product, 'billing_plan_id' => $plan->id, 'plan_name' => $plan->name, 'price_basis' => $plan->price_basis,
                'price' => $data['price'] ?? $plan->price, 'discount_percent' => ($data['discount_percent'] ?? 0) > 0 ? $data['discount_percent'] : null, 'currency' => $plan->currency, 'billing_period' => $data['billing_period'] ?? $plan->billing_period,
                'employee_limit' => $data['employee_limit'] ?? null, 'starts_on' => $start->toDateString(), 'status' => $data['status'],
                'notes' => $data['notes'] ?? null, 'recorded_by' => $request->user()->id,
            ]);
        });

        PlatformActivity::record('billing.subscription_recorded', "{$company->name}: {$subscription->plan_name} ({$subscription->billing_period}) from {$start->toDateString()}", $company->id, properties: [
            'subscription_id' => $subscription->id, 'product' => $subscription->product, 'plan' => $subscription->plan_name, 'price' => $subscription->price,
            'discount_percent' => $subscription->discount_percent, 'currency' => $subscription->currency,
            'billing_period' => $subscription->billing_period, 'status' => $subscription->status,
        ]);

        return response()->json($this->present($subscription->load('recorder:id,name'), CarbonImmutable::today()), 201);
    }

    public function endSubscription(Request $request, Company $company, CompanySubscription $subscription): JsonResponse
    {
        abort_unless($subscription->company_id === $company->id, 404);
        $data = $request->validate([
            'ends_on' => ['required', 'date', 'after_or_equal:'.$subscription->starts_on->toDateString()],
            'reason' => ['required', 'string', 'max:500'],
        ], ['ends_on.after_or_equal' => 'An agreement cannot end before it starts.']);
        abort_if($subscription->ends_on !== null && $subscription->ends_on->lt(CarbonImmutable::parse($data['ends_on'])), 422, 'This agreement has already ended.');

        $subscription->forceFill(['ends_on' => $data['ends_on'], 'end_reason' => $data['reason']])->save();
        PlatformActivity::record('billing.subscription_ended', "{$company->name}: {$subscription->plan_name} ends on {$data['ends_on']}", $company->id, properties: [
            'subscription_id' => $subscription->id, 'reason' => $data['reason'],
        ]);

        return response()->json($this->present($subscription->load('recorder:id,name'), CarbonImmutable::today()));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(CompanySubscription $subscription, CarbonImmutable $today): array
    {
        return [
            ...$subscription->only(['id', 'product', 'billing_plan_id', 'plan_name', 'price_basis', 'price', 'discount_percent', 'currency', 'billing_period', 'employee_limit', 'status', 'notes', 'end_reason']),
            'net_price' => $subscription->netPrice(),
            'starts_on' => $subscription->starts_on->toDateString(),
            'ends_on' => $subscription->ends_on?->toDateString(),
            'state' => $subscription->stateOn($today),
            'next_period_starts' => $subscription->nextPeriodStart($today)?->toDateString(),
            'recorded_by' => $subscription->recorder?->name,
            'created_at' => $subscription->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedPlan(Request $request, ?BillingPlan $plan = null): array
    {
        $data = $request->validate([
            // Set when the plan is created; a plan's product cannot change afterwards.
            'product' => [$plan === null ? 'sometimes' : 'prohibited', Rule::in(Products::keys())],
            'name' => ['required', 'string', 'max:100', Rule::unique(BillingPlan::class)->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'price_basis' => ['required', Rule::in(BillingPlan::BASES)],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'currency' => ['required', 'string', 'size:3'],
            'billing_period' => ['required', Rule::in(BillingPlan::PERIODS)],
            'is_active' => ['boolean'],
        ], ['name.unique' => 'Another plan already has this name.', 'product.prohibited' => 'A plan’s product cannot be changed.']);

        return [...$data, 'currency' => strtoupper($data['currency'])];
    }
}
