<?php

namespace Database\Seeders\MultiCompany;

use App\Approvals\ApprovalEngine;
use App\Models\ApprovalRequest;
use App\Models\ApprovalStep;
use App\Models\User;
use RuntimeException;

/**
 * Takes a submitted approval request to the outcome a company definition asks for, by having
 * the real approvers decide through the ApprovalEngine (so steps, events, notifications and
 * the subject's status all follow the app's rules).
 *
 * Outcomes:
 * - pending: left with the first approver
 * - approved: every step approves
 * - declined: the first approver declines
 * - info: the first approver asks a question
 * - info_answered: asked, answered, and back with the approver
 * - step1: the first step approves, the next waits (e.g. manager approved, HR to decide)
 * - reassigned: the first step is handed to someone else and waits
 * - cancelled: the requester withdraws it
 */
final class ApprovalOutcomes
{
    public const DECLINE_REASONS = [
        'Two others in the team are already away that week. Could you move it by a week?',
        'This clashes with the year-end close. Please pick dates after the 10th.',
        'We need cover on the floor that day; let us talk about another date.',
    ];

    public function __construct(private readonly ApprovalEngine $engine) {}

    public function settle(SeedContext $context, ApprovalRequest $request, string $outcome, ?string $comment = null): void
    {
        $request->load('steps');
        $requester = User::query()->findOrFail($request->requested_by);

        switch ($outcome) {
            case 'pending':
                return;
            case 'approved':
                while ($request->isOpen()) {
                    $request = $this->decide($context, $request, ApprovalEngine::DECISION_APPROVE, $comment);
                }

                return;
            case 'step1':
                $this->decide($context, $request, ApprovalEngine::DECISION_APPROVE, $comment);

                return;
            case 'declined':
                $this->decide($context, $request, ApprovalEngine::DECISION_DECLINE, $comment ?? self::DECLINE_REASONS[SeedContext::pick($request->id, 3)]);

                return;
            case 'info':
            case 'info_answered':
                $request = $this->decide($context, $request, ApprovalEngine::DECISION_REQUEST_INFO, $comment ?? 'Could you add a little more detail before I decide?');
                if ($outcome === 'info_answered') {
                    SeedContext::actingAs($requester, fn () => $this->engine->provideInfo($request, $requester, 'Added the details: I have arranged cover with my teammate.'));
                }

                return;
            case 'reassigned':
                $step = $request->currentStep();
                $to = $context->holderOf('hr_admin', [$requester->id, $step?->approver_user_id]) ?? $context->holderOf('owner', [$requester->id, $step?->approver_user_id]);
                $by = $context->holderOf('owner', [$requester->id]) ?? throw new RuntimeException('No one to reassign the request.');
                SeedContext::actingAs($by, fn () => $this->engine->reassign($request, $by, $to, 'Covering while the usual approver is on leave.'));

                return;
            case 'cancelled':
                SeedContext::actingAs($requester, fn () => $this->engine->cancel($request, $requester, 'Plans changed, no longer needed.'));

                return;
            default:
                throw new RuntimeException("Unknown approval outcome {$outcome}.");
        }
    }

    private function decide(SeedContext $context, ApprovalRequest $request, string $decision, ?string $comment): ApprovalRequest
    {
        $step = $request->load('steps')->currentStep() ?? throw new RuntimeException("Request {$request->title} has no open step.");
        $decider = $this->decider($context, $request, $step);

        return SeedContext::actingAs($decider, fn () => $this->engine->decide($request, $decider, $decision, $comment));
    }

    private function decider(SeedContext $context, ApprovalRequest $request, ApprovalStep $step): User
    {
        if ($step->approver_user_id !== null) {
            return User::query()->findOrFail($step->approver_user_id);
        }

        return $context->holderOf((string) $step->approver_role, [$request->requested_by])
            ?? throw new RuntimeException("{$context->company->name}: nobody but the requester holds {$step->approver_role} to decide “{$request->title}”.");
    }
}
