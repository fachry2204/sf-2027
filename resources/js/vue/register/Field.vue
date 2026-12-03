<script setup>
import { computed, ref, useId } from 'vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    modelValue: String, label: String, error: String, hint: String, icon: String, wide: Boolean,
    type: { type: String, default: 'text' }, options: Array, placeholder: String,
});
const emit = defineEmits(['update:modelValue', 'change']);
const id = useId();
const visible = ref(false);
const inputType = computed(() => props.type === 'password' && visible.value ? 'text' : props.type);
</script>

<template>
    <div class="rg-field" :class="{ wide, invalid: error }">
        <label :for="id">{{ label }}</label>
        <div class="rg-control">
            <span v-if="icon" class="material-icons-outlined" aria-hidden="true">{{ icon }}</span>
            <select v-if="options" :id="id" v-bind="$attrs" :value="modelValue" :aria-invalid="!!error" :aria-describedby="`${id}-note`"
                @change="emit('update:modelValue', $event.target.value); emit('change')">
                <option value="">{{ placeholder }}</option>
                <option v-for="[value, text] in options" :key="value" :value="value">{{ text }}</option>
            </select>
            <input v-else :id="id" v-bind="$attrs" :type="inputType" :value="modelValue" :placeholder="placeholder" :aria-invalid="!!error" :aria-describedby="`${id}-note`"
                @input="emit('update:modelValue', $event.target.value)">
            <button v-if="type === 'password'" type="button" class="rg-eye" :aria-label="visible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" :aria-pressed="visible" @click="visible = !visible">
                <span class="material-icons-outlined" aria-hidden="true">{{ visible ? 'visibility' : 'visibility_off' }}</span>
            </button>
        </div>
        <small :id="`${id}-note`" :class="{ 'rg-error-text': error }">{{ error || hint }}</small>
    </div>
</template>
