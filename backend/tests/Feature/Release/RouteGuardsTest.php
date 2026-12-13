<?php

namespace Tests\Feature\Release;

use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Release check over every API route: who may reach it at all. A new route that is public, open without Short HR,
 * or left to its controller to authorise fails here until it is added to the matching list on purpose.
 */
class RouteGuardsTest extends TestCase
{
    /** Reachable without signing in. */
    private const PUBLIC_ROUTES = [
        'api/auth/forgot-password',
        'api/auth/login',
        'api/auth/mfa/verify',
        'api/auth/register-company',
        'api/auth/reset-password',
        'api/auth/sso/discover',
        'api/invitations/accept',
        // Another Short app's server proves itself with its own id and secret (checked by the controller).
        'api/oauth/revoke',
        'api/oauth/token',
        // Only says whether an address belongs to a registered app.
        'api/oauth/sign-out-return',
    ];

    /** The shared account pages: open whichever Short products the company has. Everything else needs Short HR. */
    private const SHARED_COMPANY_ROUTES = [
        'api/activity',
        'api/activity/export',
        'api/activity/integrity',
        'api/company',
        'api/company/billing',
        'api/company/product-requests/{request}/withdraw',
        'api/company/products',
        'api/company/products/{product}/access',
        'api/company/products/{product}/requests',
        'api/company/profile',
        'api/company/sign-in-settings',
        'api/invitations',
        'api/invitations/{invitation}',
        'api/invitations/{invitation}/resend',
        'api/roles',
        'api/roles/{role}',
        'api/support-access',
        'api/support-access/{grant}/revoke',
        'api/users',
        'api/users/{membership}/reactivate',
        'api/users/{membership}/remove',
        'api/users/{membership}/roles',
        'api/users/{membership}/roles/{assignment}',
        'api/users/{membership}/suspend',
    ];

    /** Company routes open to every member of the company. */
    private const OPEN_TO_EVERY_MEMBER = [
        'GET api/approvals/assignees',
        'GET api/company',
        'GET api/leave/types',
        'POST api/leave/days-preview',
    ];

    /**
     * Company routes without a permission rule on the route: each one authorises in its controller, because the
     * answer depends on which record it is (your own, your team's) or it is the person's own.
     */
    private const AUTHORISED_IN_CONTROLLER = [
        'DELETE api/employees/{employee}/documents/{document}',
        'GET api/approvals',
        'GET api/approvals/{approval}',
        'GET api/attendance/employees/{employee}',
        'GET api/attendance/records/{record}/corrections',
        'GET api/employees/{employee}',
        'GET api/employees/{employee}/documents',
        'GET api/employees/{employee}/documents/{document}/download',
        'GET api/employees/{employee}/update-requests',
        'GET api/leave/employees/{employee}/balances',
        'GET api/leave/employees/{employee}/requests',
        'GET api/leave/requests/{leaveRequest}/context',
        'GET api/me/notification-preferences',
        'GET api/me/onboarding',
        'GET api/notifications',
        'GET api/notifications/count',
        'GET api/onboarding/employees/{employee}/tasks',
        'GET api/onboarding/my-tasks',
        'GET api/onboarding/tasks/{task}/submission',
        'GET api/search',
        'PATCH api/onboarding/tasks/{task}',
        'POST api/approvals/{approval}/decide',
        'POST api/approvals/{approval}/info',
        'POST api/approvals/{approval}/reassign',
        'POST api/employees/{employee}/changes',
        'POST api/employees/{employee}/documents',
        'POST api/employees/{employee}/status',
        'POST api/me/onboarding/tasks/{task}',
        'POST api/notifications/read-all',
        'POST api/notifications/{notification}/read',
        'POST api/onboarding/tasks/{task}/review',
        'PUT api/employees/{employee}',
        'PUT api/employees/{employee}/payroll-details',
        'PUT api/me/notification-preferences',
    ];

    /** Staff changes open to support staff as well as operations. */
    private const ANY_STAFF_CHANGES = [
        'api/platform/support-access',
        'api/platform/support-access/{grant}/end',
    ];

    /**
     * @return Collection<int, Route>
     */
    private function apiRoutes(): Collection
    {
        return collect(Router::getRoutes()->getRoutes())->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/'))->values();
    }

    private function has(Route $route, string ...$middleware): bool
    {
        return array_intersect($middleware, $route->gatherMiddleware()) !== [];
    }

    private function hasPrefix(Route $route, string $prefix): bool
    {
        return collect($route->gatherMiddleware())->contains(fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, $prefix));
    }

    /**
     * @param  Collection<int, Route>  $routes
     * @return list<string>
     */
    private function uris(Collection $routes): array
    {
        return $routes->map(fn (Route $route): string => $route->uri())->unique()->sort()->values()->all();
    }

    public function test_every_route_needs_a_sign_in_unless_it_is_meant_to_be_public(): void
    {
        $open = $this->apiRoutes()->reject(fn (Route $route): bool => $this->has($route, 'auth:sanctum', 'short.app', 'short.app.server'));

        $this->assertEqualsCanonicalizing(self::PUBLIC_ROUTES, $this->uris($open));
    }

    public function test_only_the_shared_account_pages_are_open_without_short_hr(): void
    {
        $open = $this->apiRoutes()->filter(fn (Route $route): bool => $this->has($route, 'company') && ! $this->has($route, 'product:hr'));

        $this->assertEqualsCanonicalizing(self::SHARED_COMPANY_ROUTES, $this->uris($open));
    }

    public function test_company_routes_carry_a_permission_unless_listed_here(): void
    {
        $open = $this->apiRoutes()->filter(fn (Route $route): bool => $this->has($route, 'company') && ! $this->hasPrefix($route, 'permission:'))
            ->map(fn (Route $route): string => $route->methods()[0].' '.$route->uri())->values()->all();

        $this->assertEqualsCanonicalizing([...self::OPEN_TO_EVERY_MEMBER, ...self::AUTHORISED_IN_CONTROLLER], $open);
    }

    public function test_the_staff_console_is_for_staff_and_its_changes_for_operations(): void
    {
        $console = $this->apiRoutes()->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/platform'));
        $this->assertNotEmpty($console);
        $this->assertSame([], $this->uris($console->reject(fn (Route $route): bool => $this->has($route, 'platform', 'platform:ops'))));

        $changes = $console->reject(fn (Route $route): bool => in_array('GET', $route->methods(), true) || $this->has($route, 'platform:ops'));
        $this->assertEqualsCanonicalizing(self::ANY_STAFF_CHANGES, $this->uris($changes));
    }
}
