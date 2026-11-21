<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    business: { type: Object, required: true },
    formats: { type: Object, default: () => ({}) },
    seances: { type: Array, default: () => [] },
});

const isCinema = computed(() => props.business.category === 'cinema');

const form = useForm({
    title: '',
    format: isCinema.value ? 'film' : 'spectacle',
    genre: '',
    duration_minutes: '',
    language: isCinema.value ? 'VF' : '',
    age_rating: '',
    description: '',
    price: '',
    currency: 'XAF',
    capacity: 0,
    image: null,
    image_url: '',
    showtimes: [],
});

// Saisie des seances : une date + une ou plusieurs heures, ajoutees a la liste.
const day = ref('');
const hours = ref('14:00, 17:00, 20:00');
const addSeances = () => {
    if (!day.value) return;
    const list = hours.value.split(/[,;\s]+/).map((h) => h.trim()).filter((h) => /^\d{1,2}[:h]\d{2}$/.test(h));
    for (const h of list) {
        const [hh, mm] = h.replace('h', ':').split(':');
        const value = `${day.value}T${hh.padStart(2, '0')}:${mm}`;
        if (!form.showtimes.includes(value)) form.showtimes.push(value);
    }
    form.showtimes.sort();
};
const removeSeance = (i) => form.showtimes.splice(i, 1);

const preview = ref(null);
const onImage = (e) => {
    const file = e.target.files[0];
    if (!file) return;
    form.image = file;
    preview.value = URL.createObjectURL(file);
};

const submit = () => {
    form.post(`/admin/partenaires/${props.business.id}/programme`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            preview.value = null;
        },
    });
};

const fmtDate = (iso) => new Date(iso).toLocaleString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

// Programme regroupe par titre.
const groups = computed(() => {
    const map = new Map();
    for (const s of props.seances) {
        const key = `${s.title.toLowerCase()}|${s.format}`;
        if (!map.has(key)) map.set(key, { title: s.title, format: s.format, genre: s.genre, image_url: s.image_url, seances: [] });
        map.get(key).seances.push(s);
    }
    return [...map.values()];
});

const remove = (ids, label) => {
    if (confirm(`Supprimer ${label} ?`)) router.post(`/admin/partenaires/${props.business.id}/programme/supprimer`, { ids }, { preserveScroll: true });
};
</script>

<template>
    <Head :title="`Programme - ${business.name}`" />

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <Link href="/admin/partenaires?category=cinema" class="text-sm text-slate-500 hover:underline">← Societes partenaires</Link>
            <h1 class="text-xl font-bold text-slate-900">Programme · {{ business.name }}</h1>
            <p class="text-sm text-slate-500">
                {{ isCinema ? 'Films et series' : 'Spectacles et concerts' }} a l'affiche, avec leurs seances. Chaque seance est mise en vente
                sur le site et l'application (achat de billets, paiement Mobile Money).
            </p>
        </div>
        <a :href="`/partenaires/${business.slug}`" target="_blank" class="btn-console-secondary">Voir la fiche publique</a>
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        <form class="console-panel grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-2 self-start" @submit.prevent="submit">
            <h2 class="sm:col-span-2 font-semibold text-slate-900">Ajouter au programme</h2>
            <div class="sm:col-span-2">
                <label class="text-sm font-medium text-slate-700">Titre</label>
                <input v-model="form.title" type="text" class="mt-1 w-full rounded border-slate-300" required :placeholder="isCinema ? 'Ex. : titre du film ou de la serie' : 'Ex. : nom du spectacle'" />
                <p v-if="form.errors.title" class="mt-1 text-xs text-red-600">{{ form.errors.title }}</p>
            </div>
            <div>
                <label class="text-sm font-medium text-slate-700">Type</label>
                <select v-model="form.format" class="mt-1 w-full rounded border-slate-300">
                    <option v-for="(label, key) in formats" :key="key" :value="key">{{ label }}</option>
                </select>
            </div>
            <div>
                <label class="text-sm font-medium text-slate-700">Genre</label>
                <input v-model="form.genre" type="text" class="mt-1 w-full rounded border-slate-300" placeholder="Action, Comedie, Drame..." />
            </div>
            <div>
                <label class="text-sm font-medium text-slate-700">Duree (minutes)</label>
                <input v-model.number="form.duration_minutes" type="number" min="1" class="mt-1 w-full rounded border-slate-300" />
            </div>
            <div>
                <label class="text-sm font-medium text-slate-700">Langue / version</label>
                <input v-model="form.language" type="text" maxlength="20" class="mt-1 w-full rounded border-slate-300" placeholder="VF, VOSTFR, Lingala..." />
            </div>
            <div>
                <label class="text-sm font-medium text-slate-700">Public</label>
                <input v-model="form.age_rating" type="text" maxlength="10" class="mt-1 w-full rounded border-slate-300" placeholder="Tous publics, -12, -16" />
            </div>
            <div>
                <label class="text-sm font-medium text-slate-700">Places par seance</label>
                <input v-model.number="form.capacity" type="number" min="0" class="mt-1 w-full rounded border-slate-300" />
                <p class="mt-1 text-xs text-slate-500">0 = pas de limite</p>
            </div>
            <div>
                <label class="text-sm font-medium text-slate-700">Prix du billet</label>
                <input v-model.number="form.price" type="number" min="0" step="1" class="mt-1 w-full rounded border-slate-300" required />
                <p v-if="form.errors.price" class="mt-1 text-xs text-red-600">{{ form.errors.price }}</p>
            </div>
            <div>
                <label class="text-sm font-medium text-slate-700">Devise</label>
                <input v-model="form.currency" type="text" maxlength="3" class="mt-1 w-full rounded border-slate-300" required />
            </div>
            <div class="sm:col-span-2">
                <label class="text-sm font-medium text-slate-700">Affiche officielle</label>
                <div class="mt-1 flex items-center gap-3">
                    <img v-if="preview" :src="preview" class="h-20 w-14 rounded border object-cover" />
                    <input type="file" accept="image/*" class="text-sm" @change="onImage" />
                </div>
                <input v-model="form.image_url" type="url" class="mt-2 w-full rounded border-slate-300 text-sm" placeholder="... ou lien de l'affiche (https://...)" />
                <p v-if="form.errors.image || form.errors.image_url" class="mt-1 text-xs text-red-600">{{ form.errors.image || form.errors.image_url }}</p>
            </div>
            <div class="sm:col-span-2">
                <label class="text-sm font-medium text-slate-700">Synopsis</label>
                <textarea v-model="form.description" rows="3" class="mt-1 w-full rounded border-slate-300"></textarea>
            </div>
            <div class="sm:col-span-2 rounded-lg border border-slate-200 bg-slate-50 p-3">
                <p class="text-sm font-medium text-slate-700">Seances</p>
                <div class="mt-2 flex flex-wrap items-end gap-2">
                    <div>
                        <label class="text-xs text-slate-500">Date</label>
                        <input v-model="day" type="date" class="block rounded border-slate-300 text-sm" />
                    </div>
                    <div class="flex-1">
                        <label class="text-xs text-slate-500">Heures (separees par des virgules)</label>
                        <input v-model="hours" type="text" class="block w-full rounded border-slate-300 text-sm" />
                    </div>
                    <button type="button" class="btn-console-secondary" @click="addSeances">Ajouter</button>
                </div>
                <div v-if="form.showtimes.length" class="mt-3 flex flex-wrap gap-2">
                    <span v-for="(t, i) in form.showtimes" :key="t" class="inline-flex items-center gap-1 rounded-full bg-white px-3 py-1 text-xs font-semibold text-slate-700 ring-1 ring-slate-200">
                        {{ fmtDate(t) }}
                        <button type="button" class="text-red-500" @click="removeSeance(i)">×</button>
                    </span>
                </div>
                <p v-else class="mt-2 text-xs text-slate-500">Choisissez une date et des heures, puis « Ajouter ». Repetez pour chaque jour.</p>
                <p v-if="form.errors.showtimes" class="mt-1 text-xs text-red-600">{{ form.errors.showtimes }}</p>
            </div>
            <button type="submit" class="btn-console-primary sm:col-span-2" :disabled="form.processing || !form.showtimes.length">
                Mettre en vente {{ form.showtimes.length ? `(${form.showtimes.length} seance${form.showtimes.length > 1 ? 's' : ''})` : '' }}
            </button>
        </form>

        <div class="lg:col-span-3 space-y-4">
            <div v-if="!groups.length" class="console-panel text-center text-sm text-slate-500">
                Aucune seance a venir. Ajoutez le programme de la semaine avec le formulaire.
            </div>
            <div v-for="g in groups" :key="g.title + g.format" class="console-panel">
                <div class="flex items-start gap-3">
                    <img v-if="g.image_url" :src="g.image_url" class="h-20 w-14 shrink-0 rounded object-cover" />
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-semibold uppercase text-purple-700">{{ formats[g.format] ?? g.format }}<template v-if="g.genre"> · {{ g.genre }}</template></p>
                        <p class="font-semibold text-slate-900">{{ g.title }}</p>
                    </div>
                    <button class="text-sm font-semibold text-red-600 hover:underline" @click="remove(g.seances.map((s) => s.id), `toutes les seances de « ${g.title} »`)">Tout supprimer</button>
                </div>
                <table class="console-table mt-3">
                    <thead>
                        <tr><th>Seance</th><th>Version</th><th>Prix</th><th>Vendus</th><th></th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in g.seances" :key="s.id">
                            <td class="whitespace-nowrap font-medium">{{ fmtDate(s.starts_at) }} <span v-if="!s.visible" class="console-badge console-badge-neutral ml-1">Retiree</span></td>
                            <td>{{ s.language || '—' }}</td>
                            <td class="whitespace-nowrap">{{ Number(s.price).toLocaleString('fr-FR') }} {{ s.currency }}</td>
                            <td>{{ s.sold }}<template v-if="s.capacity"> / {{ s.capacity }}</template></td>
                            <td class="text-right"><button class="text-sm text-red-600 hover:underline" @click="remove([s.id], 'cette seance')">Supprimer</button></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
