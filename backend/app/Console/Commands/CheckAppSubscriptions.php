<?php

namespace App\Console\Commands;

use App\Support\AppNotices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Agreements start and end on their dates without anyone changing a record. This tells each Short app about companies
 * that started or stopped being able to use its product since it was last told. Scheduled hourly; safe to repeat.
 */
#[Signature('apps:check-subscriptions')]
#[Description('Tell Short apps about companies whose subscription started or ended')]
class CheckAppSubscriptions extends Command
{
    public function handle(AppNotices $notices): int
    {
        $written = $notices->checkAllSubscriptions();
        $this->info("Subscription notices written: {$written}.");

        return self::SUCCESS;
    }
}
