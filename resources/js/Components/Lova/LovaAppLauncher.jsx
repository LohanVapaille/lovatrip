import { useEffect, useRef, useState } from "react";
import LovaAppIcon from "@/Components/Lova/LovaAppIcon";
import { LOVA_HOME_URL } from "@/Constants/lova";
import { useLovaApps } from "@/Utils/lovaApps";

function GridIcon({ className = "h-5 w-5" }) {
    const dots = [5, 12, 19];
    return (
        <svg viewBox="0 0 24 24" className={className} fill="currentColor" aria-hidden="true">
            {dots.map((y) => dots.map((x) => <circle key={`${x}-${y}`} cx={x} cy={y} r="2.2" />))}
        </svg>
    );
}

function AppTile({ app, onClose }) {
    const body = (
        <>
            <LovaAppIcon app={app} />
            <span className="mt-2 line-clamp-1 text-xs font-bold text-slate-800 dark:text-slate-100">{app.name}</span>
            {app.description && (
                <span className="mt-0.5 line-clamp-2 text-[10px] leading-tight text-slate-500 dark:text-slate-400">{app.description}</span>
            )}
            {!app.current && !app.available && app.statusLabel && (
                <span className="mt-1 rounded-full bg-slate-200 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-slate-600 dark:bg-slate-700 dark:text-slate-300">
                    {app.statusLabel}
                </span>
            )}
        </>
    );
    const base = "flex flex-col items-center rounded-2xl px-1.5 py-3 text-center transition";

    if (app.current) {
        return (
            <button
                type="button"
                onClick={onClose}
                aria-current="page"
                title={`${app.name} (application actuelle)`}
                className={`${base} bg-indigo-50 ring-1 ring-indigo-200 dark:bg-indigo-500/15 dark:ring-indigo-500/40`}
            >
                {body}
            </button>
        );
    }

    if (app.available) {
        return (
            <a href={app.url} target="_blank" rel="noopener" onClick={onClose} className={`${base} hover:bg-slate-100 dark:hover:bg-slate-700/60`}>
                {body}
            </a>
        );
    }

    return (
        <div aria-disabled="true" title={app.statusLabel || "Bientôt"} className={`${base} cursor-not-allowed opacity-[.55]`}>
            {body}
        </div>
    );
}

/** Lanceur d'applications Lova (icône grille 9 points). */
export default function LovaAppLauncher({ buttonClassName = "" }) {
    const apps = useLovaApps();
    const [open, setOpen] = useState(false);
    const rootRef = useRef(null);
    const close = () => setOpen(false);

    useEffect(() => {
        if (!open) return undefined;
        const onPointer = (e) => {
            if (rootRef.current && !rootRef.current.contains(e.target)) setOpen(false);
        };
        const onKey = (e) => {
            if (e.key === "Escape") setOpen(false);
        };
        document.addEventListener("mousedown", onPointer);
        document.addEventListener("touchstart", onPointer);
        document.addEventListener("keydown", onKey);
        return () => {
            document.removeEventListener("mousedown", onPointer);
            document.removeEventListener("touchstart", onPointer);
            document.removeEventListener("keydown", onKey);
        };
    }, [open]);

    return (
        <div ref={rootRef} className="relative">
            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-haspopup="true"
                aria-expanded={open}
                aria-label="Applications Lova"
                title="Applications Lova"
                className={`flex h-9 w-9 items-center justify-center rounded-full transition ${open ? "bg-white/15 text-white" : "text-slate-300 hover:bg-white/10 hover:text-white"} ${buttonClassName}`}
            >
                <GridIcon />
            </button>

            {open && (
                <div
                    role="dialog"
                    aria-label="Applications Lova"
                    className="absolute right-0 top-full z-50 mt-3 w-[min(340px,calc(100vw-2rem))] overflow-hidden rounded-3xl border border-slate-200 bg-white text-slate-900 shadow-2xl dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                >
                    <div className="border-b border-slate-100 px-5 py-4 dark:border-slate-700">
                        <p className="text-sm font-black">Applications Lova</p>
                        <p className="text-xs text-slate-500 dark:text-slate-400">Un compte, tous vos outils</p>
                    </div>
                    <div className="grid max-h-[60vh] grid-cols-3 gap-1 overflow-y-auto p-3">
                        {apps.map((app) => (
                            <AppTile key={app.slug} app={app} onClose={close} />
                        ))}
                    </div>
                    <a
                        href={LOVA_HOME_URL}
                        target="_blank"
                        rel="noopener"
                        onClick={close}
                        className="block border-t border-slate-100 px-5 py-3 text-center text-xs font-semibold text-indigo-600 hover:bg-slate-50 dark:border-slate-700 dark:text-indigo-300 dark:hover:bg-slate-700/50"
                    >
                        Découvrir l'écosystème Lova →
                    </a>
                </div>
            )}
        </div>
    );
}
