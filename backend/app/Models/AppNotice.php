<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A change notice for another Short app and the log of its delivery. The payload is what the app receives.
 */
#[Fillable(['id', 'client_id', 'product', 'event', 'company_id', 'user_id', 'payload', 'status', 'attempts', 'next_attempt_at', 'delivered_at', 'last_status', 'last_error'])]
class AppNotice extends Model
{
    use HasUlids;

    public const PENDING = 'pending';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['payload' => 'array', 'next_attempt_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<ShortApp, $this>
     */
    public function app(): BelongsTo
    {
        return $this->belongsTo(ShortApp::class, 'client_id');
    }
}
