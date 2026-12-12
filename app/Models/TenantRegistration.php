<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantRegistration extends Model
{
    protected $fillable = [
        'user_id',
        'event_id',
        'tenant_id',
        'display_name',
        'code',
        'slug',
        'pic_name',
        'pic_email',
        'bank_code',
        'account_holder',
        'account_number_cipher',
        'account_last4',
        'registration_type',
        'event_category',
        'event_name',
        'event_venue',
        'event_city',
        'event_starts_at',
        'event_ends_at',
        'event_description',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'account_number_cipher' => 'encrypted',
            'event_starts_at' => 'datetime',
            'event_ends_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}

