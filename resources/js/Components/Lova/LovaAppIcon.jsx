import { useState } from "react";

/** Icône d'une app Lova : logo, sinon pastille couleur avec monogramme (aussi si l'image ne charge pas). */
export default function LovaAppIcon({ app, size = 46 }) {
    const [broken, setBroken] = useState(false);
    const style = { width: size, height: size };

    if (app.logo && !broken) {
        return (
            <img
                src={app.logo}
                alt=""
                style={style}
                className="shrink-0 rounded-xl object-cover shadow-sm"
                onError={() => setBroken(true)}
            />
        );
    }

    return (
        <span
            aria-hidden="true"
            style={{ ...style, backgroundColor: app.color }}
            className="flex shrink-0 items-center justify-center rounded-xl text-sm font-black text-white shadow-sm"
        >
            {app.monogram}
        </span>
    );
}
