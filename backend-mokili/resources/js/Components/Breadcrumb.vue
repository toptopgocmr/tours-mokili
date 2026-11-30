<script setup>
// Fil d'Ariane de tout le site (« Accueil › Voyage › Vols › … »,
// « Accueil › Logement › Brazzaville › … », etc.), calcule depuis l'adresse
// de la page et ses donnees : il apparait sur toutes les pages publiques
// sans rien ajouter dans chaque page. Rien sur la page d'accueil.
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();

const HOME = { label: 'Accueil', href: '/' };
const enc = encodeURIComponent;
const humanize = (s) => decodeURIComponent(String(s ?? '')).replace(/-/g, ' ').replace(/^./, (c) => c.toUpperCase());

// ---------- VOYAGE ----------
const RIDE_MODES = { train: 'Trains', bus: 'Bus', canot: 'Canots rapides', bateau: 'Bateaux', taxi: 'Taxis', voiture: 'Voiture / 4x4' };
const VOYAGE = { label: 'Voyage', href: '/voyage?type=vol' };
const VOLS = { label: 'Vols', href: '/voyage?type=vol' };
const RIDES = { label: 'Trains, bus et canots', href: '/voyage?type=circuit' };

const voyage = (seg, q, p) => {
    const list = [VOYAGE];
    if (seg.length === 1) {
        const type = q.get('type') ?? '';
        if (type === 'vol') list.push(VOLS);
        else if (type === 'circuit') {
            list.push(RIDES);
            if (RIDE_MODES[q.get('mode')]) list.push({ label: RIDE_MODES[q.get('mode')], href: `/voyage?type=circuit&mode=${q.get('mode')}` });
            if (q.get('from') || q.get('destination')) list.push({ label: `${q.get('from') || 'Partout'} → ${q.get('destination') || 'Partout'}` });
        } else list.push({ label: 'Toutes les offres', href: '/voyage' });
    } else if (seg[1] === 'vols') {
        list.push(VOLS);
        const sub = seg[2];
        if (sub === 'horaires') list.push({ label: 'Programme des vols' });
        else if (sub === 'resultats' || sub === 'recherche') list.push({ label: 'Resultats' });
        else if (sub === 'offres') list.push({ label: 'Passagers' });
        else if (sub === 'mes-billets') list.push({ label: 'Mes billets' });
        else if (sub === 'dossiers') {
            const ref = p.dossier?.reference ?? p.booking?.reference;
            list.push({ label: 'Mes billets', href: '/voyage/vols/mes-billets' }, { label: ref ? `Dossier ${ref}` : 'Dossier', href: `/voyage/vols/dossiers/${seg[3]}` });
            if (seg[4] === 'document') list.push({ label: { recu: 'Recu', confirmation: 'Confirmation', billet: 'Billet' }[seg[5]] ?? 'Document' });
        }
    } else if (seg[1] === 'trajets') {
        list.push(RIDES);
        if (seg[2] === 'horaires') list.push({ label: 'Programme des departs' });
    } else {
        const offer = p.offer;
        list.push(offer?.type === 'vol' ? VOLS : RIDES);
        if (offer?.transport_mode && RIDE_MODES[offer.transport_mode]) list.push({ label: RIDE_MODES[offer.transport_mode], href: `/voyage?type=circuit&mode=${offer.transport_mode}` });
        list.push({ label: offer?.title ?? humanize(seg[1]) });
    }
    return list;
};

// ---------- LOGEMENT ----------
const logement = (seg, q, p) => {
    const list = [{ label: 'Logement', href: '/logement' }];
    if (seg.length === 1) {
        if (q.get('city')) list.push({ label: q.get('city') });
    } else {
        const l = p.listing;
        if (l?.city) list.push({ label: l.city, href: `/logement?city=${enc(l.city)}` });
        list.push({ label: l?.title ?? humanize(seg[1]) });
    }
    return list;
};

// ---------- VOITURE ----------
const VOITURE_TYPES = { location: 'Location', vente: 'Voitures a vendre', mecanique: 'Mecanique & entretien', parking: 'Parking, gardiennage & lavage', taxi: 'Taxis & VTC' };
const voiture = (seg, q, p) => {
    const list = [{ label: 'Voiture', href: '/voiture' }];
    if (seg.length === 1) {
        const t = q.get('type');
        if (VOITURE_TYPES[t]) list.push({ label: VOITURE_TYPES[t], href: `/voiture?type=${t}` });
        if (q.get('city')) list.push({ label: q.get('city') });
    } else if (seg[1] === 'comparer') {
        list.push({ label: VOITURE_TYPES.vente, href: '/voiture?type=vente' }, { label: 'Comparer' });
    } else {
        const v = p.vehicle;
        if (v?.offer_type) list.push({ label: v.offer_type_label ?? VOITURE_TYPES[v.offer_type] ?? humanize(v.offer_type), href: `/voiture?type=${v.offer_type}` });
        list.push({ label: v?.title ?? humanize(seg[1]) });
    }
    return list;
};

// ---------- TOURISME (pages /tourisme et /divertissement) ----------
const TOURISME = { label: 'Tourisme', href: '/tourisme' };
const CONGO = { label: 'Congo-Brazzaville', href: '/divertissement' };
const tourismTab = (key, p) => p.tabs?.[key] ?? p.catalogue?.tourisme?.tabs?.[key]?.label ?? humanize(key);
const EVENT_TAB = { concert: 'concerts', spectacle: 'concerts', cinema: 'cinema' };

const tourisme = (seg, q, p) => {
    const list = [TOURISME];
    if (seg[1] === 'pays') list.push({ label: p.country?.name ?? humanize(seg[2]) });
    else if (seg[1] === 'monde') {
        list.push({ label: p.country?.name ?? 'Le monde', href: p.country ? null : '/tourisme/monde' });
        if (!p.country && q.get('ville')) list.push({ label: q.get('ville') });
    }
    return list;
};

const divertissement = (seg, q, p) => {
    const list = [TOURISME, CONGO];
    if (seg.length === 1) {
        if (q.get('tab')) list.push({ label: tourismTab(q.get('tab'), p), href: `/divertissement?tab=${q.get('tab')}` });
    } else if (seg[1] === 'parcs') {
        list.push({ label: tourismTab('parcs', p), href: '/divertissement?tab=parcs' }, { label: p.park?.name ?? humanize(seg[2]) });
    } else {
        const e = p.event;
        const tab = EVENT_TAB[e?.category];
        if (tab) list.push({ label: tourismTab(tab, p), href: `/divertissement?tab=${tab}` });
        if (p.venue) list.push({ label: p.venue.name, href: `/partenaires/${p.venue.slug}#programme` });
        list.push({ label: e?.title ?? humanize(seg[1]) });
    }
    return list;
};

// ---------- MARKETPLACE ----------
const marketplace = (seg, q, p) => {
    const cats = p.catalogue?.marketplace?.categories ?? {};
    const list = [{ label: 'Marketplace', href: '/marketplace' }];
    if (seg.length === 1) {
        if (cats[q.get('category')]) list.push({ label: cats[q.get('category')] });
        else if (q.get('q')) list.push({ label: `« ${q.get('q')} »` });
    } else if (seg[1] === 'deposer') list.push({ label: 'Deposer une annonce' });
    else if (seg[1] === 'mes-annonces') list.push({ label: 'Mes annonces' });
    else if (seg[1] === 'annonce') list.push({ label: 'Mes annonces', href: '/marketplace/mes-annonces' }, { label: 'Modifier l\'annonce' });
    else {
        const pr = p.product;
        if (cats[pr?.category]) list.push({ label: cats[pr.category], href: `/marketplace?category=${pr.category}` });
        list.push({ label: pr?.title ?? humanize(seg[1]) });
    }
    return list;
};

// ---------- FRET ----------
const fret = (seg, q, p) => {
    const cat = p.catalogue?.fret ?? {};
    const list = [{ label: 'Fret & logistique', href: '/fret' }];
    if (seg.length === 1) {
        if (cat.scopes?.[q.get('scope')]) list.push({ label: cat.scopes[q.get('scope')], href: `/fret?scope=${q.get('scope')}` });
        if (cat.modes?.[q.get('mode')]) list.push({ label: cat.modes[q.get('mode')] });
    } else if (seg[1] === 'devis') {
        if (seg[2] === 'nouveau') list.push({ label: 'Demander un devis' });
        else if (seg[2]) list.push({ label: 'Mes devis', href: '/fret/devis' }, { label: `Devis ${p.request?.reference ?? seg[2]}` });
        else list.push({ label: 'Mes devis' });
    } else if (seg[1] === 'suivi') {
        list.push({ label: 'Suivi de colis', href: '/fret/suivi' });
        if (seg[2]) list.push({ label: decodeURIComponent(seg[2]) });
    } else if (seg[1] === 'mes-envois') {
        list.push({ label: 'Mes envois', href: '/fret/mes-envois' });
        if (seg[2]) list.push({ label: p.shipment?.tracking_code ?? `Envoi ${seg[2]}` });
    } else list.push({ label: p.offer?.title ?? humanize(seg[1]) });
    return list;
};

// ---------- ANNUAIRE / PARTENAIRES ----------
const annuaire = (seg) => {
    const list = [{ label: 'Annuaire', href: '/annuaire' }];
    if (seg[1] === 'inscription') list.push({ label: 'Inscrire mon entreprise' });
    return list;
};

const MODULE_PAGES = {
    logement: ['/logement', 'Logement'],
    voyage: ['/voyage', 'Voyage'],
    voiture: ['/voiture', 'Voiture'],
    divertissement: ['/divertissement', 'Tourisme'],
    marketplace: ['/marketplace', 'Marketplace'],
    fret: ['/fret', 'Fret & logistique'],
};
const partenaires = (seg, q, p) => {
    const b = p.business ?? {};
    const section = {
        site_touristique: [TOURISME, { label: 'Sites touristiques', href: '/divertissement?tab=visite' }],
        restaurant: [TOURISME, { label: 'Restaurants', href: '/divertissement?tab=restaurant' }],
        bar_lounge: [TOURISME, { label: 'Bars lounge', href: '/divertissement?tab=bar_lounge' }],
        night_club: [TOURISME, { label: 'Night clubs', href: '/divertissement?tab=night_club' }],
        parking: [{ label: 'Voiture', href: '/voiture' }, { label: VOITURE_TYPES.parking, href: '/voiture?type=parking' }],
        taxi_vtc: [{ label: 'Voiture', href: '/voiture' }, { label: VOITURE_TYPES.taxi, href: '/voiture?type=taxi' }],
        garage: [{ label: 'Voiture', href: '/voiture' }, { label: VOITURE_TYPES.mecanique, href: '/voiture?type=mecanique' }],
        concessionnaire: [{ label: 'Voiture', href: '/voiture' }, { label: VOITURE_TYPES.vente, href: '/voiture?type=vente' }],
    }[b.category] ?? (MODULE_PAGES[b.module] ? [{ label: MODULE_PAGES[b.module][1], href: MODULE_PAGES[b.module][0] }] : [{ label: 'Annuaire', href: '/annuaire' }]);
    return [...section, { label: b.name ?? humanize(seg[1]) }];
};

// ---------- PAIEMENT ----------
const checkout = (seg, q, p) => {
    const t = String(p.booking?.bookable_type ?? '');
    const section = t.endsWith('LodgingListing') ? { label: 'Logement', href: '/logement' }
        : t.endsWith('Vehicle') ? { label: 'Voiture', href: '/voiture' }
        : t.endsWith('FlightBooking') ? VOLS
        : t.endsWith('TravelOffer') ? VOYAGE
        : t.endsWith('Event') || t.endsWith('AttractionPark') ? TOURISME
        : t.endsWith('FreightOffer') ? { label: 'Fret & logistique', href: '/fret' }
        : null;
    return [...(section ? [section] : []), { label: seg[2] === 'recu' ? 'Recu' : 'Paiement' }];
};

const reservations = () => [{ label: 'Mes reservations' }];

const SECTIONS = { 'mes-reservations': reservations, voyage, logement, voiture, tourisme, divertissement, marketplace, fret, annuaire, partenaires, checkout };

const crumbs = computed(() => {
    const [path, qs = ''] = page.url.split('?');
    const q = new URLSearchParams(qs);
    const seg = path.split('/').filter(Boolean);
    const build = SECTIONS[seg[0]];
    if (!build) return []; // accueil, connexion, espaces admin/partenaire...

    const list = [HOME, ...build(seg, q, page.props)];
    const last = list.length - 1;
    return list.map((c, i) => ({ ...c, href: i === last ? null : c.href }));
});
</script>

<template>
    <nav v-if="crumbs.length" aria-label="Fil d'Ariane" class="border-b border-gold-500/30 bg-gradient-to-r from-navy-900 via-navy-800 to-navy-900">
        <ol class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-1 gap-y-1 px-4 py-2 text-[13px] sm:px-6">
            <li v-for="(c, i) in crumbs" :key="i" class="flex items-center gap-1">
                <!-- Separateur dore -->
                <svg v-if="i > 0" class="h-3.5 w-3.5 shrink-0 text-gold-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 0 1 .02-1.06L11.17 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z" clip-rule="evenodd" />
                </svg>
                <Link
                    v-if="c.href"
                    :href="c.href"
                    class="flex items-center gap-1.5 rounded-full px-2 py-0.5 font-medium text-white/80 transition hover:bg-white/10 hover:text-gold-400"
                >
                    <!-- Maison pour « Accueil » -->
                    <svg v-if="i === 0" class="h-3.5 w-3.5 text-gold-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M10.7 2.3a1 1 0 0 0-1.4 0l-7 7A1 1 0 0 0 3 11h1v6a1 1 0 0 0 1 1h3.5v-4.5h3V18H15a1 1 0 0 0 1-1v-6h1a1 1 0 0 0 .7-1.7l-7-7Z" />
                    </svg>
                    {{ c.label }}
                </Link>
                <!-- Page courante : pastille doree -->
                <span v-else class="max-w-[60vw] truncate rounded-full bg-gold-500 px-3 py-0.5 font-semibold text-navy-900 shadow-sm" aria-current="page">{{ c.label }}</span>
            </li>
        </ol>
    </nav>
</template>
