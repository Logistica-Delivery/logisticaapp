<template>
  <Modal :open="!!user" :title="user ? `Supprimer ${user.name} ?` : ''" @close="close">
    <div v-if="user" class="space-y-3 text-sm">
      <p v-if="loading" class="text-slate-600">Vérification de l'historique du compte…</p>
      <p v-else-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-red-700" role="alert">{{ error }}</p>

      <template v-else-if="preview">
        <!-- Ce qui empêche la suppression -->
        <div v-if="preview.blockers.length" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-900" role="alert">
          <p class="font-semibold">Suppression impossible pour l'instant :</p>
          <ul class="mt-1 list-disc pl-5">
            <li v-for="b in preview.blockers" :key="b">{{ b }}</li>
          </ul>
          <p class="mt-2 text-xs">Réglez d'abord ces points, ou suspendez le compte en attendant.</p>
        </div>

        <template v-else>
          <p v-if="preview.mode === 'delete'" class="text-slate-700">
            Ce compte n'a <b>aucun historique</b> (ni course, ni argent, ni action enregistrée) : il est
            <b>supprimé définitivement</b>, avec sa fiche, sa photo et sa pièce d'identité. Son numéro pourra resservir.
          </p>
          <template v-else>
            <p class="text-slate-700">
              Ce compte a un historique : il est <b>gardé mais anonymisé</b>. Son nom devient « {{ archivedName }} » ;
              téléphone, e-mail, photo, pièce d'identité et positions sont effacés, et il ne peut plus se connecter.
              Son numéro pourra resservir.
            </p>
            <div class="rounded-lg bg-slate-50 p-3">
              <p class="font-semibold text-slate-700">Conservé pour les comptes et les statistiques :</p>
              <ul class="mt-1 list-disc pl-5 text-slate-600">
                <li v-for="h in preview.history" :key="h.label">{{ h.count }} {{ h.label }}</li>
              </ul>
            </div>
          </template>
          <p class="font-medium text-red-700">C'est définitif : on ne peut pas revenir en arrière.</p>
          <label class="block">
            <span class="text-slate-700">Tapez <b>SUPPRIMER</b> pour confirmer</span>
            <input v-model="typed" class="input mt-1" autocomplete="off" aria-label="Tapez SUPPRIMER pour confirmer">
          </label>
        </template>
      </template>

      <div class="flex gap-2">
        <button v-if="preview && !preview.blockers.length" type="button" class="btn-danger flex-1" :disabled="busy || typed.trim().toUpperCase() !== 'SUPPRIMER'" @click="remove">
          {{ busy ? 'Suppression…' : 'Supprimer le compte' }}
        </button>
        <button type="button" class="btn-secondary flex-1" @click="close">{{ preview?.blockers.length ? 'Fermer' : 'Annuler' }}</button>
      </div>
    </div>
  </Modal>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import http, { apiErrorMessage } from '../bootstrap/axios'
import Modal from './Modal.vue'
import { useToastStore } from '../stores/toasts'

/**
 * Suppression d'un compte (équipe, livreur, compte client) : aperçu du serveur (suppression définitive sans
 * historique, sinon anonymisé et archivé ; ce qui l'empêche), puis confirmation en tapant SUPPRIMER.
 * user : { id, name, courier? } ; émet « removed » (mode : delete ou archive) puis « close ».
 */
const props = defineProps({ user: { type: Object, default: null } })
const emit = defineEmits(['close', 'removed'])
const toasts = useToastStore()

const preview = ref(null)
const loading = ref(false)
const error = ref('')
const typed = ref('')
const busy = ref(false)

const archivedName = computed(() => `${props.user?.courier ? 'Livreur' : 'Compte'} supprimé n° ${props.user?.id}`)

watch(() => props.user, async (u) => {
  preview.value = null
  error.value = ''
  typed.value = ''
  if (!u) return
  loading.value = true
  try {
    preview.value = (await http.get(`/users/${u.id}/removal`)).data.data
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    loading.value = false
  }
}, { immediate: true })

function close() {
  emit('close')
}

async function remove() {
  busy.value = true
  try {
    const { data } = await http.delete(`/users/${props.user.id}`)
    toasts.success(data.data.message)
    emit('removed', data.data.mode)
    close()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}
</script>
