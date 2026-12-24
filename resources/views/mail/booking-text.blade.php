{{ $booking->serviceName() }} with {{ $booking->staff->user->name }}
{{ $booking->workspace->name }}

Appointment {{ $event }}
{{ $booking->startsIn($booking->guest_timezone)->format('D, j M Y, g:i a T (P)') }} ({{ $booking->guest_timezone }})
Reference {{ $booking->reference }}

@if (! $booking->cancelled_at)
View or manage your appointment using this private link.
{{ route('booking.exchange', $booking->token_encrypted) }}
@endif
