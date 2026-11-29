<?php

namespace Database\Seeders;

use App\Access\PermissionCatalogue;
use App\Models\Company;
use App\Tenancy\CurrentCompany;
use Database\Seeders\MultiCompany\AttendanceBuilder;
use Database\Seeders\MultiCompany\Companies;
use Database\Seeders\MultiCompany\ContractorBuilder;
use Database\Seeders\MultiCompany\ExtrasBuilder;
use Database\Seeders\MultiCompany\LeaveBuilder;
use Database\Seeders\MultiCompany\PayrollBuilder;
use Database\Seeders\MultiCompany\PeopleBuilder;
use Database\Seeders\MultiCompany\SeedContext;
use Database\Seeders\MultiCompany\ShiftBuilder;
use Database\Seeders\MultiCompany\WorkspaceBuilder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Ten demo companies with connected, realistic data for trying every feature by hand
 * (see each class in MultiCompany/Companies for what it covers). Every login uses the
 * password "password". Dates are relative to the day it runs.
 *
 * Run on its own: php artisan db:seed --class=MultiCompanySeeder
 * Companies that already exist (by name) are skipped, so it is safe to run again.
 */
class MultiCompanySeeder extends Seeder
{
    /** @var list<class-string> */
    public const COMPANIES = [
        Companies\IndusLoomTextiles::class,
        Companies\CrescentCareClinics::class,
        Companies\HarborPineSoftware::class,
        Companies\ThamesLedgerAccountants::class,
        Companies\DesertBloomHospitality::class,
        Companies\MargallaDigital::class,
        Companies\NorthfieldLogistics::class,
        Companies\BrambleOakRetail::class,
        Companies\MeridianBridgeConsulting::class,
        Companies\SproutEarlyLearning::class,
    ];

    public function run(): void
    {
        $this->seedCompanies(self::COMPANIES);
    }

    /**
     * @param  list<class-string>  $classes
     */
    public function seedCompanies(array $classes): void
    {
        PermissionCatalogue::sync();

        // Seeding sends hundreds of notification emails; keep them out of the mail log.
        $mailer = config('mail.default');
        config(['mail.default' => 'array']);

        try {
            foreach ($classes as $class) {
                $spec = $class::definition();

                if (Company::query()->where('name', $spec['name'])->exists()) {
                    $this->command?->warn("Skipped {$spec['name']}: it already exists.");

                    continue;
                }

                DB::transaction(fn () => $this->seed($spec));
                $this->command?->info("Seeded {$spec['name']}.");
            }
        } finally {
            config(['mail.default' => $mailer]);
        }
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function seed(array $spec): void
    {
        $context = app(WorkspaceBuilder::class)->build($spec);

        app(CurrentCompany::class)->runAs($context->company, function () use ($context): void {
            app(PeopleBuilder::class)->build($context);
            app(ShiftBuilder::class)->schedules($context);
            app(LeaveBuilder::class)->build($context);
            app(AttendanceBuilder::class)->build($context);
            app(ShiftBuilder::class)->requests($context);
            app(ContractorBuilder::class)->build($context);
            app(PayrollBuilder::class)->build($context);
            app(ExtrasBuilder::class)->build($context);
        });

        SeedContext::actingAs(null, fn () => null);
    }
}
