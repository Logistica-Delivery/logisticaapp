// Écrans de l'activité des livreurs, chacun avec son droit : l'écran d'ensemble (livreurs en liste ou sur la carte,
// avec à côté ce qui demande l'attention) et les écrans détaillés qu'il ouvre par des liens
export const ACTIVITY_TABS = [
  { to: '/admin/activite', label: 'Vue d\'ensemble', exact: true, permission: 'orders.dispatch' },
  { to: '/admin/activite/carte', label: 'Carte', permission: 'orders.dispatch' },
  { to: '/admin/activite/disponibles', label: 'Disponibles', permission: 'orders.dispatch' },
  { to: '/admin/activite/pointages', label: 'Pointages', permission: 'orders.dispatch' },
  { to: '/admin/activite/colis', label: 'Colis en main', permission: 'orders.dispatch' },
  { to: '/admin/activite/remontees', label: 'Remontées terrain', permission: 'field_events.manage' },
]

// Écrans détaillés proposés sous « À surveiller » (le planning est dans le menu Livraison)
export const ACTIVITY_DETAIL_SCREENS = ACTIVITY_TABS.filter((t) => ['Disponibles', 'Pointages', 'Colis en main', 'Remontées terrain'].includes(t.label))
