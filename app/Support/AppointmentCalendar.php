<?php

namespace App\Support;

use App\Models\Booking;

class AppointmentCalendar
{
    public static function event(Booking $booking): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//BookSlot//Appointment//EN',
            'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT',
            'UID:'.$booking->reference.'@bookslot',
            'SEQUENCE:'.($booking->revision - 1),
            'DTSTAMP:'.gmdate('Ymd\THis\Z', $booking->updated_at->timestamp),
            'DTSTART:'.gmdate('Ymd\THis\Z', $booking->starts_at),
            'DTEND:'.gmdate('Ymd\THis\Z', $booking->ends_at),
            'SUMMARY:'.self::text($booking->serviceName()),
            'STATUS:CONFIRMED',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private static function text(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[\x00-\x09\x0b-\x1f\x7f]/', ' ', $value);

        return strtr($value, ['\\' => '\\\\', "\n" => '\\n', ';' => '\\;', ',' => '\\,']);
    }

    private static function fold(string $line): string
    {
        $folded = '';
        while (strlen($line) > 75) {
            $chunk = mb_strcut($line, 0, 75, 'UTF-8');
            $folded .= $chunk."\r\n";
            $line = ' '.substr($line, strlen($chunk));
        }

        return $folded.$line;
    }
}
