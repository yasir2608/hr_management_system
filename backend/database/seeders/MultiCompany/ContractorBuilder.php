<?php

namespace Database\Seeders\MultiCompany;

use App\Models\Contractor;
use App\Models\ContractorContact;
use App\Models\ContractorContract;
use App\Models\ContractorInvoice;
use App\Support\Activity;
use Illuminate\Support\Carbon;

/**
 * Contractors (people and supplier firms) with contacts, contracts and invoices at every
 * status: draft, received, waiting for review, approved, rejected (with a reason) and paid
 * (with the payment details).
 *
 * An invoice row: [contract index or null, reference, issued, due, amount, status, description, extra].
 */
final class ContractorBuilder
{
    public function build(SeedContext $context): void
    {
        $reviewer = $context->hr();
        $finance = $context->payroll();

        foreach ($context->spec['contractors'] ?? [] as $spec) {
            $owner = isset($spec['owner']) ? $context->userOf($spec['owner']) : null;
            $contractor = Contractor::query()->create([
                'kind' => $spec['kind'], 'name' => $spec['name'], 'legal_name' => $spec['legal_name'] ?? null, 'email' => $spec['email'],
                'phone' => $spec['phone'] ?? null, 'country_code' => $spec['country'], 'address' => $spec['address'] ?? null,
                'owner_user_id' => $owner?->id, 'status' => $spec['status'] ?? 'active', 'custom_fields' => $spec['custom'] ?? null, 'notes' => $spec['notes'] ?? null,
            ]);

            foreach ($spec['contacts'] ?? [] as [$name, $role, $email, $phone, $primary]) {
                ContractorContact::query()->create(['contractor_id' => $contractor->id, 'name' => $name, 'role' => $role, 'email' => $email, 'phone' => $phone, 'is_primary' => $primary]);
            }

            $contracts = [];
            foreach ($spec['contracts'] ?? [] as [$title, $start, $end, $renewal, $notice, $rateType, $amount, $currency, $status, $notes]) {
                $contracts[] = ContractorContract::query()->create([
                    'contractor_id' => $contractor->id, 'title' => $title, 'start_date' => SeedContext::date($start),
                    'end_date' => $end === null ? null : SeedContext::date($end), 'renewal_date' => $renewal === null ? null : SeedContext::date($renewal),
                    'notice_days' => $notice, 'rate_type' => $rateType, 'amount' => $amount, 'currency' => $currency, 'status' => $status, 'notes' => $notes,
                ]);
            }

            foreach ($spec['invoices'] ?? [] as $invoice) {
                [$contractIndex, $reference, $issued, $due, $amount, $status, $description] = $invoice;
                $extra = $invoice[7] ?? [];
                $contract = $contractIndex === null ? null : $contracts[$contractIndex];
                $issuedOn = SeedContext::date($issued);
                $reviewed = in_array($status, ['approved', 'rejected', 'paid'], true);

                $row = ContractorInvoice::query()->create([
                    'contractor_id' => $contractor->id, 'contract_id' => $contract?->id, 'reference' => $reference,
                    'issue_date' => $issuedOn, 'due_date' => SeedContext::date($due), 'currency' => $contract?->currency ?? $spec['currency'],
                    'amount' => $amount, 'description' => $description, 'status' => $status, 'created_by' => $finance->id,
                ]);

                $row->forceFill([
                    'reviewed_by' => $reviewed ? $reviewer->id : null,
                    'reviewed_at' => $reviewed ? Carbon::parse($issuedOn)->addDays(3)->setTime(11, 0) : null,
                    'review_reason' => $extra['reason'] ?? null,
                    'paid_on' => $status === 'paid' ? SeedContext::date($extra['paid'][0]) : null,
                    'payment_reference' => $status === 'paid' ? $extra['paid'][1] : null,
                    'payment_method' => $status === 'paid' ? $extra['paid'][2] : null,
                    'payment_recorded_by' => $status === 'paid' ? $finance->id : null,
                    'created_at' => Carbon::parse($issuedOn)->addDay()->setTime(9, 30),
                ])->saveQuietly();

                SeedContext::actingAs($finance, fn () => Activity::record('contractor.invoice_recorded', "Invoice {$reference} from {$contractor->name} recorded", $row));
            }
        }
    }
}
