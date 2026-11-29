<?php

namespace Database\Seeders\MultiCompany\Companies;

use Database\Seeders\MultiCompany\Holidays;

/**
 * Sprout Early Learning: a preschool in Boston that signed up recently and is still setting up.
 * America/New_York, USD, Monday to Friday.
 *
 * Covers: the setup checklist half done (preferences skipped, payroll country chosen but no
 * payroll settings or groups, attendance off), a trial subscription, no HR administrator (the
 * owner does everything), two new teachers onboarding (one has accepted her invitation, one
 * has not), a Massachusetts-only holiday (Patriots’ Day).
 */
final class SproutEarlyLearning
{
    /**
     * @return array<string, mixed>
     */
    public static function definition(): array
    {
        return [
            'name' => 'Sprout Early Learning',
            'legal_name' => 'Sprout Early Learning Center LLC',
            'country' => 'US',
            'domain' => 'sproutlearning.example',
            'contact_email' => 'director@sproutlearning.example',
            'phone' => '+1 617-555-0128',
            'address' => ['88 Centre Street', 'Boston', 'MA', '02130'],
            'settings' => ['timezone' => 'America/New_York', 'currency' => 'USD', 'work_days' => [1, 2, 3, 4, 5], 'week_start_day' => 7, 'date_format' => 'm/d/Y'],
            'payroll' => ['countries' => ['US'], 'primary' => 'US'],
            'locations' => [
                'BOS' => ['Jamaica Plain center', 'US', 'Boston', 'MA', 'America/New_York', [42.3097, -71.1151, 100], '88 Centre Street', '02130'],
            ],
            'departments' => ['Administration' => ['ADM', null], 'Classrooms' => ['CLS', null]],
            'holidays' => [...Holidays::unitedStates(), ['2026-04-20', 'Patriots’ Day', 'BOS']],
            'people' => [
                ['SE-001', 'Alicia', 'Romano', 'female', 'Founder and Director', 'Administration', null, 'BOS', 'onsite', 'full_time', null, '2025-08-01', ['salary', 72000, 'annual'], ['login' => ['owner']]],
                ['SE-002', 'Marcus', 'Webb', 'male', 'Lead Teacher', 'Classrooms', null, 'BOS', 'onsite', 'full_time', 'SE-001', '2025-08-18', ['salary', 52000, 'annual'], ['login' => ['manager']]],
                ['SE-003', 'Hailey', 'Nguyen', 'female', 'Assistant Teacher', 'Classrooms', null, 'BOS', 'onsite', 'part_time', 'SE-002', '-9 days', ['hourly', 19.5, 'hourly', 32], ['onboarding' => true, 'login' => true, 'hours' => 6.5]],
                ['SE-004', 'Jamal', 'Carter', 'male', 'Assistant Teacher', 'Classrooms', null, 'BOS', 'onsite', 'part_time', 'SE-002', '-2 days', ['hourly', 19.5, 'hourly', 32], ['onboarding' => true, 'hours' => 6.5, 'missing' => ['bank', 'tax']]],
            ],
            'leave' => [
                'skip' => ['PL', 'UL'],
                'policies' => [
                    ['AL', 'Paid time off', 10, 'upfront', 0],
                    ['SL', 'Earned sick time (Massachusetts)', 5, 'upfront', 0],
                ],
                'requests' => [
                    ['SE-002', 'AL', -50, 1, 'approved', 'Moving day.'],
                    ['SE-002', 'AL', 14, 2, 'pending', 'Family visit in Providence.'],
                ],
            ],
            'invitations' => [['jamal.carter@sproutlearning.example', 'employee', 'SE-004', 'pending']],
            'subscription' => ['plan' => 'Starter', 'status' => 'trial', 'starts' => '-20 days', 'limit' => 15, 'notes' => '30-day trial; sales follow-up booked.'],
        ];
    }
}
