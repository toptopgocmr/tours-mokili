<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    requests: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    statuses: { type: Object, default: () => ({}) },
});

const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');
const filter = () => router.get('/admin/fret/devis', { search: search.value || undefined, status: status.value || undefined }, { preserveState: true });
const money = (v) => `${Number(v ?? 0).toLocaleString('fr-FR')} FCFA`;
</script>

<template>
    <Head title="Devis fret" />
    <div class="mb-5">
        <h1 class="text-xl font-bold text-slate-900">Fret · Demandes de devis</h1>
        <p class="text-sm text-slate-500">Chaque demande recoit un devis calcule automatiquement. Verifiez-le et envoyez une version revisee (prix ferme) si besoin.</p>
    </div>
    <div class="mb-4 flex flex-wrap gap-2">
        <input v-model="search" type="text" placeholder="Reference, ville..." class="w-full rounded border-slate-300 text-sm sm:w-64" @keyup.enter="filter" />
        <select v-model="status" class="rounded border-slate-300 text-sm" @change="filter">
            <option value="">Tous les statuts</option>
            <option v-for="(label, key) in statuses" :key="key" :value="key">{{ label }}</option>
        </select>
    </div>
    <div class="console-table-wrap">
        <table class="console-table">
            <thead>
                <tr><th>Demande</th><th>Client</th><th>Trajet</th><th>Envoi</th><th>Devis</th><th>Statut</th><th></th></tr>
            </thead>
            <tbody>
                <tr v-for="r in requests.data" :key="r.id">
                    <td class="font-mono text-xs">{{ r.reference }}<br /><span class="text-slate-400">{{ new Date(r.created_at).toLocaleDateString('fr-FR') }}</span></td>
                    <td>{{ r.user?.name }}<br /><span class="text-xs text-slate-500">{{ r.contact_phone }}</span></td>
                    <td>{{ r.origin_city }} → {{ r.destination_city }}<br /><span class="text-xs text-slate-500">{{ r.mode_label }}</span></td>
                    <td>{{ r.cargo_label }}<span v-if="r.weight_kg" class="text-xs text-slate-500"> · {{ Number(r.weight_kg).toLocaleString('fr-FR') }} kg</span></td>
                    <td class="whitespace-nowrap">
                        <template v-if="r.current_quote">{{ money(r.current_quote.total_amount) }}<br /><span class="text-xs" :class="r.current_quote.is_firm ? 'text-emerald-700' : 'text-amber-700'">{{ r.current_quote.is_firm ? 'Ferme' : 'Automatique' }} · v{{ r.current_quote.version }}</span></template>
                    </td>
                    <td><span class="console-badge" :class="r.status === 'DEVIS_ACCEPTE' ? 'console-badge-success' : 'console-badge-neutral'">{{ r.status_label }}</span></td>
                    <td class="text-right"><Link :href="`/admin/fret/devis/${r.reference}`" class="font-semibold text-[#0972D3] hover:underline">Ouvrir</Link></td>
                </tr>
                <tr v-if="!requests.data.length"><td colspan="7" class="py-6 text-center text-slate-400">Aucune demande.</td></tr>
            </tbody>
        </table>
    </div>
</template>
