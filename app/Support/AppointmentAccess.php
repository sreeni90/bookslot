<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Booking;
use App\Models\BookingStaff;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;

class AppointmentAccess
{
    public static function staff(Workspace $workspace, User $actor): Builder
    {
        $role = $workspace->roleOf($actor);
        abort_unless($role, 404);

        return BookingStaff::query()->where('workspace_id', $workspace->id)
            ->when(! $role->atLeast(Role::Manager), fn (Builder $query) => $query->where('user_id', $actor->id));
    }

    public static function bookings(Workspace $workspace, User $actor): Builder
    {
        $staff = self::staff($workspace, $actor);

        return Booking::query()->where('workspace_id', $workspace->id)
            ->whereIn('booking_staff_id', $staff->select('id'));
    }

    public static function authorize(Workspace $workspace, User $actor, BookingStaff $staff): void
    {
        $role = $workspace->roleOf($actor);

        abort_unless($staff->workspace_id === $workspace->id && $role
            && ($role->atLeast(Role::Manager) || $staff->user_id === $actor->id), 404);
    }
}
