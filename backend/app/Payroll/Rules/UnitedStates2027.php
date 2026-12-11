<?php

namespace App\Payroll\Rules;

use App\Payroll\Calculation\PayContext;
use App\Payroll\Calculation\RulesResult;

/**
 * United States, calendar year 2027.
 *
 * The 2027 standard deduction, federal brackets and Social Security wage base are not loaded yet: the 2026 figures
 * are carried over and every line is flagged so a reviewer checks it before approving. Replace the constants here
 * once the confirmed figures are known. DEMO FIGURES, to be checked by payroll specialists before real use.
 */
class UnitedStates2027 extends UnitedStates2026
{
    public function version(): string
    {
        return 'US-2027';
    }

    public function figures(): array
    {
        return [
            ...parent::figures(),
            ['label' => 'Note', 'value' => 'The 2026 federal figures are used until the confirmed 2027 ones are loaded'],
        ];
    }

    public function calculate(PayContext $context): RulesResult
    {
        $result = parent::calculate($context);
        $result->warnings[] = 'US 2027 tax figures are not confirmed yet; the 2026 brackets, standard deduction and wage bases were used. Check before approving.';

        return $result;
    }
}
