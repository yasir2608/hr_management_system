<?php

namespace App\Providers;

use App\Access\Access;
use App\Models\AttendanceCorrection;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\CompanyUser;
use App\Models\Contractor;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\ProductAccess;
use App\Models\ShiftChangeRequest;
use App\Models\ShortApp;
use App\Models\User;
use App\Models\WorkingHoursChangeRequest;
use App\Support\AppNotices;
use App\Tenancy\CurrentCompany;
use Carbon\CarbonInterval;
use Closure;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentCompany::class);
        $this->app->scoped(Access::class);

        // "Sign in with Short" uses Passport's token endpoint only, registered in routes/api.php; its other routes
        // (session-based authorize screen, client and token management) are not used.
        Passport::ignoreRoutes();
        Passport::$deviceCodeGrantEnabled = false;
        Passport::useClientModel(ShortApp::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Short, stable names for records that documents (and later approvals) attach to.
        Relation::morphMap(['employee' => Employee::class, 'leave_request' => LeaveRequest::class, 'attendance_correction' => AttendanceCorrection::class, 'contractor' => Contractor::class, 'shift_change' => ShiftChangeRequest::class, 'working_hours_change' => WorkingHoursChangeRequest::class]);

        // A session ends after a period without use, on top of the absolute expiry.
        $this->announceChangesToShortApps();

        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $isValid): bool => $isValid
            && ($token->last_used_at === null || $token->last_used_at->gt(now()->subMinutes((int) config('sanctum.idle_timeout')))));

        // "Sign in with Short": access tokens for other Short apps are short-lived; apps renew them with refresh tokens.
        Passport::tokensExpireIn(CarbonInterval::hour());
        Passport::refreshTokensExpireIn(CarbonInterval::days(30));
        Passport::tokensCan([
            'openid' => 'Know who you are',
            'profile' => 'See your name',
            'email' => 'See your email address',
        ]);

        // Reset links open the Next.js app, which posts the token back to the API.
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => config('app.frontend_url').'/reset-password?'.http_build_query([
            'token' => $token,
            'email' => $user->email,
        ]));
    }

    /**
     * Tells other Short apps (Short Ticketing) about changes to people and subscriptions. Writing a notice never
     * blocks the change: a failure is logged.
     */
    private function announceChangesToShortApps(): void
    {
        $tell = fn (Closure $notice) => rescue(fn () => $notice($this->app->make(AppNotices::class)));

        ProductAccess::created(fn (ProductAccess $access) => $tell(fn (AppNotices $notices) => $notices->accessGiven($access)));
        ProductAccess::updated(fn (ProductAccess $access) => $tell(fn (AppNotices $notices) => $notices->accessChanged($access)));
        CompanyUser::updated(fn (CompanyUser $membership) => $tell(fn (AppNotices $notices) => $notices->membershipChanged($membership)));
        User::updated(fn (User $user) => $tell(fn (AppNotices $notices) => $notices->userChanged($user)));
        CompanySubscription::created(fn (CompanySubscription $agreement) => $tell(fn (AppNotices $notices) => $notices->agreementChanged($agreement)));
        CompanySubscription::updated(fn (CompanySubscription $agreement) => $tell(fn (AppNotices $notices) => $notices->agreementChanged($agreement)));
        Company::created(fn (Company $company) => $tell(fn (AppNotices $notices) => $notices->companyChanged($company)));
        Company::updated(fn (Company $company) => $tell(fn (AppNotices $notices) => $notices->companyChanged($company)));
    }
}
