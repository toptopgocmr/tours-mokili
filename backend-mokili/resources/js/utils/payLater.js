// « Reserver maintenant, payer plus tard » : meme regle que le serveur
// (app/Services/Bookings/PayLater.php). 48 h maximum ; vol : au plus tard
// 24 h avant le depart ; trajet : 3 h avant. Trop proche -> null (payer maintenant).
const RULES = { flight: [24, 2], ride: [3, 1] };
const HOUR = 3600 * 1000;

export const payLaterDeadline = (kind, departure) => {
    const [beforeDeparture, minHours] = RULES[kind] ?? RULES.ride;
    let limit = Date.now() + 48 * HOUR;
    const dep = departure ? new Date(String(departure).replace(' ', 'T')).getTime() : NaN;
    if (!Number.isNaN(dep)) limit = Math.min(limit, dep - beforeDeparture * HOUR);
    return limit >= Date.now() + minHours * HOUR ? new Date(limit) : null;
};

export const deadlineText = (d) =>
    d ? new Date(d).toLocaleString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';

/** « 1 j 5 h » / « 3 h 20 » restant avant la date limite. */
export const timeLeft = (d) => {
    const ms = new Date(d).getTime() - Date.now();
    if (!(ms > 0)) return '';
    const h = Math.floor(ms / HOUR);
    const m = Math.floor((ms % HOUR) / 60000);
    return h >= 24 ? `${Math.floor(h / 24)} j ${h % 24} h` : h ? `${h} h ${String(m).padStart(2, '0')}` : `${m} min`;
};
