<?php

namespace App\Services\Trips;

use App\Models\Day;
use App\Models\Stay;
use App\Models\Trip;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Dates des étapes : on ne peut pas dormir à deux endroits le même soir, donc changer une étape
 * recale ses voisines, et le voyage s'allonge si besoin. Les activités ne sont jamais perdues.
 *
 * La méthode plan() est reproduite dans resources/js/Utils/staySchedule.js pour l'aperçu : garder les deux identiques.
 */
class StaySchedule
{
    /** Ajoute une étape et raccourcit ou décale celles qui occupaient ces nuits. */
    public function create(Trip $trip, array $attributes): Stay
    {
        return DB::transaction(function () use ($trip, $attributes) {
            $changes = $this->plan($this->ranges($trip), null, $this->day($attributes['arrival_date']), $this->day($attributes['departure_date']));
            $this->apply($trip, $changes);

            $stay = $trip->stays()->create($attributes);
            $stay->generateDays();
            $this->finish($trip);

            return $stay;
        });
    }

    public function update(Stay $stay, array $attributes): void
    {
        DB::transaction(function () use ($stay, $attributes) {
            $trip = $stay->trip;
            $arrival = $this->day($attributes['arrival_date']);
            $departure = $this->day($attributes['departure_date']);
            $changed = [$arrival, $departure] !== [$this->day($stay->arrival_date), $this->day($stay->departure_date)];

            $changes = $changed ? $this->plan($this->ranges($trip), $stay->id, $arrival, $departure) : [];
            $stay->update(collect($attributes)->except(['arrival_date', 'departure_date'])->all());

            if ($changed) {
                $this->apply($trip, [$stay->id => [$arrival, $departure]] + $changes);
                $this->finish($trip);
            }
        });
    }

    /**
     * Nouvelles dates du voyage : même durée, tout le voyage se déplace ; sinon la première et la
     * dernière étape suivent les bords. Une étape qui se retrouverait entièrement dehors bloque le changement.
     */
    public function moveTrip(Trip $trip, string $oldStart, string $oldEnd): void
    {
        [$oldStart, $oldEnd] = [$this->day($oldStart), $this->day($oldEnd)];
        [$start, $end] = [$this->day($trip->start_date), $this->day($trip->end_date)];
        if ([$oldStart, $oldEnd] === [$start, $end]) {
            return;
        }

        $offset = $this->nights($oldStart, $start);
        $moved = $this->nights($oldStart, $oldEnd) === $this->nights($start, $end);
        $changes = [];

        foreach ($this->ranges($trip) as $range) {
            if ($moved) {
                $changes[$range['id']] = [$this->add($range['arrival'], $offset), $this->add($range['departure'], $offset)];
                continue;
            }

            // Étape d'une journée, sans nuit : elle reste à sa date, ramenée dans le voyage si besoin.
            if ($range['arrival'] === $range['departure']) {
                $date = min(max($range['arrival'], $start), $end);
                $changes[$range['id']] = [$date, $date];
                continue;
            }

            $arrival = $range['arrival'] === $oldStart ? $start : max($range['arrival'], $start);
            $departure = $range['departure'] === $oldEnd ? $end : min($range['departure'], $end);

            if ($departure <= $arrival) {
                throw ValidationException::withMessages([
                    'end_date' => 'Ces dates laissent l’étape « ' . $range['name'] . ' » en dehors du voyage. Déplacez-la ou supprimez-la d’abord.',
                ]);
            }
            $changes[$range['id']] = [$arrival, $departure];
        }

        $this->apply($trip, $changes);
    }

    /**
     * Étapes à recaler quand l'étape $id (null : nouvelle étape) occupe $arrival → $departure.
     * Une voisine qui s'enchaînait reste collée ; si elle n'a plus de place, elle se décale avec toutes ses nuits.
     *
     * @param array<int, array{id: int, arrival: string, departure: string}> $ranges étapes triées par date
     * @return array<int, array{0: string, 1: string}> nouvelles dates par id, sans l'étape elle-même
     */
    public function plan(array $ranges, ?int $id, string $arrival, string $departure): array
    {
        $position = $id === null ? null : array_search($id, array_column($ranges, 'id'), true);
        $old = $position === null ? null : $ranges[$position];
        [$before, $after] = [[], []];

        foreach ($ranges as $index => $range) {
            if ($index === $position) {
                continue;
            }
            $wasBefore = $position === null ? $range['arrival'] < $arrival : $index < $position;
            // L'étape modifiée a sauté par-dessus une autre : l'ordre change.
            $isBefore = $wasBefore
                ? !($position !== null && $departure <= $range['arrival'])
                : $position !== null && $arrival >= $range['departure'] && $arrival > $range['arrival'];
            $range['jumped'] = $isBefore !== $wasBefore;
            $isBefore ? array_unshift($before, $range) : $after[] = $range;
        }

        $changes = [];

        [$edgeOld, $edge] = [$old['departure'] ?? null, $departure];
        foreach ($after as $range) {
            $linked = !$range['jumped'] && $range['arrival'] === $edgeOld;
            if ($range['arrival'] === $edge || ($range['arrival'] > $edge && !$linked)) {
                break;
            }
            $end = $edge < $range['departure'] ? $range['departure'] : $this->add($edge, $this->nights($range['arrival'], $range['departure']));
            $changes[$range['id']] = [$edge, $end];
            [$edgeOld, $edge] = [$range['departure'], $end];
        }

        [$edgeOld, $edge] = [$old['arrival'] ?? null, $arrival];
        foreach ($before as $range) {
            $linked = !$range['jumped'] && $range['departure'] === $edgeOld;
            if ($range['departure'] === $edge || ($range['departure'] < $edge && !$linked)) {
                break;
            }
            $begin = $edge > $range['arrival'] ? $range['arrival'] : $this->add($edge, -$this->nights($range['arrival'], $range['departure']));
            $changes[$range['id']] = [$begin, $edge];
            [$edgeOld, $edge] = [$range['arrival'], $begin];
        }

        return $changes;
    }

    /** Supprime les trajets qui ne relient plus deux étapes consécutives. */
    public function pruneTransitions(Trip $trip): void
    {
        $pairs = collect(array_column($this->ranges($trip), 'id'))->sliding(2)->map(fn ($pair) => $pair->values()->implode('-'))->all();

        $trip->transitions()->get()
            ->reject(fn ($transition) => in_array("{$transition->from_stay_id}-{$transition->to_stay_id}", $pairs, true))
            ->each->delete();
    }

    private function apply(Trip $trip, array $changes): void
    {
        $stays = $trip->stays()->get()->keyBy('id');
        foreach ($changes as $id => [$arrival, $departure]) {
            $this->setDates($stays[$id], $arrival, $departure);
        }
    }

    /** Change les dates d'une étape et ses journées, en gardant leur contenu. */
    private function setDates(Stay $stay, string $arrival, string $departure): void
    {
        $offset = $this->nights($this->day($stay->arrival_date), $arrival);
        $sameLength = $this->nights($arrival, $departure) === $this->nights($this->day($stay->arrival_date), $this->day($stay->departure_date));
        if ($sameLength && $offset === 0) {
            return;
        }

        $stay->update(['arrival_date' => $arrival, 'departure_date' => $departure]);
        $days = $stay->days()->get();

        // Étape simplement déplacée : chaque journée suit avec son programme.
        if ($sameLength) {
            $days->each(fn (Day $day) => $day->update(['date' => $this->add($this->day($day->date), $offset)]));
        }

        $byDate = $days->keyBy(fn (Day $day) => $this->day($day->date));
        $kept = collect(CarbonPeriod::create($arrival, $departure))->values()->map(function ($date, $index) use ($stay, $byDate) {
            $day = $byDate[$date->toDateString()] ?? $stay->days()->make(['date' => $date->toDateString()]);
            $day->day_number = $index + 1;
            $day->save();

            return $day;
        });

        // Journée retirée : son contenu passe sur la journée conservée la plus proche.
        foreach ($days->reject(fn (Day $day) => $kept->contains('id', $day->id)) as $day) {
            $this->moveContent($day, $this->day($day->date) < $arrival ? $kept->first() : $kept->last());
            $day->delete();
        }
    }

    private function moveContent(Day $from, Day $to): void
    {
        foreach ($from->activities()->get()->groupBy('period') as $period => $activities) {
            $order = (int) $to->activities()->where('period', $period)->max('order_index');
            $activities->each(function ($activity) use ($to, &$order) {
                $activity->update(['day_id' => $to->id, 'order_index' => ++$order]);
            });
        }

        $position = $to->blocks()->max('position') ?? -1;
        $from->blocks()->get()->each(function ($block) use ($to, &$position) {
            $block->update(['day_id' => $to->id, 'position' => ++$position]);
        });

        if ($from->notes) {
            $to->update(['notes' => trim($to->notes . "\n" . $from->notes)]);
        }
    }

    /** Le voyage s'allonge pour contenir toutes ses étapes ; il ne raccourcit jamais tout seul. */
    private function finish(Trip $trip): void
    {
        $this->pruneTransitions($trip);

        $ranges = $this->ranges($trip);
        $start = min($this->day($trip->start_date), ...array_column($ranges, 'arrival'));
        $end = max($this->day($trip->end_date), ...array_column($ranges, 'departure'));

        if ([$start, $end] !== [$this->day($trip->start_date), $this->day($trip->end_date)]) {
            $trip->update(['start_date' => $start, 'end_date' => $end]);
            if ($trip->isPublished()) {
                rescue(fn () => app(TripPublication::class)->publish($trip->fresh()), report: true);
            }
        }
    }

    private function ranges(Trip $trip): array
    {
        return $trip->stays()->orderBy('departure_date')->orderBy('id')->get()->map(fn (Stay $stay) => [
            'id' => $stay->id,
            'name' => trim(explode(',', $stay->location_name)[0]),
            'arrival' => $this->day($stay->arrival_date),
            'departure' => $this->day($stay->departure_date),
        ])->all();
    }

    private function nights(string $from, string $to): int
    {
        return (int) round(Carbon::parse($from, 'UTC')->diffInDays(Carbon::parse($to, 'UTC'), false));
    }

    private function add(string $date, int $days): string
    {
        return Carbon::parse($date, 'UTC')->addDays($days)->toDateString();
    }

    private function day($value): string
    {
        return Carbon::parse($value)->toDateString();
    }
}
