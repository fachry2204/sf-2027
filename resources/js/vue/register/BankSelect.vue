<script setup>
import { computed, nextTick, ref, useId, watch } from 'vue';
import banks from './banks.js';

const props = defineProps({ modelValue: String, error: String });
const emit = defineEmits(['update:modelValue', 'blur']);
const id = useId();
const list = ref(null);
const query = ref(props.modelValue);
const open = ref(false);
const active = ref(0);
watch(() => props.modelValue, value => { query.value = value; });

// Every typed word must appear somewhere in the name or its extra search words, in any order.
const matches = computed(() => {
    const text = query.value.trim();
    const words = text === props.modelValue ? [] : text.toLowerCase().split(/\s+/);
    const found = banks.filter(([name, extra = '']) => words.every(word => `${name} ${extra}`.toLowerCase().includes(word)))
        .map(([name]) => [name, name]);
    // A bank missing from the list can still be chosen on purpose.
    return found.length ? found : [[text.slice(0, 100), `Gunakan “${text}” (belum ada di daftar)`]];
});
function show() { open.value = true; active.value = 0; }
function choose(value) { query.value = value; open.value = false; emit('update:modelValue', value); }
function move(by) {
    if (!open.value) return show();
    active.value = (active.value + by + matches.value.length) % matches.value.length;
    nextTick(() => list.value?.children[active.value]?.scrollIntoView({ block: 'nearest' }));
}
function enter(event) {
    if (!open.value) return;
    event.preventDefault();
    choose(matches.value[active.value][0]);
}
// Half-typed text is not a choice: fall back to the selected bank.
function leave() { open.value = false; query.value = props.modelValue; emit('blur'); }
</script>

<template>
    <div class="rg-field rg-combo" :class="{ invalid: error }">
        <label :for="id">Nama bank</label>
        <div class="rg-control">
            <span class="material-icons-outlined" aria-hidden="true">account_balance</span>
            <input :id="id" v-model="query" type="text" role="combobox" autocomplete="off" placeholder="Cari bank, misalnya BCA" :aria-expanded="open" :aria-controls="`${id}-list`"
                :aria-activedescendant="open ? `${id}-${active}` : undefined" :aria-invalid="!!error" :aria-describedby="`${id}-note`"
                @focus="show(); $event.target.select()" @click="open = true" @input="show" @blur="leave"
                @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter="enter" @keydown.esc="open = false">
            <span class="material-icons-outlined" aria-hidden="true">expand_more</span>
        </div>
        <ul v-show="open" :id="`${id}-list`" ref="list" role="listbox">
            <li v-for="([value, text], index) in matches" :id="`${id}-${index}`" :key="value" role="option" :aria-selected="index === active" @mousedown.prevent="choose(value)">{{ text }}</li>
        </ul>
        <small :id="`${id}-note`" :class="{ 'rg-error-text': error }">{{ error }}</small>
    </div>
</template>
