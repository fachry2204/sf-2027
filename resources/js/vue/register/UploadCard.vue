<script setup>
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';

const props = defineProps({ file: Object, label: String, error: String, pdf: Boolean });
const isPdf = computed(() => props.file?.type === 'application/pdf');
const emit = defineEmits(['select']);
const id = useId();
const over = ref(false);
const preview = ref('');
const dialog = ref(null);

function release() { if (preview.value) URL.revokeObjectURL(preview.value); preview.value = ''; }
// The File lives in the wizard, so the card shows it again after moving between steps.
watch(() => props.file, file => { release(); if (file?.type.startsWith('image/') || (props.pdf && file?.type === 'application/pdf')) preview.value = URL.createObjectURL(file); }, { immediate: true });
onBeforeUnmount(release);

function pick(list) { if (list?.[0]) emit('select', list[0]); }
const size = bytes => bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
</script>

<template>
    <div class="rg-doc">
        <div class="rg-upload" :class="{ over, filled: file, invalid: error }"
            @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="over = false; pick($event.dataTransfer.files)">
            <strong>{{ label }}</strong>
            <input :id="id" class="visually-hidden" type="file" :accept="pdf ? '.jpg,.jpeg,.png,.pdf' : '.jpg,.jpeg,.png'" :aria-describedby="`${id}-note`" @change="pick($event.target.files); $event.target.value = ''">
            <div v-if="file" class="rg-upload__file">
                <span class="material-icons-outlined" aria-hidden="true">{{ isPdf ? 'picture_as_pdf' : 'image' }}</span>
                <span><b>{{ file.name }}</b><small>{{ size(file.size) }}</small></span>
            </div>
            <span v-else class="material-icons-outlined rg-upload__icon" aria-hidden="true">cloud_upload</span>
            <small v-if="!file">Tarik berkas ke sini, atau</small>
            <div class="rg-upload__actions">
                <label :for="id">{{ file ? 'Ganti berkas' : 'Pilih berkas' }}</label>
                <button v-if="file" type="button" @click="emit('select', null)">Hapus</button>
            </div>
            <small :id="`${id}-note`" :class="{ 'rg-error-text': error }">{{ error || `${pdf ? 'JPG, PNG, atau PDF' : 'JPG atau PNG'}. Maksimal 5 MB.` }}</small>
        </div>
        <button type="button" class="rg-doc__preview" :disabled="!preview" :aria-label="preview ? `Perbesar ${label}` : `Belum ada pratinjau ${label}`" @click="dialog.showModal()">
            <template v-if="preview && isPdf"><span class="material-icons-outlined" aria-hidden="true">picture_as_pdf</span>Lihat PDF</template>
            <img v-else-if="preview" :src="preview" :alt="`Pratinjau ${label}`">
            <template v-else><span class="material-icons-outlined" aria-hidden="true">image</span>Pratinjau</template>
        </button>
        <!-- A click on the backdrop lands on the dialog itself. -->
        <dialog ref="dialog" class="rg-modal" :aria-label="`Pratinjau ${label}`" @click.self="dialog.close()">
            <header><strong>{{ label }}</strong><button type="button" aria-label="Tutup" @click="dialog.close()"><span class="material-icons-outlined" aria-hidden="true">close</span></button></header>
            <template v-if="preview && isPdf">
                <iframe :src="preview" :title="`Pratinjau ${label}`"></iframe>
                <!-- Some phone browsers cannot show a PDF inside a frame. -->
                <a :href="preview" target="_blank" rel="noopener">Buka PDF di tab baru</a>
            </template>
            <img v-else-if="preview" :src="preview" :alt="`Pratinjau ${label}`">
        </dialog>
    </div>
</template>
