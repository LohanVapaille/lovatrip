import { useMemo } from "react";
import { useForm } from "@inertiajs/react";
import { ArrowRight, Edit3, MapPin, X } from "lucide-react";
import DateRangePicker from "@/Components/DateRangePicker";
import LocationSearchInput from "@/Components/Itinerary/LocationSearchInput";
import { formatDay } from "@/Utils/stays";
import { firstFreeRange, previewChanges } from "@/Utils/staySchedule";

/** Ce que l'enregistrement va recaler autour de l'étape ; rien ne s'affiche si rien ne bouge. */
function Adjustments({ changes }) {
    const rows = [
        ...changes.stays.map((stay) => [stay.id, stay.name, stay.arrival, stay.departure]),
        ...(changes.trip ? [["trip", "Voyage", changes.trip.start, changes.trip.end]] : []),
    ];
    if (!rows.length && !changes.lostTransitions) return null;

    return (
        <div className="rounded-xl bg-indigo-50 px-3 py-2.5 text-xs text-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-200" aria-live="polite">
            {rows.length > 0 && <p className="font-bold">Ajusté automatiquement</p>}
            {rows.map(([key, name, from, to]) => (
                <p key={key} className="mt-1 flex items-center justify-between gap-3">
                    <span className="truncate">{name}</span>
                    <span className="inline-flex shrink-0 items-center gap-1 font-semibold">{formatDay(from)} <ArrowRight className="h-3 w-3" /> {formatDay(to)}</span>
                </p>
            ))}
            {changes.lostTransitions > 0 && <p className="mt-1">L’ordre des étapes change : {changes.lostTransitions > 1 ? `${changes.lostTransitions} trajets seront supprimés` : "1 trajet sera supprimé"}.</p>}
        </div>
    );
}

// Création (sans `stay`) ou modification d'une étape du voyage.
export default function StayModal({ trip, stay = null, onClose }) {
    const [freeArrival, freeDeparture] = useMemo(() => firstFreeRange(trip), []);
    const { data, setData, post, put, processing, errors } = useForm({
        location_name: stay?.location_name || "",
        latitude: stay?.latitude ?? null,
        longitude: stay?.longitude ?? null,
        arrival_date: stay ? stay.arrival_date : freeArrival,
        departure_date: stay ? stay.departure_date : freeDeparture,
    });
    const changes = useMemo(
        () => previewChanges(trip, stay?.id ?? null, data.arrival_date, data.departure_date),
        [trip, stay, data.arrival_date, data.departure_date],
    );
    const located = data.latitude !== null && data.longitude !== null;
    const Icon = stay ? Edit3 : MapPin;

    const submit = (event) => {
        event.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (stay) put(route("stays.update", stay.id), options);
        else post(route("stays.store", trip.id), options);
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-sm">
            <div className="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-2xl dark:border-slate-700 dark:bg-slate-800">
                <div className="mb-6 flex items-center justify-between border-b border-slate-100 pb-4 dark:border-slate-700">
                    <div className="flex items-center gap-3">
                        <div className="rounded-xl bg-indigo-50 p-2.5 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-400">
                            <Icon className="h-6 w-6" />
                        </div>
                        <h3 className="text-lg font-bold text-slate-900 dark:text-white">{stay ? "Modifier l’étape" : "Nouvelle étape"}</h3>
                    </div>
                    <button type="button" onClick={onClose} aria-label="Fermer" className="text-slate-400 hover:text-slate-600 dark:hover:text-white">
                        <X className="h-5 w-5" />
                    </button>
                </div>

                <form onSubmit={submit} className="space-y-4">
                    <div>
                        <label className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Destination / Adresse</label>
                        <LocationSearchInput
                            value={data.location_name}
                            onChange={(value) => setData((current) => ({ ...current, location_name: value, latitude: null, longitude: null }))}
                            onSelectLocation={({ name, latitude, longitude }) => setData((current) => ({ ...current, location_name: name, latitude, longitude }))}
                        />
                        {data.location_name && !located && <p className="mt-1 text-xs text-slate-500">Choisissez une suggestion de la liste pour placer l’étape sur la carte.</p>}
                        {errors.location_name && <p className="mt-1 text-xs text-red-500">{errors.location_name}</p>}
                    </div>

                    <div>
                        <DateRangePicker
                            startDate={data.arrival_date}
                            endDate={data.departure_date}
                            onChange={(arrival_date, departure_date) => setData((current) => ({ ...current, arrival_date, departure_date }))}
                        />
                        <p className="mt-1.5 text-[11px] text-slate-400">Dates libres : les étapes voisines et la durée du voyage s’adaptent.</p>
                        {(errors.arrival_date || errors.departure_date) && <p className="mt-1 text-xs text-red-500">{errors.arrival_date || errors.departure_date}</p>}
                    </div>

                    <Adjustments changes={changes} />

                    <div className="mt-8 flex items-center justify-end gap-3 border-t border-slate-100 pt-4 dark:border-slate-700">
                        <button type="button" onClick={onClose} className="px-4 py-2 text-xs font-semibold text-slate-500 transition hover:text-slate-800 dark:hover:text-white">
                            Annuler
                        </button>
                        <button
                            type="submit"
                            disabled={processing || !located || !data.arrival_date || !data.departure_date}
                            className="rounded-xl bg-indigo-600 px-5 py-2.5 text-xs font-bold text-white shadow-md transition hover:bg-indigo-700 disabled:opacity-50"
                        >
                            {processing ? "Enregistrement…" : stay ? "Enregistrer" : "Ajouter au voyage"}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
