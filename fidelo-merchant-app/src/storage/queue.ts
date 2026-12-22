import { File, Paths } from 'expo-file-system';
import * as api from '../api/client';

/* File d'attente hors-ligne (même principe que l'espace web, index.php
   qGet/flushQueue) : si le réseau tombe au moment du scan, la carte est
   mémorisée sur le téléphone et créditée automatiquement au retour. */
type Item = { card: string; at: number };
const file = () => new File(Paths.document, 'fidelo-scan-queue.json');

function read(): Item[] {
  try {
    const f = file();
    if (!f.exists) return [];
    const v = JSON.parse(f.textSync()) as unknown;
    return Array.isArray(v) ? (v as Item[]).filter((x) => x && typeof x.card === 'string') : [];
  } catch {
    return [];
  }
}
function write(items: Item[]) {
  try {
    const f = file();
    if (!f.exists) f.create();
    f.write(JSON.stringify(items.slice(-200)));
  } catch {
    /* stockage indisponible : on ignore */
  }
}

export function queueCount(): number {
  return read().length;
}
export function enqueueScan(card: string) {
  write([...read(), { card, at: Date.now() }]);
}

let flushing = false;
/* Renvoie le nombre de points crédités. Les éléments refusés pour une autre
   raison que le réseau (carte inconnue, déjà crédité…) sont abandonnés,
   comme sur le web. */
export async function flushQueue(): Promise<number> {
  if (flushing) return 0;
  const items = read();
  if (!items.length) return 0;
  flushing = true;
  const rest: Item[] = [];
  let done = 0;
  for (const it of items) {
    const r = await api.addPoint({ card: it.card });
    if (r.error === 'network') rest.push(it);
    else if (r.ok) done++;
  }
  // des scans ajoutés PENDANT l'envoi (fichier en ajout seul) sont conservés
  const added = read().slice(items.length);
  write([...rest, ...added]);
  flushing = false;
  return done;
}
