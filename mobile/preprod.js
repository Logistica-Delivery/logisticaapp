// Application de préproduction : écran « Code d'accès », affiché avant les écrans de l'application
// (sans Vue : rien d'autre n'est chargé tant que le code n'est pas bon).
export function askPreprodCode({ verify, done }) {
  const root = document.getElementById('app')
  root.innerHTML = `
    <form style="min-height:100vh;display:flex;flex-direction:column;justify-content:center;gap:16px;padding:24px;max-width:420px;margin:0 auto;font-family:system-ui,sans-serif">
      <h1 style="font-size:22px;font-weight:700;margin:0">Préproduction</h1>
      <p style="margin:0;color:#475569">Cette application est la version d'essai. Saisissez le code d'accès de la préproduction (demandé une seule fois).</p>
      <input name="code" type="password" autocomplete="off" autocapitalize="off" required placeholder="Code d'accès"
        style="font-size:18px;padding:12px 14px;border:1px solid #cbd5e1;border-radius:10px">
      <p data-error role="alert" style="margin:0;color:#b91c1c;min-height:20px"></p>
      <button type="submit" style="font-size:18px;padding:12px;border:0;border-radius:10px;background:#c02125;color:#fff;font-weight:600">Continuer</button>
    </form>`
  const form = root.querySelector('form')
  const error = root.querySelector('[data-error]')
  const button = root.querySelector('button')
  form.addEventListener('submit', async (event) => {
    event.preventDefault()
    const code = form.code.value.trim()
    if (!code) return
    button.disabled = true
    error.textContent = ''
    let problem
    try {
      problem = await verify(code)
    } catch {
      problem = 'Pas de connexion. Réessayez quand le réseau revient.'
    }
    button.disabled = false
    if (problem) {
      error.textContent = problem
      return
    }
    root.innerHTML = ''
    done(code)
  })
}
