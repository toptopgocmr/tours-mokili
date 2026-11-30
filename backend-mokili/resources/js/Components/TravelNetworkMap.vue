<script setup>
// Carte des parcours : depuis le pays de l'utilisateur, toutes ses
// destinations et les moyens d'y aller (vol, train, bus, canot, bateau, taxi).
// Donnees : GET /voyage/carte (NetworkMapController). Fond de carte OpenStreetMap
// via Leaflet, charge a la demande (aucune dependance npm a installer).
import axios from 'axios';
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    // Mode mis en avant a l'ouverture ('' = tous) : vol, train, bus, canot, bateau, taxi
    mode: { type: String, default: '' },
    title: { type: String, default: '' },
});

const MODES = {
    vol: { label: 'Vols', icon: '✈️', color: '#D4A017' },
    train: { label: 'Trains', icon: '🚆', color: '#2563eb' },
    bus: { label: 'Bus', icon: '🚌', color: '#16a34a' },
    canot: { label: 'Canots rapides', icon: '🚤', color: '#0891b2' },
    bateau: { label: 'Bateaux', icon: '⛴️', color: '#0e7490' },
    taxi: { label: 'Taxis', icon: '🚕', color: '#f97316' },
    voiture: { label: 'Voiture / 4x4', icon: '🚙', color: '#7c3aed' },
    combine: { label: 'Combine', icon: '🧭', color: '#64748b' },
};
const SITE_TO_MAP = { avion: 'vol' };

const el = ref(null);
const data = ref(null);
const loading = ref(true);
const failed = ref(false);
const country = ref('');
const active = ref(new Set());
const selected = ref(null);
const locating = ref(false);
let L = null;
let map = null;
let layer = null;

// --- Leaflet depuis le CDN (une seule fois) ---
const loadLeaflet = () => {
    if (window.L) return Promise.resolve(window.L);
    if (window.__leafletLoading) return window.__leafletLoading;
    const css = document.createElement('link');
    css.rel = 'stylesheet';
    css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
    document.head.appendChild(css);
    window.__leafletLoading = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        s.onload = () => resolve(window.L);
        s.onerror = reject;
        document.head.appendChild(s);
    });
    return window.__leafletLoading;
};

const placesByKey = computed(() => Object.fromEntries((data.value?.places ?? []).map((p) => [p.key, p])));
const presentModes = computed(() => Object.keys(MODES).filter((m) => data.value?.links.some((l) => l.mode === m)));
const visibleLinks = computed(() => (data.value?.links ?? []).filter((l) => active.value.has(l.mode)));
const isHome = (p) => p.country === data.value?.country.code;

// Destinations : villes reliees, avec leurs moyens de transport et le prix le plus bas
const destinations = computed(() => {
    const out = {};
    for (const l of visibleLinks.value) {
        for (const k of [l.to, l.from]) {
            const p = placesByKey.value[k];
            if (!p || (data.value.origin && p.city === data.value.origin.city)) continue;
            const d = (out[k] ??= { place: p, modes: new Set(), price: null, currency: null, links: [] });
            d.modes.add(l.mode);
            d.links.push(l);
            if (l.price_from && (d.price === null || l.price_from < d.price)) {
                d.price = l.price_from;
                d.currency = l.currency;
            }
        }
    }
    return Object.values(out).sort((a, b) => Number(isHome(b.place)) - Number(isHome(a.place)) || b.links.length - a.links.length || a.place.city.localeCompare(b.place.city));
});

const fmtPrice = (p, c) => `${Number(p).toLocaleString('fr-FR')} ${!c || c === 'XAF' ? 'FCFA' : c}`;
const flag = (cc) => `https://flagcdn.com/w40/${String(cc).toLowerCase()}.png`;

// Arc courbe pour les vols
const arc = (a, b, n = 48) => {
    const k = 0.2;
    const c = [(a[0] + b[0]) / 2 + (b[1] - a[1]) * k, (a[1] + b[1]) / 2 - (b[0] - a[0]) * k];
    return Array.from({ length: n + 1 }, (_, i) => {
        const t = i / n, u = 1 - t;
        return [u * u * a[0] + 2 * u * t * c[0] + t * t * b[0], u * u * a[1] + 2 * u * t * c[1] + t * t * b[1]];
    });
};

const draw = () => {
    if (!map || !data.value) return;
    layer.clearLayers();
    const bounds = [];
    const used = new Set();

    for (const l of visibleLinks.value) {
        const a = placesByKey.value[l.from];
        const b = placesByKey.value[l.to];
        if (!a || !b) continue;
        used.add(a.key).add(b.key);
        const pa = [a.lat, a.lng];
        const pb = [b.lat, b.lng];
        const isSel = selected.value && [a.key, b.key].includes(selected.value.key);
        L.polyline(l.mode === 'vol' ? arc(pa, pb) : [pa, pb], {
            color: MODES[l.mode]?.color ?? '#64748b',
            weight: isSel ? 5 : l.mode === 'vol' ? 2 : 3.5,
            opacity: selected.value && !isSel ? 0.25 : 0.9,
            dashArray: l.mode === 'vol' ? '6 7' : ['canot', 'bateau'].includes(l.mode) ? '2 8' : null,
        })
            .bindTooltip(`${MODES[l.mode]?.icon ?? ''} ${a.city} → ${b.city}${l.price_from ? ' · dès ' + fmtPrice(l.price_from, l.currency) : ''}`, { sticky: true })
            .on('click', () => select(b.key === data.value.origin?.key ? a : b))
            .addTo(layer);
    }

    for (const key of used) {
        const p = placesByKey.value[key];
        const home = isHome(p);
        const isOrigin = data.value.origin && p.city === data.value.origin.city;
        const html = `<div style="display:flex;align-items:center;justify-content:center;width:${isOrigin ? 34 : 26}px;height:${isOrigin ? 34 : 26}px;border-radius:9999px;background:${isOrigin ? '#050F21' : home ? '#ffffff' : '#D4A017'};border:2px solid ${isOrigin ? '#D4A017' : '#050F21'};box-shadow:0 2px 6px rgba(0,0,0,.3);font-size:${isOrigin ? 15 : 12}px">${isOrigin ? '📍' : p.modes.map((m) => MODES[m]?.icon ?? '').slice(0, 1).join('')}</div>`;
        L.marker([p.lat, p.lng], {
            icon: L.divIcon({ html, className: '', iconSize: [34, 34], iconAnchor: [isOrigin ? 17 : 13, isOrigin ? 17 : 13] }),
            zIndexOffset: isOrigin ? 1000 : home ? 500 : 0,
        })
            .bindTooltip(p.city, { direction: 'top', offset: [0, -12] })
            .on('click', () => select(p))
            .addTo(layer);
        bounds.push([p.lat, p.lng]);
    }

    if (selected.value) return;
    if (bounds.length) map.fitBounds(bounds, { padding: [30, 30], maxZoom: 7 });
    else if (data.value.origin) map.setView([data.value.origin.lat, data.value.origin.lng], 6);
};

const select = (p) => {
    selected.value = selected.value?.key === p.key ? null : p;
    draw();
    if (selected.value) {
        const d = destinations.value.find((x) => x.place.key === p.key);
        const pts = [[p.lat, p.lng], ...(data.value.origin ? [[data.value.origin.lat, data.value.origin.lng]] : [])];
        if (d) d.links.forEach((l) => [l.from, l.to].forEach((k) => placesByKey.value[k] && pts.push([placesByKey.value[k].lat, placesByKey.value[k].lng])));
        map.fitBounds(pts, { padding: [50, 50], maxZoom: 8 });
    }
};
const selectedInfo = computed(() => (selected.value ? destinations.value.find((d) => d.place.key === selected.value.key) : null));

const load = async (params = {}) => {
    loading.value = true;
    failed.value = false;
    selected.value = null;
    try {
        const res = await axios.get('/voyage/carte', { params });
        data.value = res.data;
        if (data.value.origin) data.value.origin.key = data.value.places.find((p) => p.city === data.value.origin.city)?.key;
        country.value = data.value.country.code;
        const wanted = SITE_TO_MAP[props.mode] ?? props.mode;
        active.value = new Set(wanted && presentModes.value.includes(wanted) ? [wanted] : presentModes.value);
        await nextTick();
        draw();
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
};

const toggle = (m) => {
    const s = new Set(active.value);
    s.has(m) ? s.delete(m) : s.add(m);
    active.value = s;
};
const onlyMode = (m) => (active.value = new Set([m]));
watch(active, () => { selected.value = null; draw(); });
watch(() => props.mode, (m) => {
    const wanted = SITE_TO_MAP[m] ?? m;
    active.value = new Set(wanted && presentModes.value.includes(wanted) ? [wanted] : presentModes.value);
});

const changeCountry = () => load({ country: country.value });
const locate = () => {
    if (!navigator.geolocation) return;
    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        (pos) => { locating.value = false; load({ lat: pos.coords.latitude.toFixed(3), lng: pos.coords.longitude.toFixed(3) }); },
        () => (locating.value = false),
        { timeout: 10000, maximumAge: 600000 },
    );
};

onMounted(async () => {
    try {
        L = await loadLeaflet();
    } catch {
        failed.value = true;
        loading.value = false;
        return;
    }
    map = L.map(el.value, { scrollWheelZoom: false, worldCopyJump: true }).setView([-2, 15], 4);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18, attribution: '&copy; OpenStreetMap' }).addTo(map);
    layer = L.layerGroup().addTo(map);
    load();
});
onBeforeUnmount(() => map?.remove());
</script>

<template>
    <section class="rounded-3xl border border-navy-100 bg-white p-4 shadow-[0_2px_12px_rgba(5,15,33,0.08)] sm:p-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-xl font-extrabold text-navy-900 sm:text-2xl">{{ title || 'Votre carte des parcours' }}</h2>
                <p class="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-navy-600">
                    Destinations et moyens de transport au depart de
                    <img v-if="data" :src="flag(data.country.code)" alt="" class="h-3 w-4 rounded-sm object-cover" />
                    <strong class="text-navy-900">{{ data?.country.name ?? '…' }}</strong>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select v-if="data" v-model="country" class="rounded-full border-gray-200 py-1.5 pr-9 text-sm font-semibold text-navy-900" aria-label="Pays" @change="changeCountry">
                    <option v-for="c in data.countries" :key="c.code" :value="c.code">{{ c.name }}</option>
                </select>
                <button type="button" class="rounded-full bg-gold-500 px-4 py-1.5 text-sm font-semibold text-navy-900 hover:bg-gold-600 disabled:opacity-60" :disabled="locating" @click="locate">
                    {{ locating ? 'Localisation…' : '📍 Me localiser' }}
                </button>
            </div>
        </div>

        <!-- Moyens de transport -->
        <div v-if="presentModes.length" class="mt-4 flex flex-wrap gap-2">
            <button
                v-for="m in presentModes"
                :key="m"
                type="button"
                class="flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm font-semibold transition"
                :class="active.has(m) ? 'border-navy-900 bg-navy-900 text-white' : 'border-gray-200 text-navy-500 hover:border-navy-400'"
                :title="`Double-clic : uniquement ${MODES[m].label.toLowerCase()}`"
                @click="toggle(m)"
                @dblclick="onlyMode(m)"
            >
                <span class="inline-block h-2.5 w-2.5 rounded-full" :style="{ background: MODES[m].color }" />
                {{ MODES[m].icon }} {{ MODES[m].label }}
            </button>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-[1fr_320px]">
            <div class="relative overflow-hidden rounded-2xl border border-navy-100">
                <div ref="el" class="z-0 h-[380px] w-full sm:h-[480px]" />
                <div v-if="loading" class="absolute inset-0 flex items-center justify-center bg-white/70 text-sm font-semibold text-navy-700">Chargement de la carte…</div>
                <div v-else-if="failed" class="absolute inset-0 flex items-center justify-center bg-white/90 p-6 text-center text-sm text-navy-700">La carte n'a pas pu se charger. Verifiez votre connexion puis rechargez la page.</div>
                <div v-else-if="data && !data.links.length" class="absolute inset-x-4 bottom-4 rounded-xl bg-white/95 p-3 text-center text-sm text-navy-700 shadow">Aucun trajet publie pour ce pays pour le moment.</div>
            </div>

            <!-- Destination choisie ou liste des destinations -->
            <aside class="max-h-[480px] overflow-y-auto rounded-2xl bg-navy-50/50 p-3">
                <template v-if="selectedInfo">
                    <button type="button" class="mb-2 text-xs font-semibold text-navy-500 hover:text-navy-900" @click="select(selectedInfo.place)">← Toutes les destinations</button>
                    <p class="flex items-center gap-2 text-lg font-extrabold text-navy-900">
                        <img :src="flag(selectedInfo.place.country)" alt="" class="h-3.5 w-5 rounded-sm object-cover" />{{ selectedInfo.place.city }}
                    </p>
                    <p class="mb-3 text-xs text-navy-500">Comment y aller</p>
                    <div class="space-y-2">
                        <component
                            :is="l.url ? Link : 'div'"
                            v-for="l in selectedInfo.links"
                            :key="`${l.from}-${l.to}-${l.mode}`"
                            :href="l.url"
                            class="block rounded-xl bg-white p-3 shadow-sm transition hover:shadow"
                        >
                            <p class="flex items-center justify-between gap-2 text-sm font-bold text-navy-900">
                                <span>{{ MODES[l.mode]?.icon }} {{ MODES[l.mode]?.label }}</span>
                                <span v-if="l.price_from" class="text-gold-600">dès {{ fmtPrice(l.price_from, l.currency) }}</span>
                            </p>
                            <p class="text-xs text-navy-600">{{ placesByKey[l.from]?.city }} → {{ placesByKey[l.to]?.city }}</p>
                            <p v-if="l.operators.length" class="mt-0.5 text-xs text-navy-500">{{ l.operators.join(', ') }}</p>
                            <p v-if="l.url" class="mt-1 text-xs font-semibold text-sky-700">{{ l.mode === 'vol' ? 'Chercher un vol' : 'Voir les departs' }} ›</p>
                        </component>
                    </div>
                </template>
                <template v-else>
                    <p class="mb-2 px-1 text-xs font-semibold uppercase tracking-wide text-navy-500">{{ destinations.length }} destination{{ destinations.length > 1 ? 's' : '' }}</p>
                    <button
                        v-for="d in destinations"
                        :key="d.place.key"
                        type="button"
                        class="mb-1.5 flex w-full items-center justify-between gap-2 rounded-xl bg-white px-3 py-2 text-left shadow-sm transition hover:shadow"
                        @click="select(d.place)"
                    >
                        <span class="min-w-0">
                            <span class="flex items-center gap-1.5 truncate text-sm font-bold text-navy-900">
                                <img :src="flag(d.place.country)" alt="" class="h-3 w-4 shrink-0 rounded-sm object-cover" />{{ d.place.city }}
                            </span>
                            <span class="text-xs">{{ [...d.modes].map((m) => MODES[m]?.icon).join(' ') }}</span>
                        </span>
                        <span v-if="d.price" class="shrink-0 text-xs font-bold text-gold-600">dès {{ fmtPrice(d.price, d.currency) }}</span>
                    </button>
                    <p v-if="data?.suggested_flights" class="mt-2 px-1 text-[11px] text-navy-400">Vols : grandes destinations au depart de ce pays, a titre indicatif.</p>
                </template>
            </aside>
        </div>
    </section>
</template>
