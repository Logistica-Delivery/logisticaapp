<template>
  <!-- Choix en grandes cartes (back-office), comme ChoiceChips dans l'application client -->
  <div :class="['grid gap-2', columns === 3 ? 'sm:grid-cols-3' : columns === 2 ? 'grid-cols-2' : 'grid-cols-1']" role="radiogroup" :aria-label="label">
    <button
      v-for="option in options"
      :key="String(option.value)"
      type="button"
      role="radio"
      :aria-checked="modelValue === option.value"
      :disabled="option.disabled"
      :class="[
        'min-h-16 rounded-xl px-4 py-2.5 text-left transition disabled:cursor-not-allowed disabled:opacity-50',
        modelValue === option.value ? 'border-2 border-texte bg-slate-50' : 'border border-slate-300 bg-white hover:bg-slate-50',
        invalid ? 'ring-2 ring-red-500' : '',
      ]"
      @click="option.disabled || $emit('update:modelValue', option.value)"
    >
      <span class="flex items-center gap-2 font-semibold text-texte">
        <Icone v-if="option.icon" :nom="option.icon" taille="petite" />{{ option.label }}
      </span>
      <span v-if="option.description" class="block text-sm text-texte-secondaire">{{ option.description }}</span>
    </button>
  </div>
</template>

<script setup>
import Icone from './ui/Icone.vue'

defineProps({
  modelValue: { type: [String, Number, Boolean, null], default: null },
  options: { type: Array, required: true }, // { value, label, description?, icon?, disabled? }
  columns: { type: Number, default: 2 },
  label: { type: String, default: '' },
  invalid: { type: Boolean, default: false },
})
defineEmits(['update:modelValue'])
</script>
