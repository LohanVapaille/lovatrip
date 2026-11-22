import { APP_NAME, LOVA_HOME_URL } from "@/Constants/lova";
import { useLovaApps } from "@/Utils/lovaApps";

/** Mention de l'écosystème + liens vers les autres applications Lova disponibles. */
export default function LovaFooter() {
    const others = useLovaApps().filter((app) => !app.current && app.available);
    const link = "font-semibold text-slate-600 hover:text-indigo-600 dark:text-slate-300";

    return (
        <div className="mx-auto mt-6 flex max-w-7xl flex-col items-center justify-between gap-3 border-t border-slate-200 pt-6 dark:border-slate-800 md:flex-row">
            <p>
                {APP_NAME} — une application{" "}
                <a href={LOVA_HOME_URL} target="_blank" rel="noopener" className={link}>Lova</a>, conçue par{" "}
                <a href={LOVA_HOME_URL} target="_blank" rel="noopener" className={link}>Lovaweb</a>
            </p>
            {others.length > 0 && (
                <nav aria-label="Autres applications Lova" className="flex flex-wrap justify-center gap-x-4 gap-y-2">
                    {others.map((app) => (
                        <a key={app.slug} href={app.url} target="_blank" rel="noopener" className={link}>
                            {app.name}
                        </a>
                    ))}
                </nav>
            )}
        </div>
    );
}
