<?php

namespace App\Enums;

enum BookingOutcome: string
{
    case Completed = 'completed';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Completed',
            self::NoShow => 'No-show',
        };
    }
}
