// Logo Breeze remplacé par celui du site (favicon), pour les mises en page qui l'utilisent encore.
export default function ApplicationLogo({ className = "" }) {
    return <img src="/img/lovatrip.png" alt="LovaTrip" className={`${className} rounded-lg object-contain`} />;
}
