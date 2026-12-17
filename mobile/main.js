// Entrée des applications Android et iOS : les mêmes écrans que le site (resources/js)
import '../resources/css/app.css'
import { App as NativeShell } from '@capacitor/app'
import { PREPROD_HEADER, preprodBuild, preprodCode, setPreprodCode, siteOrigin } from '../resources/js/native'
import { askPreprodCode } from './preprod.js'

// Bouton retour d'Android : page précédente, ou sortie de l'application depuis l'accueil
NativeShell.addListener('backButton', ({ canGoBack }) => {
  if (canGoBack) window.history.back()
  else NativeShell.exitApp()
})

const start = () => import('../resources/js/app.js')

// Application de préproduction : code d'accès demandé une fois, avant les écrans
if (preprodBuild && !preprodCode()) {
  askPreprodCode({
    verify: async (code) => {
      const response = await fetch(`${siteOrigin()}/api/v1/branding`, {
        headers: { Accept: 'application/json', [PREPROD_HEADER]: code },
      })
      if (response.ok) return null
      if (response.status === 429) return 'Trop d\'essais. Réessayez dans une minute.'
      if (response.status === 403) return 'Code incorrect.'
      return 'Préproduction indisponible pour le moment. Réessayez plus tard.'
    },
    done: (code) => {
      setPreprodCode(code)
      start()
    },
  })
} else {
  start()
}
