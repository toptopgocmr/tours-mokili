<script setup>
import MainLayout from '@/Layouts/MainLayout.vue';
import Paginator from '@/Components/Paginator.vue';
import { Head, Link } from '@inertiajs/vue3';

defineOptions({ layout: MainLayout });

defineProps({ requests: { type: Object, required: true } });

const STATUS_STYLE = {
    DEMANDE_ENVOYEE: 'bg-slate-100 text-slate-700',
    DEVIS_TRANSMIS: 'bg-amber-100 text-amber-800',
    DEVIS_ACCEPTE: 'bg-emerald-100 text-emerald-800',
    ANNULE: 'bg-red-100 text-red-700',
};
const money = (v) => `${Number(v ?? 0).toLocaleString('fr-FR')} FCFA`;
</script>

<template>
    <Head title="Mes devis fret" />
    <div class="mx-auto max-w-4xl px-4 py-10 sm:px-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <Link href="/fret" class="text-sm text-slate-500 hover:text-navy-900">← Fret &amp; logistique</Link>
                <h1 class="text-2xl font-extrabold text-navy-900">Mes devis</h1>
            </div>
            <Link href="/fret/devis/nouveau" class="btn-gold">Demander un devis</Link>
        </div>

        <div v-if="!requests.data.length" class="mt-8 rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500">
            Aucune demande pour l'instant. Décrivez votre envoi : le devis s'affiche aussitôt.
        </div>
        <div class="mt-6 space-y-3">
            <Link v-for="r in requests.data" :key="r.id" :href="`/fret/devis/${r.reference}`" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 hover:border-navy-300 hover:shadow">
                <div>
                    <p class="font-bold text-navy-900">{{ r.origin_city }} → {{ r.destination_city }} <span class="text-sm font-normal text-slate-500">· {{ r.mode_label }} · {{ r.cargo_label }}</span></p>
                    <p class="text-xs text-slate-500">{{ r.reference }} · {{ new Date(r.created_at).toLocaleDateString('fr-FR') }}</p>
                </div>
                <div class="text-right">
                    <p v-if="r.current_quote" class="font-extrabold text-navy-900">{{ money(r.current_quote.total_amount) }}</p>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold" :class="STATUS_STYLE[r.status]">{{ r.status_label }}</span>
                </div>
            </Link>
        </div>
        <Paginator :page="requests" />
    </div>
</template>
