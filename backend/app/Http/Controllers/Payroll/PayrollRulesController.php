<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\CompanyPayrollCountry;
use App\Payroll\Calculation\RulesRegistry;
use Illuminate\Http\JsonResponse;

/**
 * Which country tax rule versions exist, the dates each covers and their main figures.
 */
class PayrollRulesController extends Controller
{
    public function __invoke(RulesRegistry $registry): JsonResponse
    {
        $countries = CompanyPayrollCountry::codes();
        $allVersions = $registry->versions();

        return response()->json([
            'countries' => collect($countries)->map(function (string $code) use ($allVersions): array {
                $versions = array_values(array_filter($allVersions, fn (array $version): bool => $version['country'] === $code));
                $endDates = array_column($versions, 'to');

                return [
                    'code' => $code,
                    'name' => config("countries.{$code}.name"),
                    'versions' => $versions,
                    'covers_today' => in_array('current', array_column($versions, 'status'), true),
                    // The last day any version covers; null when there are none or one is open-ended.
                    'covered_until' => $endDates === [] || in_array(null, $endDates, true) ? null : max($endDates),
                ];
            })->values(),
            'note' => 'A pay period uses the rule version in force on its last day; a period no version covers is blocked, never calculated with another year’s rates. Calculated and approved runs keep the version they used. Figures are demo values based on published rates and must be checked by payroll specialists before real use.',
        ]);
    }
}
