<?php

use App\Payroll\Rules\Pakistan2025;
use App\Payroll\Rules\Pakistan2026;
use App\Payroll\Rules\UnitedKingdom2025;
use App\Payroll\Rules\UnitedKingdom2026;
use App\Payroll\Rules\UnitedStates2025;
use App\Payroll\Rules\UnitedStates2026;
use App\Payroll\Rules\UnitedStates2027;

/*
|--------------------------------------------------------------------------
| Country payroll rule versions
|--------------------------------------------------------------------------
|
| Which rules apply to a pay period, by the period's end date. A run uses the
| version in force for its period and stores the version name once approved.
| A period with no version here cannot be calculated for that country.
|
| Every version ends on the last day of its tax year. Do not leave 'to' empty:
| a later period must be blocked until that year's figures are added, never
| calculated with last year's rates.
|
| The figures inside each rule class are demo values based on published rates.
| They must be checked by payroll specialists before real use.
|
*/

return [
    'versions' => [
        // Tax year 1 July to 30 June.
        'PK' => [
            ['class' => Pakistan2025::class, 'from' => '2025-07-01', 'to' => '2026-06-30'],
            ['class' => Pakistan2026::class, 'from' => '2026-07-01', 'to' => '2027-06-30'],
        ],
        // Tax year 6 April to 5 April.
        'GB' => [
            ['class' => UnitedKingdom2025::class, 'from' => '2025-04-06', 'to' => '2026-04-05'],
            ['class' => UnitedKingdom2026::class, 'from' => '2026-04-06', 'to' => '2027-04-05'],
        ],
        // Calendar year.
        'US' => [
            ['class' => UnitedStates2025::class, 'from' => '2025-01-01', 'to' => '2025-12-31'],
            ['class' => UnitedStates2026::class, 'from' => '2026-01-01', 'to' => '2026-12-31'],
            ['class' => UnitedStates2027::class, 'from' => '2027-01-01', 'to' => '2027-12-31'],
        ],
    ],
];
