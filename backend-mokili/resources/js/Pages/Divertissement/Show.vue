<script setup>
import PromoBadge from '@/Components/PromoBadge.vue';
import MainLayout from '@/Layouts/MainLayout.vue';
import ListingImage from '@/Components/ListingImage.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: MainLayout });

// Seance (film, serie, spectacle, concert) : choix du nombre de billets puis
// paiement Mobile Money au checkout commun.
const props = defineProps({
    event: { type: Object, required: true },
    seatsLeft: { type: Number, default: null },
    onSale: { type: Boolean, default: true },
    venue: { type: Object, default: null },
    otherShowtimes: { type: Array, default: () => [] },
});

const FORMATS = { film: 'Film', serie: 'Serie', spectacle: 'Spectacle', concert: 'Concert' };
const user = computed(() => usePage().props.auth?.user);
const unit = computed(() => Number(props.event.final_price ?? props.event.price));
const max = computed(() => Math.max(1, Math.min(20, props.seatsLeft ?? 20)));
const soldOut = computed(() => props.seatsLeft === 0);

const form = useForm({ quantity: 1 });
const total = computed(() => unit.value * form.quantity);
const money = (v) => `${Number(v).toLocaleString('fr-FR')} ${props.event.currency === 'XAF' ? 'FCFA' : props.event.currency}`;
const when = (iso) => (iso ? new Date(iso.slice(0, 19)).toLocaleString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }) : '');
const short = (iso) => new Date(iso.slice(0, 19)).toLocaleString('fr-FR', { weekday: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
const duration = (m) => (m ? `${Math.floor(m / 60)}h${String(m % 60).padStart(2, '0')}` : null);

const buy = () => form.post(`/divertissement/${props.event.slug}/billets`);
</script>

<template>
    <Head :title="event.title" />
    <div class="mx-auto max-w-5xl px-4 py-10 sm:px-6">
        <nav v-if="venue" class="text-xs text-slate-500">
            <Link href="/divertissement?tab=cinema" class="hover:text-navy-900">Tourisme</Link> ›
            <Link :href="`/partenaires/${venue.slug}#programme`" class="hover:text-navy-900">{{ venue.name }}</Link> ›
            <span class="text-slate-700">{{ event.title }}</span>
        </nav>

        <div class="mt-4 grid gap-8 md:grid-cols-[260px_1fr]">
            <div class="overflow-hidden rounded-2xl">
                <ListingImage :src="event.image_url" fallback-class="bg-purple-700 text-xl font-semibold" class="h-80 md:h-96">{{ event.title }}</ListingImage>
            </div>

            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-purple-700">
                    {{ FORMATS[event.format] ?? event.category }}<template v-if="event.genre"> · {{ event.genre }}</template>
                </p>
                <h1 class="mt-1 text-3xl font-extrabold text-navy-900">{{ event.title }}</h1>
                <p class="mt-2 flex flex-wrap gap-x-2 text-sm text-slate-500">
                    <span v-if="duration(event.duration_minutes)">{{ duration(event.duration_minutes) }}</span>
                    <span v-if="event.language">· {{ event.language }}</span>
                    <span v-if="event.age_rating">· {{ event.age_rating }}</span>
                </p>
                <p class="mt-4 rounded-xl bg-navy-50 p-4 text-navy-900">
                    <span class="block text-sm font-semibold capitalize">{{ when(event.starts_at) }}</span>
                    <span class="text-sm">{{ venue?.name ?? event.venue }}<template v-if="event.city">, {{ event.city }}</template></span>
                </p>
                <p v-if="event.description" class="mt-4 whitespace-pre-line leading-relaxed text-slate-700">{{ event.description }}</p>

                <div v-if="otherShowtimes.length" class="mt-5">
                    <p class="text-sm font-semibold text-navy-900">Autres seances</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <Link v-for="s in otherShowtimes" :key="s.slug" :href="`/divertissement/${s.slug}`" class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-semibold capitalize text-navy-900 hover:border-emerald-500">
                            {{ short(s.starts_at) }}<span v-if="s.language" class="text-xs text-slate-500"> · {{ s.language }}</span>
                        </Link>
                    </div>
                </div>

                <div class="mt-6 rounded-2xl border border-emerald-200 bg-emerald-50/50 p-5">
                    <PromoBadge :promo="event.promo" show-end class="mb-2" />
                    <p class="text-xl font-bold text-gold-600">
                        <span v-if="event.promo" class="mr-1 text-base font-normal text-navy-400 line-through">{{ money(event.price) }}</span>
                        {{ money(unit) }} <span class="text-sm font-normal text-slate-500">/ billet</span>
                    </p>
                    <p v-if="seatsLeft !== null && !soldOut" class="mt-1 text-sm" :class="seatsLeft <= 10 ? 'font-semibold text-amber-700' : 'text-slate-500'">{{ seatsLeft }} place(s) restante(s)</p>

                    <p v-if="!onSale" class="mt-3 text-sm font-semibold text-slate-600">La billetterie de cette seance est fermee.</p>
                    <p v-else-if="soldOut" class="mt-3 text-sm font-semibold text-red-600">Seance complete.</p>
                    <form v-else class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="buy">
                        <div>
                            <label class="text-sm font-medium text-slate-700">Nombre de billets</label>
                            <div class="mt-1 flex items-center rounded-lg border border-slate-300 bg-white">
                                <button type="button" class="px-3 py-2 text-lg" :disabled="form.quantity <= 1" @click="form.quantity--">−</button>
                                <span class="w-10 text-center font-bold">{{ form.quantity }}</span>
                                <button type="button" class="px-3 py-2 text-lg" :disabled="form.quantity >= max" @click="form.quantity++">+</button>
                            </div>
                        </div>
                        <div class="flex-1">
                            <p class="text-sm text-slate-500">Total</p>
                            <p class="text-2xl font-extrabold text-navy-900">{{ money(total) }}</p>
                        </div>
                        <button v-if="user" type="submit" class="btn-gold" :disabled="form.processing">Acheter mes billets</button>
                        <Link v-else href="/login" class="btn-gold">Se connecter pour acheter</Link>
                        <p v-if="form.errors.quantity" class="w-full text-sm text-red-600">{{ form.errors.quantity }}</p>
                    </form>
                    <p class="mt-3 text-xs text-slate-500">Paiement Mobile Money (Airtel Money, MTN MoMo...). Votre billet et sa reference s'affichent dans « Mes reservations ».</p>
                </div>
            </div>
        </div>
    </div>
</template>
