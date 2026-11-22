import { useEffect, useState } from "react";
import { APP_SLUG, LOVA_API_URL, LOVA_APPS_FALLBACK } from "@/Constants/lova";

const CACHE_KEY = "lova:apps:v1";
const CACHE_TTL = 10 * 60 * 1000; // 10 min

/** Forme utilisée par les composants, à partir d'une entrée brute de l'API. */
export function normalizeLovaApp(app) {
    return {
        slug: app.slug,
        name: app.name,
        url: app.url || null,
        logo: app.logo_url || null,
        color: app.accent_color || "#4f46e5",
        monogram: app.monogram || (app.name || "?").slice(0, 2),
        description: app.tagline || app.category || "",
        statusLabel: app.status_label || "",
        available: Boolean(app.is_available && app.url),
        current: app.slug === APP_SLUG,
    };
}

const normalizeAll = (list) => (Array.isArray(list) ? list.filter((a) => a && a.slug).map(normalizeLovaApp) : []);

function readCache() {
    try {
        const raw = window.localStorage.getItem(CACHE_KEY);
        if (!raw) return null;
        const parsed = JSON.parse(raw);
        return parsed && Array.isArray(parsed.apps) ? parsed : null;
    } catch {
        return null;
    }
}

function writeCache(apps) {
    try {
        window.localStorage.setItem(CACHE_KEY, JSON.stringify({ at: Date.now(), apps }));
    } catch {
        // Stockage indisponible (navigation privée, quota…) : on s'en passe.
    }
}

// Une seule requête partagée par tous les composants de la page.
let inflight = null;

function fetchLovaApps() {
    if (!inflight) {
        inflight = fetch(`${LOVA_API_URL}/api/lova-apps`, { headers: { Accept: "application/json" } })
            .then((res) => {
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                return res.json();
            })
            .then((json) => {
                const apps = Array.isArray(json?.data) ? json.data : null;
                if (!apps) throw new Error("Réponse inattendue");
                writeCache(apps);
                return apps;
            })
            .catch((error) => {
                console.warn("[Lova] Impossible de charger la liste des applications :", error);
                inflight = null; // on retentera au prochain montage
                return null;
            });
    }
    return inflight;
}

/** Applications Lova (normalisées) : cache, sinon liste de secours, puis rafraîchies depuis l'API. */
export function useLovaApps() {
    const [apps, setApps] = useState(() => normalizeAll(readCache()?.apps ?? LOVA_APPS_FALLBACK));

    useEffect(() => {
        const cached = readCache();
        if (cached && Date.now() - cached.at < CACHE_TTL) return undefined;

        let alive = true;
        fetchLovaApps().then((raw) => {
            if (alive && raw) setApps(normalizeAll(raw));
        });
        return () => {
            alive = false;
        };
    }, []);

    return apps;
}
