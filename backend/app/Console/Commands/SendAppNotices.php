<?php

namespace App\Console\Commands;

use App\Models\AppNotice;
use App\Models\ShortApp;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivers waiting change notices to other Short apps. Scheduled every minute (routes/console.php).
 *
 * A notice is signed as in the Standard Webhooks specification: headers webhook-id, webhook-timestamp and
 * webhook-signature ("v1," + base64 HMAC-SHA256 of "id.timestamp.body" with the app's signing key). Any 2xx answer
 * counts as received. Otherwise it is tried again later, and marked failed after the last attempt. Notices about the
 * same person (or company subscription) arrive in order: a later one waits for an earlier one. Delivery is at least
 * once, so apps ignore an id they have already handled.
 */
#[Signature('apps:send-notices {--limit=200 : Most notices to send in one run}')]
#[Description('Send waiting change notices to other Short apps')]
class SendAppNotices extends Command
{
    /** Minutes to wait after each failed attempt; after the last one the notice is marked failed (about two days). */
    public const RETRY_AFTER_MINUTES = [1, 5, 15, 60, 180, 360, 720, 1440];

    /** Delivered and failed notices about people are removed after this; they hold names and email addresses. */
    private const KEEP_PERSON_NOTICES_DAYS = 90;

    public function handle(): int
    {
        AppNotice::query()->where('status', '!=', AppNotice::PENDING)->where('event', 'like', 'person.%')
            ->where('created_at', '<', now()->subDays(self::KEEP_PERSON_NOTICES_DAYS))->delete();

        $limit = max(1, (int) $this->option('limit'));
        $apps = [];
        $unreachable = [];
        $waiting = [];
        $sent = $failed = 0;

        foreach (AppNotice::query()->where('status', AppNotice::PENDING)->orderBy('id')->lazyById(200) as $notice) {
            if ($sent + $failed >= $limit) {
                break;
            }

            $app = $apps[$notice->client_id] ??= ShortApp::query()->find($notice->client_id) ?? false;
            if ($app === false || $app->revoked || blank($app->notice_url)) {
                $notice->update(['status' => AppNotice::FAILED, 'next_attempt_at' => null, 'last_error' => 'The app no longer receives notices.']);

                continue;
            }

            $subject = implode('|', [$notice->client_id, $notice->company_id, $notice->user_id]);
            if (isset($waiting[$subject]) || isset($unreachable[$notice->client_id]) || $notice->next_attempt_at?->isFuture()) {
                $waiting[$subject] = true;

                continue;
            }

            if ($this->deliver($notice, $app, $unreachable)) {
                $sent++;
            } else {
                $failed++;
                $waiting[$subject] = true;
            }
        }

        $this->info("Notices delivered: {$sent}. Not delivered: {$failed}.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, bool>  $unreachable  apps that did not answer at all in this run
     */
    private function deliver(AppNotice $notice, ShortApp $app, array &$unreachable): bool
    {
        $body = json_encode($notice->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->getTimestamp();
        $key = base64_decode(Str::after((string) $app->notice_secret, 'whsec_'));
        $status = null;
        $error = null;

        try {
            $response = Http::timeout(10)->connectTimeout(5)->withoutRedirecting()
                ->withHeaders([
                    'webhook-id' => $notice->id,
                    'webhook-timestamp' => $timestamp,
                    'webhook-signature' => 'v1,'.base64_encode(hash_hmac('sha256', "{$notice->id}.{$timestamp}.{$body}", $key, true)),
                    'User-Agent' => 'Short-Notices',
                ])
                ->withBody($body, 'application/json')
                ->post($app->notice_url);
            $status = $response->status();
            $error = $response->successful() ? null : "The app answered {$status}.";
        } catch (Throwable $exception) {
            $unreachable[$notice->client_id] = true;
            $error = Str::limit($exception->getMessage(), 490);
        }

        $attempts = $notice->attempts + 1;
        $wait = self::RETRY_AFTER_MINUTES[$attempts - 1] ?? null;

        $notice->update([
            'attempts' => $attempts,
            'last_status' => $status,
            'last_error' => $error,
            'status' => match (true) {
                $error === null => AppNotice::DELIVERED,
                $wait === null => AppNotice::FAILED,
                default => AppNotice::PENDING,
            },
            'delivered_at' => $error === null ? now() : null,
            'next_attempt_at' => $error === null || $wait === null ? null : now()->addMinutes($wait),
        ]);

        return $error === null;
    }
}
