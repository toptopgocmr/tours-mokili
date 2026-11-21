<script setup>
import MainLayout from '@/Layouts/MainLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({ layout: MainLayout });

// FRET : devis detaille (document imprimable), acceptation / refus, puis
// suivi de la commande (paiement, code de suivi).
const props = defineProps({
    request: { type: Object, required: true },
    services: { type: Object, default: () => ({}) },
    kinds: { type: Object, default: () => ({}) },
    client: { type: Object, default: () => ({}) },
    order: { type: Object, default: null },
});

const r = computed(() => props.request);
const current = computed(() => r.value.quotes.find((q) => q.status !== 'superseded') ?? r.value.quotes[0] ?? null);
const older = computed(() => r.value.quotes.filter((q) => q !== current.value));
const showOlder = ref(false);

const money = (v, c = 'XAF') => `${Number(v ?? 0).toLocaleString('fr-FR')} ${c === 'XAF' ? 'FCFA' : c}`;
const date = (d) => (d ? new Date(String(d).slice(0, 10) + 'T12:00:00').toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' }) : '');
const KIND_STYLE = { included: 'text-navy-900', estimated: 'text-amber-700', excluded: 'text-slate-400 line-through', third_party: 'text-slate-500 italic' };

const form = useForm({ accept_terms: false });
const accept = () => form.post(`/fret/devis/${current.value.reference}/accepter`);
const refuse = () => {
    if (confirm('Refuser ce devis ?')) router.post(`/fret/devis/${current.value.reference}/refuser`, {}, { preserveScroll: true });
};
const cancel = () => {
    if (confirm('Annuler cette commande ?')) router.post(`/fret/devis/${props.order.quote_reference}/annuler`, {}, { preserveScroll: true });
};
const print = () => window.print();

const details = computed(() =>
    [
        ['Mode', r.value.mode_label],
        ['Marchandise', r.value.cargo_label],
        ['Poids', r.value.weight_kg ? `${Number(r.value.weight_kg).toLocaleString('fr-FR')} kg` : null],
        ['Poids taxable', current.value?.chargeable_weight ? `${Number(current.value.chargeable_weight).toLocaleString('fr-FR')} kg` : null],
        ['Dimensions', r.value.dimensions],
        ['Volume', r.value.volume_m3 ? `${Number(r.value.volume_m3).toLocaleString('fr-FR')} m³` : null],
        ['Colis / unités', r.value.packages],
        ['Conteneur', r.value.container_type],
        ['Valeur déclarée', r.value.declared_value ? money(r.value.declared_value) : null],
        ['Enlèvement souhaité', r.value.desired_pickup_date ? date(r.value.desired_pickup_date) : null],
        ['Marchandise dangereuse', r.value.dangerous_goods ? 'Oui' : null],
    ].filter(([, v]) => v),
);
</script>

<template>
    <Head :title="`Devis ${current?.reference ?? r.reference}`" />
    <div class="mx-auto max-w-4xl px-4 py-8 sm:px-6">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2 print:hidden">
            <Link href="/fret/devis" class="text-sm text-slate-500 hover:text-navy-900">← Mes devis</Link>
            <div class="flex gap-2">
                <button type="button" class="btn-outline !py-2 text-sm" @click="print">Imprimer / PDF</button>
                <Link href="/fret/devis/nouveau" class="btn-outline !py-2 text-sm">Nouvelle demande</Link>
            </div>
        </div>

        <!-- Commande en cours -->
        <div v-if="order" class="mb-6 rounded-2xl border border-teal-200 bg-teal-50 p-5 print:hidden">
            <p class="text-xs font-bold uppercase tracking-wide text-teal-700">Commande {{ order.reference }}</p>
            <p class="mt-1 text-lg font-extrabold text-navy-900">{{ order.status_label }}</p>
            <p v-if="order.shipment" class="mt-1 text-sm text-navy-700">Code de suivi : <Link :href="`/fret/suivi/${order.shipment.tracking_code}`" class="font-bold text-teal-700 underline">{{ order.shipment.tracking_code }}</Link></p>
            <p v-if="order.pickup_instructions" class="mt-2 text-sm text-navy-700">{{ order.pickup_instructions }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <Link v-if="order.status === 'DEVIS_ACCEPTE' && order.booking_id" :href="`/checkout/${order.booking_id}`" class="btn-gold !py-2">Payer {{ money(order.total_amount, order.currency) }}</Link>
                <button v-if="order.status === 'DEVIS_ACCEPTE'" type="button" class="text-sm font-semibold text-red-600 hover:underline" @click="cancel">Annuler la commande</button>
            </div>
        </div>

        <!-- Document devis -->
        <article v-if="current" class="rounded-3xl bg-white p-6 shadow-xl ring-1 ring-black/5 sm:p-10 print:p-0 print:shadow-none print:ring-0">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-6">
                <div>
                    <img src="/images/logo.jpg" alt="MOKILI TOUR" class="h-16 rounded" />
                    <p class="mt-2 text-xs text-slate-500">MOKILI TOUR · Fret &amp; logistique<br />contact@mokilitour.com</p>
                </div>
                <div class="text-right">
                    <p class="text-2xl font-extrabold text-navy-900">DEVIS</p>
                    <p class="font-mono text-sm font-bold text-navy-700">{{ current.reference }} <span class="text-slate-400">· v{{ current.version }}</span></p>
                    <p class="mt-1 text-xs text-slate-500">Émis le {{ date(current.created_at) }}<br />Valable jusqu'au {{ date(current.valid_until) }}</p>
                    <span class="mt-2 inline-block rounded-full px-3 py-1 text-xs font-bold" :class="current.is_firm ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
                        {{ current.is_firm ? 'Prix ferme' : 'Estimation à confirmer' }}
                    </span>
                </div>
            </header>

            <div class="grid gap-6 border-b border-slate-200 py-6 sm:grid-cols-2">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Client</p>
                    <p class="mt-1 font-semibold text-navy-900">{{ r.contact_name || client.name }}</p>
                    <p class="text-sm text-slate-600">{{ r.contact_phone || client.phone }}<br />{{ client.email }}</p>
                    <p class="mt-1 text-xs text-slate-400">Demande {{ r.reference }}</p>
                </div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Trajet</p>
                    <p class="mt-1 text-lg font-bold text-navy-900">{{ r.origin_city }} ({{ r.origin_country }}) → {{ r.destination_city }} ({{ r.destination_country }})</p>
                    <p class="text-sm text-slate-600">{{ r.mode_label }} · {{ r.scope === 'national' ? 'National' : 'International' }}<template v-if="current.transit_days"> · délai indicatif {{ current.transit_days }} jour(s)</template></p>
                </div>
            </div>

            <div class="border-b border-slate-200 py-6">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Envoi</p>
                <p class="mt-1 text-sm text-navy-800">{{ r.description }}</p>
                <dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 text-sm sm:grid-cols-3">
                    <div v-for="[k, v] in details" :key="k"><dt class="inline text-slate-500">{{ k }} :</dt> <dd class="inline font-semibold text-navy-900">{{ v }}</dd></div>
                </dl>
                <p v-if="r.services?.length" class="mt-2 text-sm text-slate-600">Services : {{ r.services.map((s) => services[s] ?? s).join(', ') }}</p>
            </div>

            <table class="mt-6 w-full text-sm">
                <thead>
                    <tr class="border-b-2 border-navy-900 text-left text-xs uppercase tracking-wide text-slate-500">
                        <th class="py-2">Désignation</th>
                        <th class="py-2 text-right">Montant</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(l, i) in current.lines" :key="i" class="border-b border-slate-100">
                        <td class="py-2.5 pr-4" :class="KIND_STYLE[l.kind]">
                            {{ l.label }}
                            <span v-if="l.kind !== 'included'" class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold not-italic text-slate-600 no-underline">{{ kinds[l.kind] ?? l.kind }}</span>
                        </td>
                        <td class="whitespace-nowrap py-2.5 text-right font-semibold" :class="KIND_STYLE[l.kind]">{{ l.kind === 'third_party' && !Number(l.amount) ? 'Au réel' : money(l.amount, current.currency) }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="pt-4 text-right text-base font-bold text-navy-900">Total à payer</td>
                        <td class="whitespace-nowrap pt-4 text-right text-2xl font-extrabold text-navy-900">{{ money(current.total_amount, current.currency) }}</td>
                    </tr>
                </tfoot>
            </table>

            <div class="mt-6 space-y-2 rounded-2xl bg-slate-50 p-4 text-xs leading-relaxed text-slate-600">
                <p v-if="current.exclusions"><b class="text-navy-900">Non inclus :</b> {{ current.exclusions }}</p>
                <p v-if="current.conditions"><b class="text-navy-900">Conditions :</b> {{ current.conditions }}</p>
                <p>Paiement par Mobile Money après acceptation du devis. Le code de suivi est attribué dès l'acceptation.</p>
            </div>

            <!-- Reponse du client -->
            <div v-if="current.status === 'sent'" class="mt-6 rounded-2xl border-2 border-gold-400 p-5 print:hidden">
                <label class="flex items-start gap-2 text-sm text-navy-900">
                    <input v-model="form.accept_terms" type="checkbox" class="mt-0.5 rounded" />
                    <span>J'accepte le devis {{ current.reference }} de {{ money(current.total_amount, current.currency) }} et ses conditions.<template v-if="!current.is_firm"> Le montant pourra être ajusté après vérification au dépôt.</template></span>
                </label>
                <p v-if="form.errors.accept_terms || form.errors.quote" class="mt-1 text-xs text-red-600">{{ form.errors.accept_terms || form.errors.quote }}</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <button type="button" class="btn-gold" :disabled="form.processing" @click="accept">Accepter et payer</button>
                    <button type="button" class="btn-outline" @click="refuse">Refuser</button>
                </div>
            </div>
            <p v-else class="mt-6 rounded-xl bg-slate-100 p-3 text-center text-sm font-semibold text-slate-600 print:hidden">Devis {{ current.status_label?.toLowerCase() }}.</p>
        </article>

        <div v-if="older.length" class="mt-6 print:hidden">
            <button type="button" class="text-sm font-semibold text-navy-700 hover:underline" @click="showOlder = !showOlder">{{ showOlder ? 'Masquer' : 'Voir' }} les versions précédentes ({{ older.length }})</button>
            <ul v-if="showOlder" class="mt-2 space-y-1 text-sm text-slate-600">
                <li v-for="q in older" :key="q.reference">{{ q.reference }} · v{{ q.version }} · {{ money(q.total_amount, q.currency) }} · {{ q.status_label }}</li>
            </ul>
        </div>
    </div>
</template>

<style>
@media print {
    header.sticky, nav, footer { display: none !important; }
}
</style>
