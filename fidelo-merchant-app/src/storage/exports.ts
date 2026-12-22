import { File, Paths } from 'expo-file-system';

/* Les exports CSV contiennent les noms et téléphones des clients : on ne les
   laisse pas traîner sur le téléphone une fois partagés. Appelé avant chaque
   nouvel export, à la déconnexion et à la suppression du compte (pas juste
   après le partage : l'application choisie lit encore le fichier). */
export function clearExports() {
  try {
    for (const f of Paths.cache.list()) {
      if (f instanceof File && /^clients-.*\.csv$/.test(f.name)) f.delete();
    }
  } catch {
    /* cache indisponible : rien à effacer */
  }
}
