/** Logo du site : le même que le favicon, pour une identité identique à l'onglet du navigateur. */
export default function BrandMark({ className = "h-8 w-8" }) {
    return <img src="/img/lovatrip.png" alt="" className={`${className} shrink-0 rounded-lg shadow-lg shadow-blue-500/30`} />;
}
