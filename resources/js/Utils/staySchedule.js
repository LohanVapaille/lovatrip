// Aperçu des dates d'étapes. plan() reproduit app/Services/Trips/StaySchedule.php : garder les deux identiques.
const day = (value) => (value ? value.slice(0, 10) : "");
const toUtc = (value) => Date.parse(`${value}T12:00:00Z`);
const nights = (from, to) => Math.round((toUtc(to) - toUtc(from)) / 86400000);
const add = (value, days) => new Date(toUtc(value) + days * 86400000).toISOString().slice(0, 10);

const byDate = (a, b) => a.arrival.localeCompare(b.arrival) || a.departure.localeCompare(b.departure) || a.id - b.id;

export const rangesOf = (stays = []) =>
    stays
        .map((stay) => ({ id: stay.id, name: stay.location_name.split(",")[0].trim(), arrival: day(stay.arrival_date), departure: day(stay.departure_date) }))
        .sort(byDate);

/** Étapes à recaler quand l'étape `id` (null : nouvelle étape) occupe arrival → departure : { id: [arrivée, départ] }. */
export function plan(ranges, id, arrival, departure) {
    const position = id === null ? null : ranges.findIndex((range) => range.id === id);
    const old = position === null ? null : ranges[position];
    const before = [];
    const after = [];

    ranges.forEach((range, index) => {
        if (index === position) return;
        const wasBefore = position === null ? range.arrival < arrival : index < position;
        const isBefore = wasBefore
            ? !(position !== null && departure <= range.arrival)
            : position !== null && arrival >= range.departure && arrival > range.arrival;
        const entry = { ...range, jumped: isBefore !== wasBefore };
        if (isBefore) before.unshift(entry);
        else after.push(entry);
    });

    const changes = {};

    let edgeOld = old?.departure;
    let edge = departure;
    for (const range of after) {
        const linked = !range.jumped && range.arrival === edgeOld;
        if (range.arrival === edge || (range.arrival > edge && !linked)) break;
        const end = edge < range.departure ? range.departure : add(edge, nights(range.arrival, range.departure));
        changes[range.id] = [edge, end];
        [edgeOld, edge] = [range.departure, end];
    }

    edgeOld = old?.arrival;
    edge = arrival;
    for (const range of before) {
        const linked = !range.jumped && range.departure === edgeOld;
        if (range.departure === edge || (range.departure < edge && !linked)) break;
        const begin = edge > range.arrival ? range.arrival : add(edge, -nights(range.arrival, range.departure));
        changes[range.id] = [begin, edge];
        [edgeOld, edge] = [range.arrival, begin];
    }

    return changes;
}

const NOTHING = { stays: [], trip: null, lostTransitions: 0 };

/** Ce qui va bouger autour de l'étape : autres étapes recalées, et dates du voyage s'il doit s'allonger. */
export function previewChanges(trip, id, arrival, departure) {
    if (!arrival || !departure) return NOTHING;
    const ranges = rangesOf(trip.stays);
    const current = ranges.find((range) => range.id === id);
    if (current && current.arrival === arrival && current.departure === departure) return NOTHING;

    const changes = plan(ranges, id, arrival, departure);
    const all = [
        { id: id ?? Infinity, arrival, departure },
        ...ranges.filter((range) => range.id !== id).map((range) => {
            const [from, to] = changes[range.id] || [range.arrival, range.departure];
            return { id: range.id, arrival: from, departure: to };
        }),
    ].sort(byDate);
    const start = [day(trip.start_date), ...all.map((range) => range.arrival)].filter(Boolean).sort()[0];
    const end = [day(trip.end_date), ...all.map((range) => range.departure)].filter(Boolean).sort().at(-1);
    const follows = (transition) => all.some((range, index) => range.id === transition.from_stay_id && all[index + 1]?.id === transition.to_stay_id);

    return {
        stays: ranges.filter((range) => changes[range.id]).map((range) => ({ id: range.id, name: range.name, arrival: changes[range.id][0], departure: changes[range.id][1] })),
        trip: start !== day(trip.start_date) || end !== day(trip.end_date) ? { start, end } : null,
        lostTransitions: (trip.transitions || []).filter((transition) => !follows(transition)).length,
    };
}

/** Dates proposées pour une nouvelle étape : premières nuits libres du voyage, sinon à la suite de la dernière étape. */
export function firstFreeRange(trip) {
    const start = day(trip.start_date);
    const end = day(trip.end_date);
    let cursor = start;
    for (const range of rangesOf(trip.stays)) {
        if (range.arrival > cursor) return [cursor, range.arrival];
        if (range.departure > cursor) cursor = range.departure;
    }
    return cursor < end || !trip.stays?.length ? [cursor, end] : [cursor, ""];
}
