<?php

namespace Tests\Feature;

use App\Actions\Booking\Availability;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\BookingService;
use App\Models\BookingStaff;
use App\Models\Delivery;
use App\Models\Workspace;
use App\Support\Outbox;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class BookSlotTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private BookingStaff $staff;

    private BookingService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-01-11 08:00 UTC'));
        Mail::fake();
        $this->workspace = Workspace::factory()->create();
        $staffUser = $this->memberOf($this->workspace);
        $this->staff = BookingStaff::query()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $staffUser->id,
            'timezone' => 'UTC',
            'weekly_hours' => [1 => ['start' => '09:00', 'end' => '17:00']],
        ]);
        $this->service = new BookingService([
            'slug' => 'consultation', 'name' => 'Consultation', 'duration' => 60,
            'buffer_before' => 0, 'buffer_after' => 0, 'notice_hours' => 0, 'cutoff_hours' => 0, 'horizon_days' => 60,
        ]);
        $this->service->workspace()->associate($this->workspace)->save();
        $this->service->staff()->attach($this->staff);
        $this->withSession(['_token' => 'bookslot-test-session']);
    }

    public function test_guest_can_book_retry_reschedule_and_cancel_once(): void
    {
        $url = $this->bookingUrl();
        $this->get($url)->assertOk()->assertSee('9:00 am (+00:00)')->assertHeader('Referrer-Policy', 'no-referrer');
        $request = $this->input('09:00');
        $this->post($url, $request)->assertStatus(303)->assertRedirect(route('booking.manage'));
        $this->get(route('booking.manage'))->assertOk()->assertSee('Your appointment');
        $this->post($url, $request)->assertStatus(303);
        $booking = Booking::query()->sole();
        $originalLink = route('booking.exchange', $booking->token_encrypted);
        $this->get($originalLink)->assertStatus(303);

        $this->post(route('booking.change'), [
            'intent' => 'reschedule', 'starts_at' => $this->at('11:00'), 'revision' => 1, 'reference' => $booking->reference,
        ])->assertStatus(303);
        $this->assertSame($this->at('11:00'), $booking->fresh()->starts_at);
        $this->get($originalLink)->assertNotFound();

        $this->post(route('booking.change'), ['intent' => 'cancel', 'revision' => 1, 'reference' => $booking->reference])->assertConflict();
        $this->post(route('booking.change'), ['intent' => 'cancel', 'revision' => 2, 'reference' => $booking->reference])->assertStatus(303);
        $this->get(route('booking.manage'))->assertOk()->assertSee('Appointment cancelled');
        $this->post($url, $this->input('11:00'))->assertStatus(303);
        $this->assertDatabaseCount('bookings', 2);
        $this->assertDatabaseCount('deliveries', 4);
        $this->assertNull(Outbox::build(Delivery::query()->where('event_key', "booking:{$booking->id}:1:confirmed")->sole()));
    }

    public function test_overlap_and_buffers_are_checked_again_at_confirmation(): void
    {
        $url = $this->bookingUrl();
        $this->post($url, $this->input('09:00'))->assertStatus(303);
        $this->post($url, $this->input('09:30'))->assertConflict();
        $this->post($url, $this->input('10:00'))->assertStatus(303);
        $this->service->update(['buffer_before' => 15]);
        $this->post($url, $this->input('11:00'))->assertConflict();
        $this->post($url, $this->input('11:15'))->assertStatus(303);
        $this->assertDatabaseCount('bookings', 3);
    }

    public function test_failed_reschedule_and_closure_preserve_current_appointments(): void
    {
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $first = Booking::query()->sole();
        $this->post($this->bookingUrl(), $this->input('11:00'))->assertStatus(303);
        $this->get(route('booking.exchange', $first->token_encrypted))->assertStatus(303);
        $this->post(route('booking.change'), [
            'intent' => 'reschedule', 'starts_at' => $this->at('11:30'), 'revision' => 1, 'reference' => $first->reference,
        ])->assertConflict();
        $this->assertSame($this->at('09:00'), $first->fresh()->starts_at);

        $this->actingAs($this->workspace->owner)
            ->post(route('bookslot.closures.store', [$this->workspace->slug, $this->staff->id]), ['date' => '2027-01-11'])
            ->assertConflict();
        $this->assertDatabaseCount('booking_closures', 0);
    }

    public function test_staff_setup_and_service_settings_use_workspace_permissions(): void
    {
        $manager = $this->memberOf($this->workspace, Role::Manager);
        $other = Workspace::factory()->create();
        $this->actingAs($manager)->get(route('bookslot.dashboard', $this->workspace->slug))->assertOk();
        $this->get(route('bookslot.dashboard', $other->slug))->assertNotFound();
        $this->post(route('bookslot.staff.store', $this->workspace->slug), [
            'user_id' => $manager->id, 'timezone' => 'America/New_York',
        ])->assertStatus(303);
        $this->assertDatabaseHas('booking_staff', ['user_id' => $manager->id, 'workspace_id' => $this->workspace->id]);
        $member = $this->memberOf($this->workspace);
        $this->actingAs($member)->put(route('bookslot.hours', [$this->workspace->slug, $this->staff->id]), [
            'hours' => [1 => ['start' => '09:00', 'end' => '12:00']],
        ])->assertForbidden();
    }

    public function test_only_owner_sees_booking_email_retry_controls(): void
    {
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        Delivery::query()->where('kind', 'booking')->update(['state' => Delivery::FAILED]);
        $url = route('bookslot.dashboard', $this->workspace->slug);

        $this->actingAs($this->workspace->owner)->get($url)->assertOk()->assertSee('Retry email');
        $this->actingAs($this->memberOf($this->workspace, Role::Manager))->get($url)->assertOk()->assertDontSee('Retry email');
    }

    public function test_dst_skips_missing_times_and_labels_repeated_hours(): void
    {
        $this->service->update(['duration' => 15]);
        $this->staff->update(['timezone' => 'America/New_York', 'weekly_hours' => [7 => ['start' => '00:00', 'end' => '05:00']]]);
        $this->travelTo(CarbonImmutable::parse('2027-03-13 08:00 UTC'));
        $slots = app(Availability::class)->slots($this->service, $this->staff, '2027-03-14', 'America/New_York');
        $this->assertNotContains('2:30 am (-05:00)', array_column($slots, 'label'));
        $this->assertContains('3:00 am (-04:00)', array_column($slots, 'label'));

        $this->travelTo(CarbonImmutable::parse('2027-11-06 08:00 UTC'));
        $slots = app(Availability::class)->slots($this->service, $this->staff, '2027-11-07', 'America/New_York');
        $this->assertContains('1:30 am (-04:00)', array_column($slots, 'label'));
        $this->assertContains('1:30 am (-05:00)', array_column($slots, 'label'));
    }

    public function test_reminder_is_enqueued_once_and_cancelled_revision_is_skipped(): void
    {
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $this->artisan('bookslot:reminders')->assertSuccessful();
        $this->artisan('bookslot:reminders')->assertSuccessful();
        $delivery = Delivery::query()->where('event_key', 'like', '%:reminder')->sole();
        $this->assertNotNull(Outbox::build($delivery));

        $this->post(route('booking.change'), ['intent' => 'cancel', 'revision' => 1, 'reference' => Booking::query()->sole()->reference])->assertStatus(303);
        $this->assertNull(Outbox::build($delivery->fresh()));
    }

    public function test_stale_tab_cannot_cancel_a_different_guest_appointment(): void
    {
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $first = Booking::query()->sole();
        $this->post($this->bookingUrl(), $this->input('11:00'))->assertStatus(303);
        $second = Booking::query()->whereKeyNot($first->id)->sole();

        $this->post(route('booking.change'), [
            'intent' => 'cancel', 'revision' => 1, 'reference' => $first->reference,
        ])->assertConflict();
        $this->assertNull($first->fresh()->cancelled_at);
        $this->assertNull($second->fresh()->cancelled_at);
    }

    public function test_edit_updates_new_bookings_and_preserves_existing_appointment_terms(): void
    {
        $this->service->update(['buffer_after' => 15]);
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $original = Booking::query()->sole();
        $edit = route('bookslot.services.edit', [$this->workspace->slug, $this->service->id]);
        $update = route('bookslot.services.update', [$this->workspace->slug, $this->service->id]);
        $this->actingAs($this->workspace->owner)->get($edit)->assertOk()->assertSee('Edit service');
        $form = $this->serviceForm(['duration' => 30, 'cutoff_hours' => 12, 'name' => 'Quick check-in']);
        $this->put($update, $form)->assertStatus(303);
        $this->put($update, $form)->assertConflict()->assertSee('Reopen service editor');
        $this->get($this->bookingUrl())->assertOk()->assertSee('Quick check-in')->assertSee('Discuss your next steps');
        $this->post($this->bookingUrl(), $this->input('13:00'))->assertConflict();

        $this->post(route('booking.change'), [
            'intent' => 'reschedule', 'starts_at' => $this->at('11:00'), 'revision' => 1, 'reference' => $original->reference,
        ])->assertStatus(303);

        $this->get(route('booking.manage'))->assertOk()->assertSee('Consultation');
        $original->refresh();
        $this->assertSame($this->at('12:00'), $original->ends_at);
        $this->assertSame($this->at('12:15'), $original->busy_until);
        $this->assertSame(0, $original->change_cutoff_hours);

        $this->post($this->bookingUrl(), array_replace($this->input('13:00'), ['terms_revision' => 2]))
            ->assertStatus(303);
        $new = Booking::query()->whereKeyNot($original->id)->sole();
        $this->assertSame($this->at('13:30'), $new->ends_at);
        $this->assertSame('Quick check-in', $new->service_name);
        $this->assertSame(12, $new->change_cutoff_hours);
    }

    public function test_service_editor_rejects_ordinary_members_and_cross_workspace_staff(): void
    {
        $url = route('bookslot.services.update', [$this->workspace->slug, $this->service->id]);
        $this->actingAs($this->staff->user)->put($url, $this->serviceForm())->assertForbidden();

        $otherWorkspace = Workspace::factory()->create();
        $otherStaff = BookingStaff::query()->create([
            'workspace_id' => $otherWorkspace->id, 'user_id' => $otherWorkspace->owner_user_id,
            'timezone' => 'UTC', 'weekly_hours' => [],
        ]);
        $this->actingAs($this->workspace->owner)->put($url, $this->serviceForm(['staff' => [$otherStaff->id]]))->assertNotFound();
        $this->assertSame([$this->staff->id], $this->service->staff()->pluck('booking_staff.id')->all());
    }

    public function test_partial_time_off_respects_appointment_buffers_and_can_be_removed(): void
    {
        $url = route('bookslot.time-blocks.store', [$this->workspace->slug, $this->staff->id]);
        $this->actingAs($this->staff->user)->post($url, [
            'block_date' => '2027-01-11', 'block_start' => '10:15', 'block_end' => '11:00',
        ])->assertStatus(303);
        $this->service->update(['buffer_after' => 15]);
        $this->post($this->bookingUrl(), $this->input('09:15'))->assertConflict();
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $this->post($this->bookingUrl(), $this->input('11:00'))->assertStatus(303);

        $this->post($url, [
            'block_date' => '2027-01-11', 'block_start' => '12:00', 'block_end' => '12:30',
        ])->assertConflict();

        $block = $this->staff->timeBlocks()->sole();
        $this->delete(route('bookslot.time-blocks.destroy', [$this->workspace->slug, $this->staff->id, $block->id]))
            ->assertStatus(303);
        $this->assertDatabaseCount('booking_time_blocks', 0);
        $this->service->update(['duration' => 30, 'buffer_after' => 0]);
        $this->post($this->bookingUrl(), $this->input('10:15'))->assertStatus(303);
    }

    public function test_partial_time_off_rejects_ambiguous_and_missing_local_times(): void
    {
        $this->staff->update(['timezone' => 'America/New_York']);
        $url = route('bookslot.time-blocks.store', [$this->workspace->slug, $this->staff->id]);
        $this->actingAs($this->staff->user)->post($url, [
            'block_date' => '2027-11-07', 'block_start' => '01:30', 'block_end' => '03:00',
        ])->assertSessionHasErrors('block_start');
        $this->post($url, [
            'block_date' => '2027-03-14', 'block_start' => '01:00', 'block_end' => '02:30',
        ])->assertSessionHasErrors('block_end');
        $this->assertDatabaseCount('booking_time_blocks', 0);
    }

    public function test_calendar_download_is_private_and_tracks_the_current_booking(): void
    {
        $calendar = route('booking.calendar');
        $this->get($calendar)->assertNotFound();
        $name = str_repeat('Réunion, plan;', 5);
        $this->service->update(['name' => $name]);
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $booking = Booking::query()->sole();

        $first = $this->get($calendar)->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="bookslot-appointment.ics"')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $body = $first->getContent();
        $this->assertStringContainsString('UID:'.$booking->reference."@bookslot\r\n", $body);
        $this->assertStringContainsString("DTSTART:20270111T090000Z\r\n", $body);
        $this->assertStringContainsString("DTEND:20270111T100000Z\r\n", $body);
        $this->assertStringNotContainsString('mira@example.org', $body);
        $this->assertStringNotContainsString($booking->token_encrypted, $body);
        $this->assertTrue(mb_check_encoding($body, 'UTF-8'));
        foreach (explode("\r\n", $body) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }
        $this->assertStringContainsString('SUMMARY:'.str_repeat('Réunion\, plan\;', 5), str_replace("\r\n ", '', $body));

        $this->post(route('booking.change'), [
            'intent' => 'reschedule', 'starts_at' => $this->at('11:00'), 'revision' => 1, 'reference' => $booking->reference,
        ])->assertStatus(303);
        $this->get($calendar)->assertOk()->assertSee('SEQUENCE:1')->assertSee('DTSTART:20270111T110000Z');
        $this->post(route('booking.change'), [
            'intent' => 'cancel', 'revision' => 2, 'reference' => $booking->reference,
        ])->assertStatus(303);
        $this->get($calendar)->assertNotFound();
    }

    public function test_staff_books_and_moves_an_appointment_inside_the_guest_cutoff(): void
    {
        $this->service->update(['notice_hours' => 24, 'cutoff_hours' => 12, 'buffer_after' => 15]);
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertConflict();

        $this->actingAs($this->staff->user);
        $create = route('bookslot.appointments.create', $this->workspace->slug);
        $this->get($create)->assertOk()->assertSee('9:00 am (+00:00)');
        $form = $this->input('09:00') + ['service' => $this->service->id];
        $store = route('bookslot.appointments.store', $this->workspace->slug);
        $this->post($store, $form)->assertStatus(303);
        $this->post($store, $form)->assertStatus(303);
        $booking = Booking::query()->sole();
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $this->staff->user_id, 'event' => 'booking.created_by_staff', 'subject_id' => $booking->id,
        ]);
        $oldToken = $booking->token_encrypted;
        $this->get(route('booking.exchange', $oldToken))->assertStatus(303);
        $guestChange = ['intent' => 'reschedule', 'starts_at' => $this->at('11:00'), 'revision' => 1, 'reference' => $booking->reference];
        $this->post(route('booking.change'), $guestChange)->assertConflict();

        $url = route('bookslot.appointments.show', [$this->workspace->slug, $booking->id]);
        $change = route('bookslot.appointments.update', [$this->workspace->slug, $booking->id]);
        $this->get($url)->assertOk()->assertSee('11:00 am (+00:00)');
        $this->patch($change, $guestChange)->assertStatus(303);
        $this->get(route('booking.exchange', $oldToken))->assertNotFound();
        $this->assertSame($this->at('12:15'), $booking->fresh()->busy_until);
        $this->assertDatabaseHas('activity_logs', ['actor_id' => $this->staff->user_id, 'event' => 'booking.rescheduled_by_staff']);
        $this->assertDatabaseCount('deliveries', 2);

        $this->patch($change, ['intent' => 'cancel', 'revision' => 1])->assertConflict();
        $this->patch($change, ['intent' => 'cancel', 'revision' => 2])->assertStatus(303);
        $this->assertNotNull($booking->fresh()->cancelled_at);
        $this->assertDatabaseHas('activity_logs', ['actor_id' => $this->staff->user_id, 'event' => 'booking.cancelled_by_staff']);
        $this->assertDatabaseCount('deliveries', 3);
    }

    public function test_appointment_desk_limits_staff_to_their_own_calendar(): void
    {
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $appointment = Booking::query()->sole();
        $show = route('bookslot.appointments.show', [$this->workspace->slug, $appointment->id]);
        $change = route('bookslot.appointments.update', [$this->workspace->slug, $appointment->id]);
        $otherMember = $this->memberOf($this->workspace);

        $this->actingAs($otherMember)->get($show)->assertNotFound();
        $this->patch($change, ['intent' => 'cancel', 'revision' => 1])->assertNotFound();
        $this->post(route('bookslot.appointments.store', $this->workspace->slug),
            $this->input('11:00') + ['service' => $this->service->id])->assertNotFound();
        $this->get(route('bookslot.dashboard', $this->workspace->slug))->assertOk()->assertDontSee($appointment->guest_name);
        $this->actingAs(Workspace::factory()->create()->owner)->get($show)->assertNotFound();
        $this->actingAs($this->workspace->owner)->get($show)->assertOk()->assertSee($appointment->guest_name);
    }

    public function test_finished_appointments_can_be_marked_completed_or_no_show(): void
    {
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $this->post($this->bookingUrl(), $this->input('11:00'))->assertStatus(303);
        $appointments = Booking::query()->orderBy('starts_at')->get();
        $first = route('bookslot.appointments.update', [$this->workspace->slug, $appointments[0]->id]);
        $second = route('bookslot.appointments.update', [$this->workspace->slug, $appointments[1]->id]);

        $this->actingAs($this->workspace->owner)->patch($first, ['intent' => 'completed', 'revision' => 1])->assertConflict();
        $this->travelTo(CarbonImmutable::parse('2027-01-11 12:00 UTC'));
        $this->patch($first, ['intent' => 'completed', 'revision' => 1])->assertStatus(303);
        $this->patch($second, ['intent' => 'no_show', 'revision' => 1])->assertStatus(303);
        $this->patch($first, ['intent' => 'no_show', 'revision' => 2])->assertConflict();
        $this->assertSame('Completed', $appointments[0]->fresh()->statusLabel());
        $this->assertSame('No-show', $appointments[1]->fresh()->statusLabel());
        $this->assertDatabaseHas('activity_logs', ['actor_id' => $this->workspace->owner_user_id, 'event' => 'booking.no_show']);
    }

    public function test_split_hours_keep_the_gap_and_validate_overlaps(): void
    {
        $url = route('bookslot.hours', [$this->workspace->slug, $this->staff->id]);
        $this->actingAs($this->staff->user);
        $this->put($url, ['hours' => [1 => [
            ['start' => '13:00', 'end' => '17:00'], ['start' => '09:00', 'end' => '12:00'],
        ]]])->assertStatus(303);
        $this->post($this->bookingUrl(), $this->input('11:30'))->assertConflict();
        $this->post($this->bookingUrl(), $this->input('13:00'))->assertStatus(303);
        $this->put($url, ['hours' => [1 => [
            ['start' => '09:00', 'end' => '12:30'], ['start' => '12:00', 'end' => '17:00'],
        ]]])->assertSessionHasErrors('hours');
        $this->assertSame('12:00', $this->staff->fresh()->intervalsFor(1)[0]['end']);
    }

    public function test_calendar_week_day_and_staff_filters_include_local_time_off(): void
    {
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $this->staff->update(['timezone' => 'America/Los_Angeles']);
        $this->staff->closures()->create(['local_date' => '2027-01-12']);
        $this->actingAs($this->workspace->owner);
        $calendar = fn (array $params) => route('bookslot.dashboard', ['ws' => $this->workspace->slug] + $params);
        $this->get($calendar(['date' => '2027-01-12', 'view' => 'week', 'staff' => $this->staff->id]))->assertOk()
            ->assertSee('Mira Patel')->assertSee('Time off')->assertSee('8:00 am UTC');
        $this->get($calendar(['date' => '2027-01-13', 'view' => 'day', 'staff' => $this->staff->id]))->assertOk()
            ->assertDontSee('Mira Patel')->assertSee('Time off')->assertSee('12:00 am UTC');
    }

    public function test_manual_and_guest_paths_share_the_same_overlap_check(): void
    {
        $this->post($this->bookingUrl(), $this->input('09:00'))->assertStatus(303);
        $this->actingAs($this->workspace->owner)->post(route('bookslot.appointments.store', $this->workspace->slug),
            $this->input('09:30') + ['service' => $this->service->id])->assertConflict();
        $this->assertDatabaseCount('bookings', 1);
    }

    private function serviceForm(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Consultation', 'description' => 'Discuss your next steps', 'duration' => 60,
            'buffer_before' => 0, 'buffer_after' => 0, 'notice_hours' => 0, 'cutoff_hours' => 0, 'horizon_days' => 60,
            'staff' => [$this->staff->id], 'terms_revision' => 1,
        ];
    }

    private function bookingUrl(): string
    {
        return route('booking.show', [$this->workspace->slug, $this->service->slug]);
    }

    private function at(string $time): int
    {
        return CarbonImmutable::parse("2027-01-11 {$time} UTC")->timestamp;
    }

    private function input(string $time): array
    {
        return [
            'staff' => $this->staff->id, 'starts_at' => $this->at($time), 'timezone' => 'UTC',
            'request_key' => (string) Str::uuid(), 'terms_revision' => 1, 'name' => 'Mira Patel', 'email' => 'mira@example.org',
        ];
    }
}
