<script setup>
import MainLayout from '@/Layouts/MainLayout.vue';
import PhotoHero from '@/Components/PhotoHero.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: MainLayout });

// FRET : demande de devis. Le devis detaille est calcule des l'envoi
// (trajet, mode, poids / dimensions, type de marchandise, services).
const props = defineProps({
    offer: { type: Object, default: null },
    cargoTypes: { type: Object, default: () => ({}) },
    services: { type: Object, default: () => ({}) },
    countries: { type: Object, default: () => ({}) },
    prefill: { type: Object, default: () => ({}) },
    contact: { type: Object, default: () => ({}) },
});

const form = useForm({
    offer_slug: props.offer?.slug ?? null,
    mode: props.offer?.mode ?? props.prefill.mode ?? 'route',
    origin_city: props.offer?.origin_city ?? 'Brazzaville',
    origin_country: props.offer?.origin_country ?? 'CG',
    destination_city: props.offer?.destination_city ?? '',
    destination_country: props.offer?.destination_country ?? 'CG',
    cargo_type: props.prefill.cargo_type ?? 'colis',
    description: '',
    weight_kg: props.prefill.weight_kg ?? '',
    volume_m3: '',
    dimensions: '',
    packages: 1,
    load_type: 'LCL',
    container_type: '20GP',
    declared_value: '',
    desired_pickup_date: '',
    services: [],
    dangerous_goods: false,
    contact_name: props.contact.name ?? '',
    contact_phone: props.contact.phone ?? '',
});

const MODES = [
    { key: 'route', label: 'Routier', hint: 'Camion, au Congo et vers les pays voisins' },
    { key: 'air', label: 'Aérien', hint: 'Rapide, pour colis et documents' },
    { key: 'mer', label: 'Maritime', hint: 'Groupage (LCL) ou conteneur complet (FCL)' },
];
const isSea = computed(() => form.mode === 'mer');
const isFcl = computed(() => isSea.value && (form.load_type === 'FCL' || form.cargo_type === 'conteneur'));
const needsWeight = computed(() => !isFcl.value);
const today = new Date().toISOString().slice(0, 10);

const toggleService = (k) => {
    const i = form.services.indexOf(k);
    if (i >= 0) form.services.splice(i, 1);
    else form.services.push(k);
};

const submit = () =>
    form
        .transform((d) => ({
            ...d,
            load_type: d.mode === 'mer' ? (d.cargo_type === 'conteneur' ? 'FCL' : d.load_type) : null,
            container_type: d.mode === 'mer' && (d.load_type === 'FCL' || d.cargo_type === 'conteneur') ? d.container_type : d.cargo_type === 'conteneur' ? d.container_type : null,
            weight_kg: d.weight_kg === '' ? null : d.weight_kg,
            volume_m3: d.volume_m3 === '' ? null : d.volume_m3,
            declared_value: d.declared_value === '' ? null : d.declared_value,
            desired_pickup_date: d.desired_pickup_date || null,
        }))
        .post('/fret/devis');
</script>

<template>
    <Head title="Demander un devis fret" />
    <PhotoHero tag="div" class="pb-20 pt-10" veil="left">
        <div class="mx-auto max-w-5xl px-6">
            <Link href="/fret" class="text-sm text-white/80 hover:text-gold-400">← Fret &amp; logistique</Link>
            <h1 class="mt-2 text-3xl font-extrabold text-white sm:text-4xl">Demander un devis</h1>
            <p class="mt-2 max-w-2xl text-sm text-navy-100 sm:text-base">Décrivez votre envoi : le devis détaillé (transport, frais, services) s'affiche aussitôt. Vous l'acceptez en ligne, puis vous payez par Mobile Money.</p>
        </div>
    </PhotoHero>

    <form class="mx-auto -mt-12 max-w-5xl space-y-6 px-4 pb-16 sm:px-6" @submit.prevent="submit">
        <section class="rounded-3xl bg-white p-5 shadow-xl ring-1 ring-black/5 sm:p-8">
            <p v-if="offer" class="mb-4 rounded-xl bg-navy-50 p-3 text-sm text-navy-800">Offre choisie : <b>{{ offer.title }}</b> ({{ Number(offer.price_per_kg).toLocaleString('fr-FR') }} FCFA / kg)</p>
            <h2 class="text-lg font-extrabold text-navy-900">1. Trajet et mode de transport</h2>
            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                <button
                    v-for="m in MODES"
                    :key="m.key"
                    type="button"
                    class="rounded-2xl border-2 p-4 text-left transition"
                    :class="form.mode === m.key ? 'border-navy-900 bg-navy-50/60' : 'border-slate-200 hover:border-navy-300'"
                    @click="form.mode = m.key"
                >
                    <span class="block font-bold text-navy-900">{{ m.label }}</span>
                    <span class="block text-xs text-slate-500">{{ m.hint }}</span>
                </button>
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Départ</p>
                    <input v-model="form.origin_city" type="text" placeholder="Ville" class="mt-2 w-full rounded-lg border-slate-300" required />
                    <select v-model="form.origin_country" class="mt-2 w-full rounded-lg border-slate-300">
                        <option v-for="(name, code) in countries" :key="code" :value="code">{{ name }}</option>
                    </select>
                    <p v-if="form.errors.origin_city" class="mt-1 text-xs text-red-600">{{ form.errors.origin_city }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Arrivée</p>
                    <input v-model="form.destination_city" type="text" placeholder="Ville (ex. Pointe-Noire, Paris)" class="mt-2 w-full rounded-lg border-slate-300" required />
                    <select v-model="form.destination_country" class="mt-2 w-full rounded-lg border-slate-300">
                        <option v-for="(name, code) in countries" :key="code" :value="code">{{ name }}</option>
                    </select>
                    <p v-if="form.errors.destination_city" class="mt-1 text-xs text-red-600">{{ form.errors.destination_city }}</p>
                </div>
            </div>
        </section>

        <section class="rounded-3xl bg-white p-5 shadow-xl ring-1 ring-black/5 sm:p-8">
            <h2 class="text-lg font-extrabold text-navy-900">2. Votre envoi</h2>
            <div class="mt-3 flex flex-wrap gap-2">
                <button
                    v-for="(label, key) in cargoTypes"
                    :key="key"
                    type="button"
                    class="rounded-full border px-4 py-2 text-sm font-semibold transition"
                    :class="form.cargo_type === key ? 'border-navy-900 bg-navy-900 text-white' : 'border-slate-200 text-navy-700 hover:border-navy-300'"
                    @click="form.cargo_type = key"
                >{{ label }}</button>
            </div>
            <div v-if="isSea && form.cargo_type !== 'conteneur'" class="mt-4 flex flex-wrap gap-2">
                <button v-for="l in ['LCL', 'FCL']" :key="l" type="button" class="rounded-lg border px-3 py-1.5 text-sm font-semibold" :class="form.load_type === l ? 'border-teal-600 bg-teal-50 text-teal-800' : 'border-slate-200 text-slate-600'" @click="form.load_type = l">
                    {{ l === 'LCL' ? 'Groupage (LCL)' : 'Conteneur complet (FCL)' }}
                </button>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <div v-if="needsWeight">
                    <label class="text-sm font-medium text-navy-900">Poids total (kg)</label>
                    <input v-model="form.weight_kg" type="number" min="0.1" step="0.1" class="mt-1 w-full rounded-lg border-slate-300" />
                    <p v-if="form.errors.weight_kg" class="mt-1 text-xs text-red-600">{{ form.errors.weight_kg }}</p>
                </div>
                <div v-if="form.cargo_type === 'conteneur' || isFcl">
                    <label class="text-sm font-medium text-navy-900">Type de conteneur</label>
                    <select v-model="form.container_type" class="mt-1 w-full rounded-lg border-slate-300">
                        <option value="20GP">20 pieds (20GP)</option>
                        <option value="40GP">40 pieds (40GP)</option>
                        <option value="40HC">40 pieds High Cube (40HC)</option>
                    </select>
                    <p v-if="form.errors.container_type" class="mt-1 text-xs text-red-600">{{ form.errors.container_type }}</p>
                </div>
                <div v-if="!isFcl && form.cargo_type !== 'vehicule'">
                    <label class="text-sm font-medium text-navy-900">Dimensions d'un colis (cm)</label>
                    <input v-model="form.dimensions" type="text" placeholder="L x l x H, ex. 60x40x40" class="mt-1 w-full rounded-lg border-slate-300" />
                </div>
                <div v-if="isSea && !isFcl">
                    <label class="text-sm font-medium text-navy-900">Volume total (m³)</label>
                    <input v-model="form.volume_m3" type="number" min="0.001" step="0.01" class="mt-1 w-full rounded-lg border-slate-300" />
                </div>
                <div>
                    <label class="text-sm font-medium text-navy-900">{{ form.cargo_type === 'vehicule' ? 'Nombre de véhicules' : isFcl ? 'Nombre de conteneurs' : 'Nombre de colis' }}</label>
                    <input v-model.number="form.packages" type="number" min="1" class="mt-1 w-full rounded-lg border-slate-300" />
                </div>
                <div>
                    <label class="text-sm font-medium text-navy-900">Valeur déclarée (FCFA)</label>
                    <input v-model="form.declared_value" type="number" min="0" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Pour l'assurance" />
                </div>
                <div>
                    <label class="text-sm font-medium text-navy-900">Date d'enlèvement souhaitée</label>
                    <input v-model="form.desired_pickup_date" type="date" :min="today" class="mt-1 w-full rounded-lg border-slate-300" />
                </div>
            </div>
            <div class="mt-4">
                <label class="text-sm font-medium text-navy-900">Description de la marchandise</label>
                <textarea v-model="form.description" rows="3" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Ex. 2 cartons de vêtements et d'objets d'art, fragiles" required></textarea>
                <p v-if="form.errors.description" class="mt-1 text-xs text-red-600">{{ form.errors.description }}</p>
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm text-navy-800">
                <input v-model="form.dangerous_goods" type="checkbox" class="rounded" /> Marchandise dangereuse ou réglementée (batteries, liquides inflammables, produits chimiques...)
            </label>
        </section>

        <section class="rounded-3xl bg-white p-5 shadow-xl ring-1 ring-black/5 sm:p-8">
            <h2 class="text-lg font-extrabold text-navy-900">3. Services souhaités</h2>
            <div class="mt-3 grid gap-2 sm:grid-cols-3">
                <button
                    v-for="(label, key) in services"
                    :key="key"
                    type="button"
                    class="flex items-center gap-2 rounded-xl border px-3 py-2.5 text-left text-sm font-semibold transition"
                    :class="form.services.includes(key) ? 'border-teal-600 bg-teal-50 text-teal-800' : 'border-slate-200 text-navy-700 hover:border-navy-300'"
                    @click="toggleService(key)"
                >
                    <span class="flex h-5 w-5 items-center justify-center rounded border" :class="form.services.includes(key) ? 'border-teal-600 bg-teal-600 text-white' : 'border-slate-300'">{{ form.services.includes(key) ? '✓' : '' }}</span>
                    {{ label }}
                </button>
            </div>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="text-sm font-medium text-navy-900">Nom du contact</label>
                    <input v-model="form.contact_name" type="text" class="mt-1 w-full rounded-lg border-slate-300" />
                </div>
                <div>
                    <label class="text-sm font-medium text-navy-900">Téléphone</label>
                    <input v-model="form.contact_phone" type="tel" class="mt-1 w-full rounded-lg border-slate-300" placeholder="+242 06 ..." />
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-slate-500">Le devis est calculé automatiquement puis vérifié par l'équipe MOKILI TOUR. Aucun paiement avant votre acceptation.</p>
            <button type="submit" class="btn-gold px-10" :disabled="form.processing">Calculer mon devis</button>
        </div>
    </form>
</template>
