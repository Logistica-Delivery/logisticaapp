<template>
  <!-- Panneau latéral « Modifier la course » : on reste sur la page (liste ou fiche) -->
  <Teleport to="body">
    <Transition name="edit-panel">
      <div v-if="order" class="fixed inset-0 z-50 flex justify-end bg-black/40" @click.self="close">
        <aside class="flex h-full w-full flex-col bg-white shadow-2xl sm:max-w-xl" role="dialog" aria-modal="true" :aria-label="`Modifier la course ${order.tracking_code}`">
          <header class="flex items-center justify-between gap-3 border-b px-4 py-3">
            <div class="min-w-0">
              <h2 class="font-semibold">Modifier la course</h2>
              <p class="truncate text-xs text-slate-600"><span class="font-mono">{{ order.tracking_code }}</span> · {{ order.status_label }}<template v-if="order.merchant"> · {{ order.merchant.business_name }}</template></p>
            </div>
            <button type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-slate-600 hover:bg-slate-100" aria-label="Fermer" @click="close"><Icone nom="fermer" /></button>
          </header>
          <div class="flex-1 overflow-y-auto px-4 pt-4">
            <OrderEditForm :key="order.id" :order="order" @saved="(o, fields) => $emit('saved', o, fields)" @refreshed="$emit('refreshed', $event)" @cancel="close" @dirty="dirty = $event" />
          </div>
        </aside>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { confirmDialog } from '../../composables/useDialog'
import Icone from '../ui/Icone.vue'
import OrderEditForm from './OrderEditForm.vue'

const props = defineProps({
  // Course à modifier ; null : panneau fermé
  order: { type: Object, default: null },
})
const emit = defineEmits(['close', 'saved', 'refreshed'])

const dirty = ref(false)
watch(() => props.order?.id, () => { dirty.value = false })

// Fermer sans enregistrer : on demande avant de perdre des changements
async function close() {
  if (dirty.value && !(await confirmDialog('Fermer sans enregistrer les modifications ?'))) return
  emit('close')
}

function onKey(e) {
  if (e.key === 'Escape' && props.order) close()
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<style>
.edit-panel-enter-active, .edit-panel-leave-active { transition: background-color .2s ease; }
.edit-panel-enter-active > aside, .edit-panel-leave-active > aside { transition: transform .22s ease; }
.edit-panel-enter-from, .edit-panel-leave-to { background-color: transparent; }
.edit-panel-enter-from > aside, .edit-panel-leave-to > aside { transform: translateX(100%); }
</style>
