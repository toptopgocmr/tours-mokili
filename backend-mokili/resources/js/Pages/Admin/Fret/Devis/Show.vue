<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    request: { type: Object, required: true },
    services: { type: Object, default: () => ({}) },
    kinds: { type: Object, default: () => ({}) },
});

const r = computed(() => props.request);
const current = computed(() => r.value.quotes.find((q) => q.status !== 'superseded') ?? r.value.quotes[0]);
const closed = computed(() => ['DEVIS_ACCEPTE', 'ANNULE'].includes(r.value.status));

const form = useForm({
    lines: (current.value?.lines ?? []).map((l) => ({ ...l })),
    is_firm: true,
    transit_days: current.value?.transit_days ?? null,
    valid_until: '',
    conditions: 'Prix ferme etabli par MOKILI TOUR apres verification de votre demande.',
    exclusions: current.value?.exclusions ?? '',
});
const total = computed(() => form.lines.filter((l) => ['included', 'estimated'].includes(l.kind)).reduce((s, l) => s + Number(l.amount || 0), 0));
const addLine = () => form.lines.push({ label: '', kind: 'included', amount: 0 });
const removeLine = (i) => form.lines.splice(i, 1);
const submit = () => form.post(`/admin/fret/devis/${r.value.reference}`, { preserveScroll: true });
const money = (v) => `${Number(v ?? 0).toLocaleString('fr-FR')} FCFA`;
</script>

<template>
    <Head :title="`Devis ${r.reference}`" />
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <Link href="/admin/fret/devis" class="text-sm text-slate-500 hover:underline">← Demandes de devis</Link>
            <h1 class="text-xl font-bold text-slate-900">{{ r.reference }} · {{ r.origin_city }} → {{ r.destination_city }}</h1>
            <p class="text-sm text-slate-500">{{ r.mode_label }} · {{ r.cargo_label }} · {{ r.status_label }}</p>
        </div>
        <a :href="`/fret/devis/${r.reference}`" target="_blank" class="btn-console-secondary">Voir le devis client</a>
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        <div class="console-panel space-y-2 text-sm lg:col-span-2 self-start">
            <h2 class="font-semibold text-slate-900">Demande</h2>
            <p><b>Client :</b> {{ r.user?.name }} · {{ r.contact_phone || r.user?.phone }} · {{ r.user?.email }}</p>
            <p><b>Trajet :</b> {{ r.origin_city }} ({{ r.origin_country }}) → {{ r.destination_city }} ({{ r.destination_country }})</p>
            <p><b>Envoi :</b> {{ r.description }}</p>
            <p v-if="r.weight_kg"><b>Poids :</b> {{ r.weight_kg }} kg <span v-if="current?.chargeable_weight">(taxable {{ current.chargeable_weight }} kg)</span></p>
            <p v-if="r.dimensions"><b>Dimensions :</b> {{ r.dimensions }} · {{ r.packages }} colis</p>
            <p v-if="r.volume_m3"><b>Volume :</b> {{ r.volume_m3 }} m³</p>
            <p v-if="r.container_type"><b>Conteneur :</b> {{ r.container_type }} ({{ r.load_type }})</p>
            <p v-if="r.declared_value"><b>Valeur declaree :</b> {{ money(r.declared_value) }}</p>
            <p v-if="r.desired_pickup_date"><b>Enlevement souhaite :</b> {{ r.desired_pickup_date }}</p>
            <p v-if="r.services?.length"><b>Services :</b> {{ r.services.map((s) => services[s] ?? s).join(', ') }}</p>
            <p v-if="r.dangerous_goods" class="font-semibold text-red-600">Marchandise dangereuse / reglementee</p>
            <h3 class="pt-3 font-semibold text-slate-900">Versions</h3>
            <ul>
                <li v-for="q in r.quotes" :key="q.reference">v{{ q.version }} · {{ q.reference }} · {{ money(q.total_amount) }} · {{ q.is_automatic ? 'auto' : 'revise' }} · {{ q.status_label }}<span v-if="q.order_reference" class="font-semibold text-emerald-700"> · commande {{ q.order_reference }}</span></li>
            </ul>
        </div>

        <form class="console-panel lg:col-span-3" @submit.prevent="submit">
            <h2 class="font-semibold text-slate-900">{{ closed ? 'Devis en vigueur' : 'Reviser le devis' }}</h2>
            <p v-if="closed" class="mt-1 text-sm text-slate-500">Demande cloturee : le devis ne peut plus etre modifie.</p>
            <table class="console-table mt-3">
                <thead><tr><th>Ligne</th><th>Type</th><th class="text-right">Montant</th><th></th></tr></thead>
                <tbody>
                    <tr v-for="(l, i) in form.lines" :key="i">
                        <td><input v-model="l.label" type="text" class="w-full rounded border-slate-300 text-sm" :disabled="closed" /></td>
                        <td>
                            <select v-model="l.kind" class="rounded border-slate-300 text-sm" :disabled="closed">
                                <option v-for="(label, k) in kinds" :key="k" :value="k">{{ label }}</option>
                            </select>
                        </td>
                        <td><input v-model.number="l.amount" type="number" min="0" class="w-32 rounded border-slate-300 text-right text-sm" :disabled="closed" /></td>
                        <td><button v-if="!closed" type="button" class="text-red-600" @click="removeLine(i)">×</button></td>
                    </tr>
                </tbody>
            </table>
            <p v-if="form.errors.lines" class="mt-1 text-xs text-red-600">{{ form.errors.lines }}</p>
            <div class="mt-3 flex items-center justify-between">
                <button v-if="!closed" type="button" class="text-sm font-semibold text-[#0972D3]" @click="addLine">+ Ajouter une ligne</button>
                <p class="text-lg font-bold text-slate-900">Total : {{ money(total) }}</p>
            </div>
            <div v-if="!closed" class="mt-4 grid gap-3 sm:grid-cols-3">
                <label class="flex items-center gap-2 text-sm"><input v-model="form.is_firm" type="checkbox" /> Prix ferme</label>
                <div>
                    <label class="text-xs text-slate-500">Delai (jours)</label>
                    <input v-model.number="form.transit_days" type="number" min="0" class="w-full rounded border-slate-300 text-sm" />
                </div>
                <div>
                    <label class="text-xs text-slate-500">Valable jusqu'au</label>
                    <input v-model="form.valid_until" type="date" class="w-full rounded border-slate-300 text-sm" />
                </div>
                <div class="sm:col-span-3">
                    <label class="text-xs text-slate-500">Non inclus</label>
                    <input v-model="form.exclusions" type="text" class="w-full rounded border-slate-300 text-sm" />
                </div>
                <div class="sm:col-span-3">
                    <label class="text-xs text-slate-500">Conditions</label>
                    <textarea v-model="form.conditions" rows="2" class="w-full rounded border-slate-300 text-sm"></textarea>
                </div>
                <button type="submit" class="btn-console-primary sm:col-span-3" :disabled="form.processing">Envoyer le devis revise au client</button>
            </div>
        </form>
    </div>
</template>
