import { requireOptionalNativeModule } from 'expo';

/* Espace client natif (iPhone). Absent sur Android : la puce y ouvre la page web,
   qui fait la même chose avec Google Wallet. */
const natif = requireOptionalNativeModule<{ ouvrir(url: string | null): Promise<void> }>('FideloClient');

export const espaceClientDisponible = natif !== null;

/* Même liste que FideloServeur.reconnait (ios/partage) et clip.php. */
export function estLienClient(url: string): boolean {
  return /^https:\/\/fidelo\.site\/(badge\.php|rejoindre\.php|carte\.php|j\/)/i.test(url);
}

export function ouvrirEspaceClient(url?: string): void {
  natif?.ouvrir(url ?? null).catch(() => {});
}
