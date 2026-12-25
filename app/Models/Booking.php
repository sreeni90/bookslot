<?php

namespace App\Models;

use App\Enums\BookingOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'token_encrypted', 'request_key', 'guest_email'];

    protected function casts(): array
    {
        return ['cancelled_at' => 'datetime', 'token_encrypted' => 'encrypted', 'outcome' => BookingOutcome::class];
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

    public function statusLabel(): string
    {
        if ($this->cancelled_at !== null) {
            return 'Cancelled';
        }

        return $this->outcome?->label() ?? ($this->canRecordOutcome() ? 'Awaiting outcome' : 'Confirmed');
    }

    public function canStaffChange(): bool
    {
        return $this->cancelled_at === null && $this->outcome === null && $this->starts_at > now()->timestamp;
    }

    public function canRecordOutcome(): bool
    {
        return $this->cancelled_at === null && $this->outcome === null && $this->ends_at <= now()->timestamp;
    }

    public function canChange(): bool
    {
        return $this->canStaffChange()
            && $this->starts_at > now()->timestamp + ($this->change_cutoff_hours ?? $this->service->cutoff_hours) * 3600;
    }
}
