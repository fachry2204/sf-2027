<script setup>
import { onBeforeUnmount, ref } from 'vue';

const props = defineProps({ file: Object, label: String });
const dialog = ref(null);
const isPdf = props.file.type === 'application/pdf';
// The review step is rebuilt on every visit, so one URL per mount is enough.
const url = URL.createObjectURL(props.file);
onBeforeUnmount(() => URL.revokeObjectURL(url));
</script>

<template>
    <button type="button" class="rg-thumb" :aria-label="`Perbesar ${label}`" :title="file.name" @click="dialog.showModal()"><span v-if="isPdf" class="material-icons-outlined" aria-hidden="true">picture_as_pdf</span><img v-else :src="url" :alt="`Pratinjau ${label}`"></button>
    <dialog ref="dialog" class="rg-modal" :aria-label="`Pratinjau ${label}`" @click.self="dialog.close()">
        <header><strong>{{ label }}</strong><button type="button" aria-label="Tutup" @click="dialog.close()"><span class="material-icons-outlined" aria-hidden="true">close</span></button></header>
        <template v-if="isPdf">
            <iframe :src="url" :title="`Pratinjau ${label}`"></iframe>
            <a :href="url" target="_blank" rel="noopener">Buka PDF di tab baru</a>
        </template>
        <img v-else :src="url" :alt="`Pratinjau ${label}`">
    </dialog>
</template>
