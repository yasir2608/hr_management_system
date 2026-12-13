<?php

namespace App\Http\Controllers\Company;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\CompanyPayrollCountry;
use App\Models\CompanyUser;
use App\Support\Products;
use App\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CurrentCompanyController extends Controller
{
    /**
     * Confirms the chosen company can be entered and returns its basics plus what the
     * user may do there. The `company` middleware has already checked the membership.
     */
    public function show(Request $request, CurrentCompany $currentCompany, Access $access): JsonResponse
    {
        $company = $currentCompany->require();
        // None for Short Teams support access: staff are not members.
        $membership = CompanyUser::query()->where('company_id', $company->id)->where('user_id', $request->user()->id)->first();

        return response()->json([
            'id' => $company->id,
            'name' => $company->name,
            'legal_name' => $company->legal_name,
            'country_code' => $company->country_code,
            // Decides which payroll setup and reports the app offers.
            'payroll_countries' => CompanyPayrollCountry::codes(),
            // The Short products the company may use; HR pages are open only when it includes hr.
            'products' => $company->productsInUse(),
            // The other Short apps this person may open for the company, for the product switcher.
            'apps' => collect(Products::PER_PERSON)
                ->filter(fn (string $product): bool => Products::appUrl($product) !== null && $membership?->setRelation('company', $company)->mayUse($product) === true)
                ->map(fn (string $product): array => ['product' => $product, 'name' => Products::ALL[$product], 'url' => Products::appUrl($product)])
                ->values(),
            'roles' => $access->roleKeys(),
            'permissions' => $access->permissions()->values(),
        ]);
    }
}
