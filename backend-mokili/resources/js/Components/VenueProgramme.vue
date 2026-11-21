<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

// Programme d'un cinema / d'une salle : jours, puis Films / Series / Spectacles,
// chaque titre avec ses horaires. Un horaire ouvre la page d'achat des billets.
const props = defineProps({
    programme: { type: Array, default: () => [] },
    category: { type: String, default: 'cinema' },
});

const dayKey = (iso) => iso.slice(0, 10);
const days = computed(() => {
    const set = new Set();
    props.programme.forEach((p) => p.showtimes.forEach((s) => set.add(dayKey(s.starts_at))));
    return [...set].sort();
});
const day = ref(null);
const activeDay = computed(() => day.value ?? days.value[0] ?? null);

const FORMAT_TABS = { film: 'Films', serie: 'Series', spectacle: 'Spectacles', concert: 'Concerts' };
const formats = computed(() => Object.keys(FORMAT_TABS).filter((f) => props.programme.some((p) => p.format === f)));
const format = ref('');

const shows = computed(() =>
    props.programme
        .filter((p) => !format.value || p.format === format.value)
        .map((p) => ({ ...p, times: p.showtimes.filter((s) => dayKey(s.starts_at) === activeDay.value) }))
        .filter((p) => p.times.length),
);

const local = (iso) => new Date(iso.length === 19 ? iso : iso.slice(0, 19));
const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const todayKey = ymd(new Date());
const dayLabel = (k) => {
    const d = local(`${k}T12:00:00`);
    const tomorrow = ymd(new Date(Date.now() + 86400000));
    if (k === todayKey) return "Aujourd'hui";
    if (k === tomorrow) return 'Demain';
    return d.toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' });
};
const hour = (iso) => iso.slice(11, 16).replace(':', 'h');
const duration = (m) => (m ? `${Math.floor(m / 60)}h${String(m % 60).padStart(2, '0')}` : null);
const money = (v, c) => `${Number(v).toLocaleString('fr-FR')} ${c === 'XAF' ? 'FCFA' : c}`;
</script>

<template>
    <section id="programme" class="mt-8 scroll-mt-24">
        <div class="flex flex-wrap items-end justify-between gap-2">
            <h2 class="text-xl font-bold text-navy-900">{{ category === 'cinema' ? 'Programme des films et series' : 'Programme des spectacles' }}</h2>
            <p class="text-sm text-slate-500">Achetez vos billets en ligne · paiement Mobile Money</p>
        </div>

        <div v-if="!programme.length" class="mt-3 rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
            Le programme de la semaine sera bientot en ligne. Appelez la salle pour les horaires du jour.
        </div>

        <template v-else>
            <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
                <button
                    v-for="k in days"
                    :key="k"
                    type="button"
                    class="shrink-0 rounded-xl border px-4 py-2 text-sm font-semibold capitalize transition"
                    :class="k === activeDay ? 'border-navy-900 bg-navy-900 text-white' : 'border-slate-200 bg-white text-navy-900 hover:border-navy-300'"
                    @click="day = k"
                >
                    {{ dayLabel(k) }}
                </button>
            </div>
            <div v-if="formats.length > 1" class="mt-2 flex flex-wrap gap-2">
                <button type="button" class="rounded-full px-3 py-1 text-xs font-semibold" :class="!format ? 'bg-purple-700 text-white' : 'bg-purple-50 text-purple-700'" @click="format = ''">Tout</button>
                <button v-for="f in formats" :key="f" type="button" class="rounded-full px-3 py-1 text-xs font-semibold" :class="format === f ? 'bg-purple-700 text-white' : 'bg-purple-50 text-purple-700'" @click="format = f">{{ FORMAT_TABS[f] }}</button>
            </div>

            <div class="mt-4 space-y-4">
                <article v-for="p in shows" :key="p.title + p.format" class="flex gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="h-36 w-24 shrink-0 overflow-hidden rounded-xl bg-gradient-to-br from-navy-900 to-purple-700">
                        <img v-if="p.image_url" :src="p.image_url" :alt="p.title" class="h-full w-full object-cover" loading="lazy" referrerpolicy="no-referrer" />
                        <div v-else class="flex h-full items-center justify-center p-2 text-center text-xs font-bold text-white">{{ p.title }}</div>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold uppercase tracking-wide text-purple-700">{{ p.format_label }}<template v-if="p.genre"> · {{ p.genre }}</template></p>
                        <h3 class="text-lg font-bold text-navy-900">{{ p.title }}</h3>
                        <p class="mt-0.5 flex flex-wrap gap-x-2 text-xs text-slate-500">
                            <span v-if="duration(p.duration_minutes)">{{ duration(p.duration_minutes) }}</span>
                            <span v-if="p.language">· {{ p.language }}</span>
                            <span v-if="p.age_rating">· {{ p.age_rating }}</span>
                            <span class="font-semibold text-gold-600">· des {{ money(p.final_price, p.currency) }}</span>
                        </p>
                        <p v-if="p.description" class="mt-1 line-clamp-2 text-sm text-slate-600">{{ p.description }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <component
                                :is="s.sold_out ? 'span' : Link"
                                v-for="s in p.times"
                                :key="s.slug"
                                :href="s.sold_out ? undefined : `/divertissement/${s.slug}`"
                                class="rounded-lg border px-3 py-1.5 text-center text-sm font-bold"
                                :class="s.sold_out ? 'border-slate-200 text-slate-400 line-through' : 'border-emerald-500 text-emerald-700 hover:bg-emerald-50'"
                            >
                                {{ hour(s.starts_at) }}
                                <span v-if="s.language && s.language !== p.language" class="block text-[10px] font-semibold">{{ s.language }}</span>
                                <span v-else-if="s.seats_left !== null && s.seats_left <= 10 && !s.sold_out" class="block text-[10px] font-semibold text-amber-600">{{ s.seats_left }} pl.</span>
                            </component>
                        </div>
                    </div>
                </article>
                <p v-if="!shows.length" class="text-sm text-slate-500">Aucune seance ce jour-la.</p>
            </div>
        </template>
    </section>
</template>
