<script setup>
// « Mes reservations » : tous les services. Les reservations faites sans
// payer gardent un bouton « Payer maintenant » pour confirmer plus tard.
import MainLayout from '@/Layouts/MainLayout.vue';
import Paginator from '@/Components/Paginator.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { deadlineText, timeLeft } from '@/utils/payLater';

defineOptions({ layout: MainLayout });

const props = defineProps({
    bookings: { type: Object, required: true },
    toPay: { type: Number, default: 0 },
});

const filter = ref('');
const rows = computed(() => props.bookings.data.filter((b) => (filter.value === 'topay' ? !!b.pay_url : filter.value === 'paid' ? !!b.receipt_url : true)));

const BADGE = {
    amber: 'bg-amber-100 text-amber-800',
    sky: 'bg-sky-100 text-sky-800',
    emerald: 'bg-emerald-100 text-emerald-800',
    rose: 'bg-rose-100 text-rose-700',
    slate: 'bg-slate-100 text-slate-600',
};
const money = (v, c) => `${Number(v).toLocaleString('fr-FR')} ${!c || c === 'XAF' ? 'FCFA' : c}`;
const day = (iso) => (iso ? new Date(iso).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' }) : null);
</script>

<template>
    <Head title="Mes reservations" />

    <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold text-navy-900 sm:text-3xl">Mes reservations</h1>
                <p class="mt-1 text-sm text-navy-600">Billets d'avion, trajets, logements, voitures, sorties… Payez maintenant ou plus tard, depuis cette page.</p>
            </div>
            <div class="flex gap-1 rounded-full bg-navy-50 p-1 text-sm font-semibold">
                <button
                    v-for="f in [['', 'Toutes'], ['topay', `A payer${toPay ? ` (${toPay})` : ''}`], ['paid', 'Payees']]"
                    :key="f[0]"
                    type="button"
                    class="rounded-full px-4 py-1.5 transition"
                    :class="filter === f[0] ? 'bg-navy-900 text-white' : 'text-navy-700 hover:bg-white'"
                    @click="filter = f[0]"
                >
                    {{ f[1] }}
                </button>
            </div>
        </div>

        <div v-if="toPay" class="mt-5 flex items-start gap-3 rounded-2xl border border-gold-500/40 bg-gold-500/10 p-4 text-sm text-navy-800">
            <span class="text-xl">⏳</span>
            <p>
                <strong>{{ toPay }} reservation{{ toPay > 1 ? 's' : '' }} en attente de paiement.</strong>
                Payez par Mobile Money avant la date limite (48 h maximum, moins si le depart est proche), sinon la reservation est annulee.
                Pour un vol, le prix est reverifie au paiement ; pour un trajet, la place est garantie au paiement.
            </p>
        </div>

        <div class="mt-6 space-y-3">
            <article v-for="b in rows" :key="b.id" class="rounded-2xl border border-navy-100 bg-white p-4 shadow-sm sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-navy-900 text-xl">{{ b.icon }}</span>
                        <div class="min-w-0">
                            <p class="text-xs font-semibold uppercase tracking-wide text-navy-500">{{ b.service }} · {{ b.reference }}</p>
                            <p class="truncate font-bold text-navy-900">{{ b.title }}</p>
                            <p v-if="b.subtitle" class="text-sm text-navy-700">{{ b.subtitle }}</p>
                            <p class="text-xs text-navy-500">
                                <span v-if="day(b.date)">{{ day(b.date) }} · </span>
                                <span v-if="b.quantity > 1">{{ b.quantity }} places · </span>
                                Reservee le {{ day(b.created_at) }}
                            </p>
                        </div>
                    </div>
                    <div class="text-right">
                        <span class="inline-block rounded-full px-3 py-1 text-xs font-bold" :class="BADGE[b.status_color] ?? BADGE.slate">{{ b.status_label }}</span>
                        <p class="mt-1 text-lg font-extrabold text-navy-900">{{ money(b.total, b.currency) }}</p>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-end gap-2 border-t border-navy-50 pt-3">
                    <p v-if="b.pay_before" class="mr-auto rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">
                        ⏳ A payer avant le {{ deadlineText(b.pay_before) }}<span v-if="timeLeft(b.pay_before)"> · reste {{ timeLeft(b.pay_before) }}</span>
                    </p>
                    <Link v-if="b.detail_url" :href="b.detail_url" class="rounded-full border border-navy-200 px-4 py-1.5 text-sm font-semibold text-navy-800 hover:bg-navy-50">Voir le detail</Link>
                    <a v-if="b.receipt_url" :href="b.receipt_url" class="rounded-full border border-navy-200 px-4 py-1.5 text-sm font-semibold text-navy-800 hover:bg-navy-50">Recu</a>
                    <Link v-if="b.pay_url" :href="b.pay_url" class="btn-gold !px-5 !py-1.5 text-sm">Payer maintenant</Link>
                </div>
            </article>

            <div v-if="!rows.length" class="rounded-2xl bg-navy-50/60 p-8 text-center">
                <p class="text-lg font-bold text-navy-900">{{ filter ? 'Aucune reservation dans cette liste.' : "Vous n'avez pas encore de reservation." }}</p>
                <Link href="/voyage?type=vol" class="btn-gold mt-4 inline-block">Reserver un voyage</Link>
            </div>
        </div>

        <Paginator :page="bookings" />
    </div>
</template>
