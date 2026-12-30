<?php

namespace Tests\Feature;

use App\Models\Stay;
use App\Models\StayTransition;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StayScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Trip $trip;
    private Stay $corsica;
    private Stay $morocco;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->trip = Trip::create(['title' => 'Été', 'start_date' => '2027-08-26', 'end_date' => '2027-09-05', 'user_id' => $this->user->id]);
        $this->corsica = $this->stay('Corse', '2027-08-26', '2027-08-30');
        $this->morocco = $this->stay('Maroc', '2027-08-30', '2027-09-05');
    }

    private function stay(string $name, string $arrival, string $departure): Stay
    {
        $stay = $this->trip->stays()->create(['location_name' => $name, 'latitude' => 42, 'longitude' => 9, 'arrival_date' => $arrival, 'departure_date' => $departure]);
        $stay->generateDays();

        return $stay;
    }

    private function change(Stay $stay, string $arrival, string $departure): void
    {
        $this->actingAs($this->user)->put(route('stays.update', $stay), [
            'location_name' => $stay->location_name, 'latitude' => 42, 'longitude' => 9,
            'arrival_date' => $arrival, 'departure_date' => $departure,
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function assertDates(Stay $stay, string $arrival, string $departure): void
    {
        $stay = $stay->fresh();
        $this->assertSame([$arrival, $departure], [Carbon::parse($stay->arrival_date)->toDateString(), Carbon::parse($stay->departure_date)->toDateString()]);

        // Une journée par date, numérotée dans l'ordre.
        $days = $stay->days()->get();
        $nights = (int) Carbon::parse($arrival)->diffInDays(Carbon::parse($departure));
        $this->assertSame(range(1, $nights + 1), $days->pluck('day_number')->map(fn ($number) => (int) $number)->all());
        $this->assertSame([$arrival, $departure], [Carbon::parse($days->first()->date)->toDateString(), Carbon::parse($days->last()->date)->toDateString()]);
    }

    private function assertTrip(string $start, string $end): void
    {
        $trip = $this->trip->fresh();
        $this->assertSame([$start, $end], [Carbon::parse($trip->start_date)->toDateString(), Carbon::parse($trip->end_date)->toDateString()]);
    }

    public function test_the_next_stay_starts_when_the_extended_one_ends(): void
    {
        $activity = $this->morocco->days()->first()->activities()->create(['title' => 'Souk', 'period' => 'matin']);

        $this->change($this->corsica, '2027-08-26', '2027-08-31');

        $this->assertDates($this->corsica, '2027-08-26', '2027-08-31');
        $this->assertDates($this->morocco, '2027-08-31', '2027-09-05');
        $this->assertTrip('2027-08-26', '2027-09-05');
        // La journée du 30 a disparu du Maroc, pas son activité.
        $this->assertSame('2027-08-31', Carbon::parse($activity->fresh()->day->date)->toDateString());
    }

    public function test_stays_remain_chained_when_one_gets_shorter(): void
    {
        $this->change($this->corsica, '2027-08-26', '2027-08-28');
        $this->assertDates($this->morocco, '2027-08-28', '2027-09-05');

        $this->change($this->morocco, '2027-08-29', '2027-09-05');
        $this->assertDates($this->corsica, '2027-08-26', '2027-08-29');
    }

    public function test_the_trip_grows_with_its_stays(): void
    {
        $this->change($this->morocco, '2027-08-30', '2027-09-08');
        $this->assertTrip('2027-08-26', '2027-09-08');

        $this->change($this->corsica, '2027-08-24', '2027-08-30');
        $this->assertTrip('2027-08-24', '2027-09-08');
    }

    public function test_a_stay_without_room_left_is_pushed_with_all_its_nights(): void
    {
        $activity = $this->morocco->days()->first()->activities()->create(['title' => 'Souk', 'period' => 'matin']);

        $this->change($this->corsica, '2027-08-26', '2027-09-06');

        $this->assertDates($this->morocco, '2027-09-06', '2027-09-12');
        $this->assertTrip('2027-08-26', '2027-09-12');
        $this->assertSame('2027-09-06', Carbon::parse($activity->fresh()->day->date)->toDateString());
    }

    public function test_moving_a_stay_past_another_changes_the_order_and_drops_the_route(): void
    {
        StayTransition::create(['trip_id' => $this->trip->id, 'from_stay_id' => $this->corsica->id, 'to_stay_id' => $this->morocco->id, 'transport_mode' => 'flight']);

        $this->change($this->corsica, '2027-09-05', '2027-09-09');

        $this->assertDates($this->morocco, '2027-08-30', '2027-09-05');
        $this->assertTrip('2027-08-26', '2027-09-09');
        $this->assertSame(0, $this->trip->transitions()->count());
    }

    public function test_changing_only_the_place_keeps_every_date_and_route(): void
    {
        StayTransition::create(['trip_id' => $this->trip->id, 'from_stay_id' => $this->corsica->id, 'to_stay_id' => $this->morocco->id, 'transport_mode' => 'flight']);
        $this->corsica->location_name = 'Ajaccio';

        $this->change($this->corsica, '2027-08-26', '2027-08-30');

        $this->assertSame('Ajaccio', $this->corsica->fresh()->location_name);
        $this->assertDates($this->morocco, '2027-08-30', '2027-09-05');
        $this->assertSame(1, $this->trip->transitions()->count());
    }

    public function test_a_new_stay_makes_room_for_itself(): void
    {
        $this->actingAs($this->user)->post(route('stays.store', $this->trip), [
            'location_name' => 'Madrid', 'latitude' => 40, 'longitude' => -3, 'arrival_date' => '2027-08-29', 'departure_date' => '2027-09-01',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDates($this->corsica, '2027-08-26', '2027-08-29');
        $this->assertDates($this->trip->stays()->where('location_name', 'Madrid')->first(), '2027-08-29', '2027-09-01');
        $this->assertDates($this->morocco, '2027-09-01', '2027-09-05');
    }

    private function changeTrip(string $start, string $end)
    {
        return $this->actingAs($this->user)->put(route('trips.update', $this->trip), ['title' => 'Été', 'start_date' => $start, 'end_date' => $end]);
    }

    public function test_moving_the_trip_moves_every_stay(): void
    {
        $this->changeTrip('2027-09-02', '2027-09-12')->assertSessionHasNoErrors();

        $this->assertDates($this->corsica, '2027-09-02', '2027-09-06');
        $this->assertDates($this->morocco, '2027-09-06', '2027-09-12');
    }

    public function test_resizing_the_trip_adjusts_its_first_and_last_stays(): void
    {
        $this->changeTrip('2027-08-25', '2027-09-03')->assertSessionHasNoErrors();

        $this->assertDates($this->corsica, '2027-08-25', '2027-08-30');
        $this->assertDates($this->morocco, '2027-08-30', '2027-09-03');
    }

    public function test_the_trip_cannot_leave_a_stay_outside(): void
    {
        $this->changeTrip('2027-08-26', '2027-08-29')->assertSessionHasErrors('end_date');

        $this->assertTrip('2027-08-26', '2027-09-05');
        $this->assertDates($this->morocco, '2027-08-30', '2027-09-05');
    }
}
