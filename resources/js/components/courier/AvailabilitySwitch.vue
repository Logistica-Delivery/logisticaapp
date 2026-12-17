<template>
  <!-- Disponibilité du livreur, en petit dans l'en-tête à côté de la cloche -->
  <button
    type="button"
    :class="['tap flex h-9 shrink-0 items-center gap-1.5 rounded-full pl-1.5 pr-2.5 text-[13px] font-semibold text-white transition disabled:opacity-70', available ? 'bg-emerald-800' : 'bg-white/20']"
    role="switch"
    :aria-checked="available"
    :aria-label="available ? 'En service : touchez pour passer hors service' : 'Hors service : touchez pour commencer votre journée'"
    :disabled="busy"
    @click="toggle"
  >
    <span :class="['relative h-[18px] w-[30px] rounded-full transition', available ? 'bg-white/35' : 'bg-white/25']">
      <span :class="['absolute top-0.5 h-3.5 w-3.5 rounded-full bg-white shadow transition-all', available ? 'left-[14px]' : 'left-0.5']" />
    </span>
    {{ available ? 'En service' : 'Hors service' }}
  </button>
</template>

<script setup>
import { computed, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { currentPosition } from '../../composables/useGeolocation'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'

/** Interrupteur « En service / Hors service » de l'en-tête de l'application livreur */
const auth = useAuthStore()
const toasts = useToastStore()
const busy = ref(false)
const available = computed(() => !!auth.user?.courier?.is_available)

async function toggle() {
  busy.value = true
  try {
    const position = await currentPosition()
    const { data } = await http.patch('/courier/status', { is_available: !available.value, ...(position || {}) })
    if (auth.user?.courier) auth.user.courier.is_available = data.data.is_available
    toasts.success(data.data.is_available ? 'Vous êtes en service : vous recevez des missions.' : 'Vous êtes hors service : plus de nouvelles missions.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}
</script>
