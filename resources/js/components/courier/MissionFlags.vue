<script>
import { defineComponent, h } from 'vue'
import Icone from '../ui/Icone.vue'
import { hour } from '../../utils/format'

// Les cinq tons de la charte : un sens par couleur, toujours avec un mot
export const TONS = {
  succes: 'bg-emerald-50 text-emerald-800 ring-emerald-200',
  attention: 'bg-amber-50 text-amber-800 ring-amber-200',
  critique: 'bg-red-50 text-red-700 ring-red-200',
  info: 'bg-blue-50 text-blue-800 ring-blue-200',
  neutre: 'bg-slate-100 text-slate-700 ring-slate-300',
}

/**
 * Étiquettes d'une ou plusieurs missions (application livreur), toujours dans le même ordre et les mêmes couleurs :
 * heure demandée, en attente de validation, express, décharge, consignes non lues, à envoyer (hors connexion), à expédier.
 */
export default defineComponent({
  props: { missions: { type: Array, required: true } },
  setup(props) {
    const flag = (ton, icon, text, title) => h('span', { class: `inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[13px] font-medium ring-1 ring-inset ${TONS[ton]}`, title }, [icon && h(Icone, { nom: icon, taille: 'petite' }), text])
    return () => {
      const ms = props.missions
      const unread = ms.reduce((sum, m) => sum + (m.unread_messages || 0), 0)
      const timed = ms.find((m) => m.type === 'delivery' && m.order?.delivery?.time)
      return [
        // Heure précise demandée par le destinataire
        timed && flag('info', 'rappel', `À ${hour(timed.order.delivery.time)}`),
        ms.some((m) => m.order?.proposal) && flag('attention', 'sablier', 'En attente de validation', 'Report ou retour envoyé à l\'agence'),
        ms.some((m) => m.order?.package?.is_express) && flag('critique', 'rapide', 'Express'),
        // Décharge : à prendre chez le client (ramassage), à faire signer et photographier (livraison)
        ms.some((m) => m.type !== 'return' && m.order?.package?.requires_discharge) && flag('info', 'decharge', 'Décharge', 'Décharge à prendre chez le client, à faire signer au destinataire et à photographier'),
        unread && flag('info', 'message', String(unread), 'Consignes de l\'agence'),
        ms.some((m) => m.offline) && flag('info', 'sablier', 'À envoyer', 'Enregistré sur le téléphone, envoi au retour du réseau'),
        ms.some((m) => m.type === 'delivery' && m.order?.is_shipping) && flag('info', 'expedition', 'À expédier'),
      ].filter(Boolean)
    }
  },
})
</script>
