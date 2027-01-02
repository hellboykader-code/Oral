import { Alert, Linking } from 'react-native';

/* Coordonnées du support Fidelo (affichées publiquement dans l'app). */
export const SUPPORT = {
  phone: '+33745929520',
  phoneDisplay: '+33 7 45 92 95 20',
  whatsapp: '33745929520',
  email: 'Kaderhb33@gmail.com',
};

async function open(url: string, fallback: string) {
  try {
    await Linking.openURL(url);
  } catch {
    Alert.alert('Impossible d’ouvrir', fallback);
  }
}

export function callSupport() {
  return open(`tel:${SUPPORT.phone}`, `Appelez-nous au ${SUPPORT.phoneDisplay}.`);
}

export function whatsappSupport(shopName?: string) {
  const text = shopName ? `Bonjour, j’ai besoin d’aide avec Fidelo (commerce : ${shopName}).` : 'Bonjour, j’ai besoin d’aide avec Fidelo.';
  return open(
    `https://wa.me/${SUPPORT.whatsapp}?text=${encodeURIComponent(text)}`,
    `Écrivez-nous sur WhatsApp au ${SUPPORT.phoneDisplay}.`
  );
}

export function mailSupport(shopName?: string) {
  const subject = shopName ? `Support Fidelo — ${shopName}` : 'Support Fidelo';
  return open(
    `mailto:${SUPPORT.email}?subject=${encodeURIComponent(subject)}`,
    `Écrivez-nous à ${SUPPORT.email}.`
  );
}
