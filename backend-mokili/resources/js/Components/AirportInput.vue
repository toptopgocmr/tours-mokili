<script setup>
// Champ aeroport avec autocompletion (ville, code IATA, nom, pays).
import axios from 'axios';
import { onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    modelValue: { type: String, default: '' },
    label: { type: String, default: '' },
    placeholder: { type: String, default: 'Ville ou aeroport' },
    initialLabel: { type: String, default: '' },
    suggestions: { type: Array, default: () => [] },
    error: { type: String, default: '' },
    // Titre affiche au-dessus des suggestions (ex. « Destinations depuis Brazzaville »)
    suggestionsTitle: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue', 'picked']);

const text = ref(props.initialLabel || props.modelValue || '');
const results = ref([]);
const open = ref(false);
const highlighted = ref(0);
const showingSuggestions = ref(false);
let timer = null;

watch(() => props.initialLabel, (v) => { if (v && !text.value) text.value = v; });

const fetch = (q) => {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        try {
            const { data } = await axios.get('/voyage/vols/aeroports', { params: { q } });
            results.value = data;
            showingSuggestions.value = false;
            highlighted.value = 0;
        } catch {
            results.value = [];
        }
    }, 180);
};

const onInput = () => {
    open.value = true;
    emit('update:modelValue', '');
    if (text.value.trim().length >= 1) fetch(text.value.trim());
    else useSuggestions();
};

const useSuggestions = () => {
    results.value = props.suggestions;
    showingSuggestions.value = props.suggestions.length > 0;
    highlighted.value = 0;
};

const onFocus = () => {
    open.value = true;
    // Champ vide (ou valeur deja choisie) : on propose les suggestions
    if (props.suggestions.length && (!text.value.trim() || props.modelValue)) useSuggestions();
    if (!results.value.length) fetch('');
};

// Nouvelles suggestions (ex. destinations d'un autre aeroport de depart)
watch(() => props.suggestions, () => {
    if (open.value && (!text.value.trim() || props.modelValue)) useSuggestions();
});

const pick = (a) => {
    text.value = `${a.city} (${a.iata_code})`;
    emit('update:modelValue', a.iata_code);
    emit('picked', a);
    open.value = false;
};

const onKey = (e) => {
    if (!open.value || !results.value.length) return;
    if (e.key === 'ArrowDown') { highlighted.value = (highlighted.value + 1) % results.value.length; e.preventDefault(); }
    if (e.key === 'ArrowUp') { highlighted.value = (highlighted.value - 1 + results.value.length) % results.value.length; e.preventDefault(); }
    if (e.key === 'Enter') { pick(results.value[highlighted.value]); e.preventDefault(); }
};

const close = () => setTimeout(() => (open.value = false), 150);
const listEl = ref(null);
watch(highlighted, (i) => listEl.value?.querySelector(`[data-i="${i}"]`)?.scrollIntoView({ block: 'nearest' }));
const setText = (v) => (text.value = v);
defineExpose({ setText, text });
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="relative">
        <label v-if="label" class="mb-1 block text-xs font-semibold uppercase tracking-wide text-navy-500">{{ label }}</label>
        <input
            v-model="text"
            type="text"
            autocomplete="off"
            :placeholder="placeholder"
            class="w-full rounded-xl border-gray-200 text-sm focus:border-gold-600 focus:ring-gold-600"
            :class="error && 'border-red-400'"
            @input="onInput"
            @focus="onFocus"
            @blur="close"
            @keydown="onKey"
        />
        <p v-if="error" class="mt-1 text-xs text-red-600">{{ error }}</p>
        <!-- Liste facon Booking : groupes (meilleurs prix, populaires, continents), drapeau, prix -->
        <div v-if="open && results.length" ref="listEl" class="absolute left-0 z-30 mt-2 max-h-[420px] w-full min-w-[300px] overflow-auto rounded-2xl border border-gray-100 bg-white shadow-[0_12px_40px_rgba(5,15,33,0.18)] sm:min-w-[380px]">
            <p v-if="showingSuggestions && suggestionsTitle && !results[0]?.group" class="sticky top-0 z-10 border-b bg-white px-4 py-2.5 text-xs font-bold uppercase tracking-wide text-navy-500">{{ suggestionsTitle }}</p>
            <template v-for="(a, i) in results" :key="a.iata_code">
                <p v-if="a.group && a.group !== results[i - 1]?.group" class="sticky top-0 z-10 flex items-center gap-2 border-y border-gray-100 bg-gray-50/95 px-4 py-2 text-xs font-bold uppercase tracking-wide text-navy-700 backdrop-blur">
                    <span v-if="i === 0 && a.price_from" class="text-gold-600">★</span>{{ a.group }}
                </p>
                <button
                    type="button"
                    :data-i="i"
                    class="flex w-full items-center gap-3 px-4 py-2.5 text-left transition"
                    :class="i === highlighted ? 'bg-navy-50' : 'hover:bg-navy-50/60'"
                    @mousedown.prevent="pick(a)"
                    @mouseenter="highlighted = i"
                >
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-navy-50 text-navy-700">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21 16v-2l-8-5V3.5a1.5 1.5 0 0 0-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5l8 2.5Z" /></svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-navy-900">{{ a.city }} <span class="font-normal text-navy-400">({{ a.iata_code }})</span></span>
                        <span class="flex items-center gap-1.5 truncate text-xs text-navy-500">
                            <img v-if="a.country_code" :src="`https://flagcdn.com/w20/${a.country_code.toLowerCase()}.png`" alt="" class="h-2.5 w-3.5 shrink-0 rounded-[2px] object-cover" loading="lazy" />
                            <span class="truncate">{{ a.name }}<span v-if="a.country_name">, {{ a.country_name }}</span></span>
                        </span>
                    </span>
                    <span v-if="a.price_from" class="shrink-0 text-right leading-tight">
                        <span class="block text-[10px] text-navy-400">des</span>
                        <span class="text-sm font-bold text-gold-600">{{ Number(a.price_from).toLocaleString('fr-FR') }}</span>
                        <span class="text-[10px] font-semibold text-gold-600"> {{ !a.currency || a.currency === 'XAF' ? 'FCFA' : a.currency }}</span>
                    </span>
                </button>
            </template>
        </div>
    </div>
</template>
