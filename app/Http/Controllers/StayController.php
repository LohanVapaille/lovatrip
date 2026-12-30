<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Models\Stay;
use App\Services\Trips\StaySchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class StayController extends Controller
{
    private const RULES = [
        'location_name' => 'required|string|max:191',
        'latitude' => 'required|numeric',
        'longitude' => 'required|numeric',
        'arrival_date' => 'required|date',
        'departure_date' => 'required|date|after_or_equal:arrival_date',
        'notes' => 'nullable|string',
    ];

    // Les étapes voisines et les dates du voyage se recalent autour de l'étape : voir StaySchedule.
    public function store(Request $request, Trip $trip, StaySchedule $schedule)
    {
        $schedule->create($trip, $request->validate(self::RULES));

        return back();
    }

    public function update(Request $request, Stay $stay, StaySchedule $schedule)
    {
        $schedule->update($stay, $request->validate(self::RULES));

        return back();
    }

    /**
     * Réorganise les étapes : elles s'enchaînent dans le nouvel ordre à partir de la première date
     * du voyage, chacune garde son nombre de nuits et ses journées (activités comprises) suivent.
     * Les trajets qui ne relient plus deux étapes consécutives sont supprimés.
     */
    public function reorder(Request $request, Trip $trip)
    {
        $stays = $trip->stays()->orderBy('arrival_date')->orderBy('departure_date')->get();

        $validated = $request->validate([
            'stays' => ['required', 'array', 'size:' . $stays->count()],
            'stays.*' => ['required', 'integer', 'distinct'],
        ]);

        $order = array_map('intval', $validated['stays']);
        abort_unless(
            collect($order)->sort()->values()->all() === $stays->pluck('id')->sort()->values()->all(),
            422,
            'La liste des étapes ne correspond pas au voyage.'
        );

        $byId = $stays->keyBy('id');
        $cursor = Carbon::parse($stays->first()->arrival_date)->startOfDay();

        DB::transaction(function () use ($trip, $order, $byId, &$cursor) {
            foreach ($order as $id) {
                $stay = $byId[$id];
                $arrival = Carbon::parse($stay->arrival_date)->startOfDay();
                $nights = (int) $arrival->diffInDays(Carbon::parse($stay->departure_date)->startOfDay());
                $offset = (int) $arrival->diffInDays($cursor, false);

                if ($offset !== 0) {
                    foreach ($stay->days()->get() as $day) {
                        $day->update(['date' => Carbon::parse($day->date)->addDays($offset)->toDateString()]);
                    }
                    $stay->update([
                        'arrival_date' => $cursor->toDateString(),
                        'departure_date' => $cursor->copy()->addDays($nights)->toDateString(),
                    ]);
                }

                $cursor = $cursor->copy()->addDays($nights);
            }

            app(StaySchedule::class)->pruneTransitions($trip);
        });

        return back();
    }

    public function destroy(Stay $stay)
    {
        // Les jours, activités et trajets liés sont supprimés en cascade.
        $stay->delete();

        return back();
    }
}
