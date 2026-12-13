<?php

namespace App\Support;

use App\Models\AppNotice;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\CompanyUser;
use App\Models\ProductAccess;
use App\Models\ShortApp;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Change notices (webhooks) for other Short apps, so Short Ticketing keeps its copy of people and companies in step.
 *
 * Model events call in here when something an app cares about changes. The kind of notice is decided at that moment,
 * but the notice is written once the change is saved for good (after the database transaction), so its payload shows
 * the finished state and nothing is announced for a change that was rolled back. apps:send-notices then delivers it.
 * A problem writing a notice is logged and never blocks the HR change itself; the apps' nightly full sync catches up.
 *
 * Person notices go to the apps of each product the person has access to; the person object is the accounts API's.
 */
class AppNotices
{
    public const PERSON_ADDED = 'person.added';

    public const PERSON_UPDATED = 'person.updated';

    public const PERSON_SUSPENDED = 'person.suspended';

    public const PERSON_RESTORED = 'person.restored';

    public const PERSON_REMOVED = 'person.removed';

    public const SUBSCRIPTION_STARTED = 'subscription.started';

    public const SUBSCRIPTION_UPDATED = 'subscription.updated';

    public const SUBSCRIPTION_DROPPED = 'subscription.dropped';

    public const SUBSCRIPTION_ENDED = 'subscription.ended';

    public function __construct(private readonly ShortAccounts $accounts) {}

    /**
     * Access to a product was given: the person joins that app.
     */
    public function accessGiven(ProductAccess $access): void
    {
        if ($access->revoked_at !== null || ! $this->hasListeners($access->product)) {
            return;
        }

        $membership = $access->membership;
        if ($membership->status === CompanyUser::STATUS_REMOVED || $this->hasOtherAccess($access)) {
            return;
        }

        $this->person(self::PERSON_ADDED, $membership, $access->product);
    }

    /**
     * Access to a product was taken away: the person leaves that app.
     */
    public function accessChanged(ProductAccess $access): void
    {
        if (! $access->wasChanged('revoked_at') || $access->revoked_at === null || $access->getOriginal('revoked_at') !== null) {
            return;
        }
        if (! $this->hasListeners($access->product)) {
            return;
        }

        $membership = $access->membership;
        if ($membership->status === CompanyUser::STATUS_REMOVED || $this->hasOtherAccess($access)) {
            return;
        }

        $this->person(self::PERSON_REMOVED, $membership, $access->product, ['reason' => 'access_removed']);
    }

    /**
     * A person was suspended, restored or removed in a company.
     */
    public function membershipChanged(CompanyUser $membership): void
    {
        if (! $membership->wasChanged('status')) {
            return;
        }

        $before = $membership->getOriginal('status');
        $after = $membership->status;
        $account = $membership->user->status;

        foreach ($this->productsOf($membership) as $product) {
            $event = match (true) {
                $after === CompanyUser::STATUS_REMOVED => self::PERSON_REMOVED,
                $before === CompanyUser::STATUS_REMOVED => self::PERSON_ADDED,
                default => self::statusEvent(self::standing($before, $account), self::standing($after, $account)),
            };

            if ($event !== null) {
                $this->person($event, $membership, $product, $event === self::PERSON_REMOVED ? ['reason' => 'left_company'] : []);
            }
        }
    }

    /**
     * A person's name, email or whole account (disabled by Short Teams) changed: every company where they use an app.
     */
    public function userChanged(User $user): void
    {
        if (! $user->wasChanged(['name', 'email', 'status'])) {
            return;
        }

        $memberships = CompanyUser::query()->where('user_id', $user->id)->where('status', '!=', CompanyUser::STATUS_REMOVED)->get();
        foreach ($memberships as $membership) {
            foreach ($this->productsOf($membership) as $product) {
                $event = $user->wasChanged('status')
                    ? self::statusEvent(self::standing($membership->status, $user->getOriginal('status')), self::standing($membership->status, $user->status))
                    : null;

                $this->person($event ?? self::PERSON_UPDATED, $membership, $product);
            }
        }
    }

    /**
     * An agreement was recorded, changed or ended. An agreement given an end reason, with nothing following it,
     * was dropped.
     */
    public function agreementChanged(CompanySubscription $agreement): void
    {
        if (! $this->hasListeners($agreement->product)) {
            return;
        }

        $endedEarly = $agreement->wasChanged('end_reason') && filled($agreement->end_reason);
        $this->afterCommit(function () use ($agreement, $endedEarly): void {
            $dropped = $endedEarly && ! CompanySubscription::query()->where('company_id', $agreement->company_id)
                ->forProduct($agreement->product)->where('starts_on', '>', $agreement->starts_on->toDateString())->exists();

            $this->compareSubscription(Company::query()->findOrFail($agreement->company_id), $agreement->product, $dropped ? 'dropped' : 'agreement');
        });
    }

    /**
     * A company was created (a Ticketing sign-up starts using Ticketing at once) or suspended or restored.
     */
    public function companyChanged(Company $company): void
    {
        if (! $company->wasRecentlyCreated && ! $company->wasChanged('status')) {
            return;
        }

        foreach ($this->listeningProducts() as $product) {
            $this->afterCommit(fn () => $this->compareSubscription($company->fresh() ?? $company, $product));
        }
    }

    /**
     * Agreements also start and end on their dates, with no one changing anything: checked by apps:check-subscriptions.
     */
    public function checkAllSubscriptions(): int
    {
        $sent = 0;
        foreach ($this->listeningProducts() as $product) {
            ShortAccounts::customersOf($product)->orderBy('id')->each(function (Company $company) use ($product, &$sent): void {
                $sent += $this->compareSubscription($company, $product);
            });
        }

        return $sent;
    }

    /**
     * Compares whether the company may use the product now with what each app was last told, and tells it of a
     * change. Returns the number of notices written.
     */
    public function compareSubscription(Company $company, string $product, ?string $cause = null): int
    {
        if (! ShortAccounts::isCustomer($company, $product)) {
            return 0;
        }

        $details = $this->accounts->company($company, $product);
        $inUse = $details['subscription']['in_use'];
        $written = 0;

        foreach (ShortApp::query()->receivingNotices($product)->get() as $app) {
            $last = AppNotice::query()->where('client_id', $app->getKey())->where('company_id', $company->id)
                ->where('event', 'like', 'subscription.%')->orderByDesc('created_at')->orderByDesc('id')->first();
            $told = $last?->payload['data']['company'] ?? null;
            $wasInUse = $told['subscription']['in_use'] ?? null;

            $events = [];
            if ($inUse && $wasInUse !== true) {
                $events[] = self::SUBSCRIPTION_STARTED;
            }
            if ($cause === 'dropped') {
                $events[] = self::SUBSCRIPTION_DROPPED;
            }
            if (! $inUse && $wasInUse === true) {
                $events[] = self::SUBSCRIPTION_ENDED;
            }
            // A changed plan or date the app has not heard about yet. Replacing an agreement saves two records, told once.
            if ($events === [] && $cause === 'agreement' && $told != $details) {
                $events[] = self::SUBSCRIPTION_UPDATED;
            }

            foreach ($events as $event) {
                $this->record($app, $event, $company->id, null, ['company' => $details]);
                $written++;
            }
        }

        return $written;
    }

    /**
     * active | suspended | disabled, as the accounts API shows a person.
     */
    private static function standing(?string $membershipStatus, ?string $accountStatus): string
    {
        return match (true) {
            $accountStatus !== User::STATUS_ACTIVE => 'disabled',
            $membershipStatus === CompanyUser::STATUS_SUSPENDED => 'suspended',
            default => 'active',
        };
    }

    private static function statusEvent(string $before, string $after): ?string
    {
        return match (true) {
            $before === $after => null,
            $after === 'active' => self::PERSON_RESTORED,
            $before === 'active' => self::PERSON_SUSPENDED,
            default => self::PERSON_UPDATED,
        };
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function person(string $event, CompanyUser $membership, string $product, array $extra = []): void
    {
        $this->afterCommit(function () use ($event, $membership, $product, $extra): void {
            $current = CompanyUser::query()->with(['user', 'company'])->find($membership->id);
            if ($current === null || ! ShortAccounts::isCustomer($current->company, $product)) {
                return;
            }

            $person = ShortAccounts::person($current, $this->accounts->ownerMembershipIds($current->company));
            foreach (ShortApp::query()->receivingNotices($product)->get() as $app) {
                $this->record($app, $event, $current->company_id, $current->user_id, ['person' => $person, ...$extra]);
            }
        });
    }

    private function afterCommit(Closure $work): void
    {
        DB::afterCommit(function () use ($work): void {
            rescue($work);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function record(ShortApp $app, string $event, string $companyId, ?string $userId, array $data): void
    {
        $id = (string) Str::ulid();

        AppNotice::query()->create([
            'id' => $id,
            'client_id' => $app->getKey(),
            'product' => $app->product,
            'event' => $event,
            'company_id' => $companyId,
            'user_id' => $userId,
            'payload' => [
                'id' => $id,
                'event' => $event,
                'occurred_at' => now()->toIso8601ZuluString(),
                'product' => $app->product,
                'company_id' => $companyId,
                'data' => $data,
            ],
            'status' => AppNotice::PENDING,
            'next_attempt_at' => now(),
        ]);
    }

    /**
     * Products whose app wants notices and that the membership has active access to.
     *
     * @return list<string>
     */
    private function productsOf(CompanyUser $membership): array
    {
        $listening = $this->listeningProducts();
        if ($listening === []) {
            return [];
        }

        return ProductAccess::query()->active()->where('company_user_id', $membership->id)->whereIn('product', $listening)
            ->distinct()->pluck('product')->all();
    }

    private function hasOtherAccess(ProductAccess $access): bool
    {
        return ProductAccess::query()->active()->where('company_user_id', $access->company_user_id)
            ->where('product', $access->product)->whereKeyNot($access->getKey())->exists();
    }

    private function hasListeners(string $product): bool
    {
        return in_array($product, $this->listeningProducts(), true);
    }

    /**
     * @return list<string>
     */
    private function listeningProducts(): array
    {
        return ShortApp::query()->receivingNotices()->distinct()->pluck('product')->all();
    }
}
