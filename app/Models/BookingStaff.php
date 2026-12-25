<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookingStaff extends Model
{
    protected $table = 'booking_staff';

    protected $fillable = ['workspace_id', 'user_id', 'timezone', 'weekly_hours'];

    protected function casts(): array
    {
        return ['weekly_hours' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function closures(): HasMany
    {
        return $this->hasMany(BookingClosure::class);
    }

    public function timeBlocks(): HasMany
    {
        return $this->hasMany(BookingTimeBlock::class);
    }

    /** v0.2 stored a single interval for each weekday. */
    public function intervalsFor(int $weekday): array
    {
        $intervals = $this->weekly_hours[$weekday] ?? [];

        return isset($intervals['start']) ? [$intervals] : $intervals;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereExists(
            Membership::query()->active()
                ->whereColumn('memberships.workspace_id', 'booking_staff.workspace_id')
                ->whereColumn('memberships.user_id', 'booking_staff.user_id')
                ->selectRaw('1')
        );
    }

    /** Acquire a write lock before reading the schedule or occupancy. */
    public static function lockSchedule(int $workspace, int $staff): self
    {
        $query = self::query()->where('workspace_id', $workspace)->whereKey($staff);
        abort_unless($query->increment('schedule_version') === 1, 404);

        return $query->firstOrFail();
    }
}
