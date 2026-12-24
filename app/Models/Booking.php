<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'token_encrypted', 'request_key', 'guest_email'];

    protected function casts(): array
    {
        return ['cancelled_at' => 'datetime', 'token_encrypted' => 'encrypted'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(BookingService::class, 'booking_service_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(BookingStaff::class, 'booking_staff_id');
    }

    public function startsIn(string $timezone): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($this->starts_at, $timezone);
    }

    public function serviceName(): string
    {
        return $this->service_name ?? $this->service->name;
    }

    public function canChange(): bool
    {
        return $this->cancelled_at === null
            && $this->starts_at > now()->timestamp + ($this->change_cutoff_hours ?? $this->service->cutoff_hours) * 3600;
    }
}
