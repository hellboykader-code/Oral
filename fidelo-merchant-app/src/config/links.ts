import { BASE_URL, type Shop } from '../api/client';
import type { RootStackParamList } from '../navigation/types';

/* Paramètres de l'écran QR d'inscription des clients — mêmes liens que
   l'espace web (index.php : joinUrl(), /j/<short>, affiche.php). */
export function joinQrParams(shop: Shop | null | undefined): RootStackParamList['QrShare'] | null {
  const join = typeof shop?.join === 'string' ? shop.join : '';
  if (!join) return null;
  const short = typeof shop?.short === 'string' ? shop.short : '';
  return {
    title: 'Inscription des clients',
    sub: 'Le client scanne ce code avec son appareil photo, entre son prénom, et reçoit sa carte de fidélité.',
    url: `${BASE_URL}/rejoindre.php?s=${join}`,
    caption: short ? `Sans scanner : fidelo.site/j/${short}` : undefined,
    printUrl: `${BASE_URL}/affiche.php?s=${join}`,
    printLabel: 'Imprimer l’affichette',
    shareText: `Recevez votre carte de fidélité ${shop?.name ?? ''} :`.replace(/\s+:/, ' :'),
  };
}
