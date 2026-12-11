<?php

namespace App\Payroll\Rules;

use App\Payroll\Calculation\PayContext;
use App\Payroll\Calculation\RulesResult;

/**
 * Pakistan, tax year 2026-27 (1 July 2026 to 30 June 2027).
 *
 * The 2026-27 slabs, minimum wage and contribution rates are not loaded yet: the 2025-26 figures are carried over
 * and every line is flagged so a reviewer checks it before approving. Replace the constants here once the confirmed
 * figures are known. DEMO FIGURES, to be checked by payroll specialists before real use.
 */
class Pakistan2026 extends Pakistan2025
{
    public function version(): string
    {
        return 'PK-2026-27';
    }

    public function figures(): array
    {
        return [
            ...parent::figures(),
            ['label' => 'Note', 'value' => 'The 2025-26 slabs and rates are used until the confirmed 2026-27 figures are loaded'],
        ];
    }

    public function calculate(PayContext $context): RulesResult
    {
        $result = parent::calculate($context);
        $result->warnings[] = 'Pakistan 2026-27 tax figures are not confirmed yet; the 2025-26 slabs and rates were used. Check before approving.';

        return $result;
    }
}
