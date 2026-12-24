<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BookingService extends Model
{
    protected $fillable = [
        'name', 'slug', 'description', 'duration', 'buffer_before', 'buffer_after', 'notice_hours', 'cutoff_hours', 'horizon_days', 'active',
    ];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'terms_revision' => 'integer'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(BookingStaff::class, 'booking_service_staff');
    }
}
