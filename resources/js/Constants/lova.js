/**
 * Écosystème Lova : configuration centrale du lanceur d'applications et du footer.
 * La liste des apps vient de l'API publique de Lovaweb (table `lova_apps`, gérée dans son back-office).
 */

/** Slug de CETTE application dans la table `lova_apps`. */
export const APP_SLUG = "lovatrips";

/** Nom affiché de cette application (footer). */
export const APP_NAME = "LovaTrip";

/** Site vitrine de l'écosystème. */
export const LOVA_HOME_URL = "https://lovaweb.fr";

/**
 * Racine de l'API Lovaweb, sans slash final (VITE_LOVA_API_URL, défaut : production).
 * Garde-fou : une URL locale n'est jamais utilisée dans un build de production
 * (VITE_* est figé au build : un `npm run build` avec le .env local l'aurait embarquée).
 */
const configuredApiUrl = import.meta.env.VITE_LOVA_API_URL || "";
const isLocalUrl = /^https?:\/\/(localhost|127\.0\.0\.1)(?=[:/]|$)/i.test(configuredApiUrl);
export const LOVA_API_URL = (
    configuredApiUrl && !(import.meta.env.PROD && isLocalUrl) ? configuredApiUrl : "https://lovaweb.fr"
).replace(/\/+$/, "");

/**
 * Liste de secours, au même format que GET /api/lova-apps, utilisée tant que l'API
 * n'a jamais répondu (premier chargement hors ligne, API indisponible…).
 */
export const LOVA_APPS_FALLBACK = [
    {
        slug: "lovatrips",
        name: "LovaTrip",
        tagline: "Organiser son voyage rapidement avec l'IA",
        category: "Voyage",
        url: "https://lovatrip.com",
        logo_url: "/img/lovatrip.png",
        accent_color: "#4f46e5",
        monogram: "Tr",
        status: "beta",
        status_label: "Bêta",
        is_available: true,
        is_featured: false,
        has_ai: true,
        features: ["IA intégrée"],
    },
    {
        slug: "lovaweb",
        name: "Lovaweb",
        tagline: "Créer son site web",
        category: "Service",
        url: "https://lovaweb.fr",
        logo_url: null,
        accent_color: "#4f46e5",
        monogram: "We",
        status: "live",
        status_label: "Disponible",
        is_available: true,
        is_featured: false,
        has_ai: false,
        features: ["Service"],
    },
    {
        slug: "lovatasks",
        name: "LovaTasks",
        tagline: null,
        category: "Productivité",
        url: "https://lohanvapaille.github.io/tasks-list/",
        logo_url: null,
        accent_color: "#e6a047",
        monogram: "Ta",
        status: "beta",
        status_label: "Bêta",
        is_available: true,
        is_featured: false,
        has_ai: false,
        features: ["Organisation", "Instantané"],
    },
];
