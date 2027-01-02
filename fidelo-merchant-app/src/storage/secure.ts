import * as LocalAuthentication from 'expo-local-authentication';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';
import type { IconName } from '../components/ui';

/* Le code PIN est le même mécanisme serveur que sur le web (auth_pin, lib.php) —
   le déverrouillage par visage ou empreinte est une commodité LOCALE : une fois la
   personne reconnue par le téléphone, on relit ce PIN dans le trousseau chiffré et
   on l'envoie au serveur comme si elle l'avait tapé. Le commerce est gardé avec :
   le code d'un autre compte ne doit jamais être proposé. */
const PIN_KEY = 'fidelo_cached_pin';
const NON_KEY = 'fidelo_bio_non';
const EMAIL_KEY = 'fidelo_last_email';

export async function cachePinForBiometrics(pin: string, shopId: string) {
  await SecureStore.setItemAsync(PIN_KEY, JSON.stringify({ pin, shop: shopId }), {
    keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY,
  });
  await SecureStore.deleteItemAsync(NON_KEY);
}
export async function getCachedPin(): Promise<{ pin: string; shop: string } | null> {
  try {
    const v = JSON.parse((await SecureStore.getItemAsync(PIN_KEY)) ?? 'null');
    return v && typeof v.pin === 'string' && typeof v.shop === 'string' ? v : null;
  } catch {
    return null; // trousseau illisible (téléphone restauré…) : on repasse par le code
  }
}
export async function clearCachedPin() {
  await SecureStore.deleteItemAsync(PIN_KEY);
}

/* « Plus tard » : on ne redemande pas à chaque ouverture (Plus → Mot de passe & code). */
export async function refuserBio() {
  await SecureStore.setItemAsync(NON_KEY, '1');
}
export async function bioRefusee(): Promise<boolean> {
  return !!(await SecureStore.getItemAsync(NON_KEY).catch(() => null));
}

/* Ce que CE téléphone sait reconnaître, avec le nom que son propriétaire connaît. */
export interface Bio {
  nom: string;
  icone: IconName;
}
export async function bioDuTelephone(): Promise<Bio | null> {
  try {
    if (!(await LocalAuthentication.hasHardwareAsync()) || !(await LocalAuthentication.isEnrolledAsync())) return null;
    const t = await LocalAuthentication.supportedAuthenticationTypesAsync();
    const visage = t.includes(LocalAuthentication.AuthenticationType.FACIAL_RECOGNITION);
    const doigt = t.includes(LocalAuthentication.AuthenticationType.FINGERPRINT);
    if (Platform.OS === 'ios') return visage ? { nom: 'Face ID', icone: 'scan-outline' } : { nom: 'Touch ID', icone: 'finger-print' };
    return visage && !doigt ? { nom: 'votre visage', icone: 'scan-outline' } : { nom: 'votre empreinte', icone: 'finger-print' };
  } catch {
    return null;
  }
}
export async function reconnaitre(message: string): Promise<boolean> {
  try {
    return (await LocalAuthentication.authenticateAsync({ promptMessage: message, cancelLabel: 'Annuler' })).success;
  } catch {
    return false;
  }
}

export async function saveLastEmail(email: string) {
  await SecureStore.setItemAsync(EMAIL_KEY, email);
}
export async function getLastEmail(): Promise<string | null> {
  return SecureStore.getItemAsync(EMAIL_KEY);
}
