<script setup>
import { onBeforeUnmount, ref, useId, watch } from 'vue';

const props = defineProps({ file: Object, label: String, error: String });
const emit = defineEmits(['select']);
const id = useId();
const over = ref(false);
const preview = ref('');

function release() { if (preview.value) URL.revokeObjectURL(preview.value); preview.value = ''; }
// The File lives in the wizard, so the card shows it again after moving between steps.
watch(() => props.file, file => { release(); if (file?.type.startsWith('image/')) preview.value = URL.createObjectURL(file); }, { immediate: true });
onBeforeUnmount(release);

function pick(list) { if (list?.[0]) emit('select', list[0]); }
const size = bytes => bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
</script>

<template>
    <div class="rg-upload" :class="{ over, filled: file, invalid: error }"
        @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; pick($event.dataTransfer.files)">
        <strong>{{ label }}</strong>
        <input :id="id" class="visually-hidden" type="file" accept=".jpg,.jpeg,.png,.pdf" :aria-describedby="`${id}-note`" @change="pick($event.target.files); $event.target.value = ''">
        <div v-if="file" class="rg-upload__file">
            <img v-if="preview" :src="preview" :alt="`Pratinjau ${label}`">
            <span v-else class="material-icons-outlined" aria-hidden="true">description</span>
            <span><b>{{ file.name }}</b><small>{{ size(file.size) }}</small></span>
        </div>
        <span v-else class="material-icons-outlined rg-upload__icon" aria-hidden="true">cloud_upload</span>
        <small v-if="!file">Tarik berkas ke sini, atau</small>
        <div class="rg-upload__actions">
            <label :for="id">{{ file ? 'Ganti berkas' : 'Pilih berkas' }}</label>
            <button v-if="file" type="button" @click="emit('select', null)">Hapus</button>
        </div>
        <small :id="`${id}-note`" :class="{ 'rg-error-text': error }">{{ error || 'PDF, JPG, atau PNG. Maksimal 5 MB.' }}</small>
    </div>
</template>
