import * as SecureStore from 'expo-secure-store';

/* Le code PIN est le même mécanisme serveur que sur le web (auth_pin,
   lib.php:451) — le "déverrouillage par empreinte" est une commodité LOCALE :
   après une empreinte reconnue, on relit ce PIN depuis le trousseau chiffré
   du téléphone et on l'envoie au serveur comme si l'utilisateur l'avait tapé.
   Rien n'est stocké en clair ailleurs que le Keychain/Keystore natif. */
const PIN_KEY = 'fidelo_cached_pin';
const EMAIL_KEY = 'fidelo_last_email';

export async function cachePinForBiometrics(pin: string) {
  await SecureStore.setItemAsync(PIN_KEY, pin);
}
export async function getCachedPin(): Promise<string | null> {
  return SecureStore.getItemAsync(PIN_KEY);
}
export async function clearCachedPin() {
  await SecureStore.deleteItemAsync(PIN_KEY);
}

export async function saveLastEmail(email: string) {
  await SecureStore.setItemAsync(EMAIL_KEY, email);
}
export async function getLastEmail(): Promise<string | null> {
  return SecureStore.getItemAsync(EMAIL_KEY);
}
