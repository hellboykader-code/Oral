/* Client API Fidelo — reproduit EXACTEMENT le contrat de fidelo/api.php
   (vérifié ligne par ligne dans le code serveur, pas deviné). Les cookies
   de session (PHPSESSID) et d'appareil de confiance (fidelo_dev) sont gérés
   nativement par le moteur réseau de React Native : aucune gestion manuelle
   de cookie n'est nécessaire, comme dans un navigateur normal. */

export const BASE_URL = 'https://fidelo.site';

export type ApiError =
  | 'auth' | 'csrf' | 'ratelimit' | 'bad' | 'nodevice' | 'locked'
  | 'notfound' | 'blank' | 'recent' | 'name' | 'bday' | 'range'
  | 'insufficient' | 'none' | 'quota' | 'expired' | 'suspended'
  | 'network' | string;

export interface ApiResult {
  ok: boolean;
  error?: ApiError;
  message?: string;
  [key: string]: unknown;
}

export interface Reward {
  pts: number;
  t: string;
  d?: string;
}

export interface Client {
  id: string;
  name: string;
  tel: string;
  card: string;
  points: number;
  visits: number;
  last: number;
  bday?: string;
  next: Reward | null;
  claim: Reward | null;
}

export interface Shop {
  id: string;
  name: string;
  type: string;
  city: string;
  rewards: Reward[];
  [key: string]: unknown;
}

/* Jeton CSRF courant — reçu à chaque réponse de `me`/`login`/`pin`, renvoyé
   dans l'en-tête X-CSRF des actions qui le demandent (tout sauf
   login/pin/me/logout/wa_aopts/wa_auth, voir api.php ligne 17-19). */
let csrfToken = '';
export function setCsrf(token: string) {
  if (token) csrfToken = token;
}
export function getCsrf() {
  return csrfToken;
}

/* POST form-urlencoded avec jeton CSRF. Si le serveur le refuse (session
   expirée, déconnexion), il renvoie un jeton neuf : on rejoue UNE fois. Sans
   danger : une requête refusée pour ce motif n'a rien exécuté. */
type FormReply = Pick<Response, 'ok' | 'status' | 'headers' | 'json' | 'text'>;
async function postForm(path: string, body: string): Promise<FormReply> {
  const send = () =>
    fetch(`${BASE_URL}${path}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF': csrfToken },
      body,
    });
  const res = await send();
  if (res.status !== 403) return res;
  // corps lu une seule fois (Response.clone n'est pas fiable sur tous les moteurs natifs)
  const text = await res.text();
  let j: { error?: string; csrf?: string } | null = null;
  try {
    j = JSON.parse(text);
  } catch {
    /* pas du JSON : réponse rendue telle quelle */
  }
  if (j?.error === 'csrf' && j.csrf) {
    setCsrf(j.csrf);
    return send();
  }
  return { ok: false, status: 403, headers: res.headers, text: async () => text, json: async () => JSON.parse(text) };
}

/* Appel générique : POST form-urlencoded vers /api.php?a=<action>.
   Le cookie de session part automatiquement avec chaque requête (même
   origine) — le moteur réseau natif se comporte comme un navigateur. */
export async function apiCall<T extends ApiResult = ApiResult>(
  action: string,
  params: Record<string, string | number | boolean | undefined> = {}
): Promise<T> {
  const body = new URLSearchParams();
  body.set('a', action);
  for (const [k, v] of Object.entries(params)) {
    if (v !== undefined) body.set(k, String(v));
  }

  let res: FormReply;
  try {
    res = await postForm('/api.php', body.toString());
  } catch {
    return { ok: false, error: 'network' } as T;
  }

  let json: T;
  try {
    json = (await res.json()) as T;
  } catch {
    return { ok: false, error: 'network' } as T;
  }

  const maybeCsrf = (json as { csrf?: unknown }).csrf;
  if (typeof maybeCsrf === 'string' && maybeCsrf) setCsrf(maybeCsrf);

  return json;
}

/* ---------------- Public (pas encore connecté) ---------------- */

export interface MeResult extends ApiResult {
  auth: boolean;
  deviceKnown: boolean;
  waReady: boolean;
  csrf: string;
  shop: Shop | null;
}
export function me() {
  return apiCall<MeResult>('me');
}

export interface LoginResult extends ApiResult {
  shop?: Shop;
  csrf?: string;
}
export function login(email: string, pass: string) {
  return apiCall<LoginResult>('login', { email, pass });
}

export function pinLogin(pin: string) {
  return apiCall<LoginResult>('pin', { pin });
}

/* Création de compte commerçant (nouvelle action api.php). Ouvre la session
   directement, réponse identique à login (shop + csrf). */
export function signup(fields: {
  name: string;
  email: string;
  pass: string;
  pin: string;
  type?: string;
  city?: string;
  promo?: string;
  p?: string; // code parrain (un code saisi est envoyé aux deux : le serveur valide chacun)
  owner?: string;
  placeId?: string; // lieu choisi dans placesSearch() pendant CETTE session
}) {
  return apiCall<LoginResult>('signup', fields);
}

export function logout() {
  return apiCall<ApiResult>('logout');
}

/* ---------------- Tableau de bord ---------------- */

export interface HomeResult extends ApiResult {
  today: { pts: number; rw: number; day: string };
  goal?: number;
  nClients: number;
  feed: Client[];
  inboxUnread: number;
  annUnread: number;
  quota: number | null;
  freeMax: number;
}
export function home() {
  return apiCall<HomeResult>('home');
}

/* ---------------- Clients ---------------- */

export interface ClientsResult extends ApiResult {
  clients: Client[];
}
export function listClients(q = '') {
  return apiCall<ClientsResult>('clients', { q });
}

export interface ClientResult extends ApiResult {
  client: Client;
}
export function getClient(cid: string) {
  return apiCall<ClientResult>('client_get', { cid });
}

export function addClient(name: string, tel = '', bday = '') {
  return apiCall<ClientResult & { existing?: boolean }>('client_add', { name, tel, bday });
}

export function editClient(cid: string, name: string, tel = '', bday = '') {
  return apiCall<ClientResult>('client_edit', { cid, name, tel, bday });
}

export function deleteClient(cid: string) {
  return apiCall<ApiResult>('client_del', { cid });
}

/* ---------------- Scan / points ---------------- */

/* Ajoute un point. Accepte `card` (jeton scanné, QR "FIDELO:xxxx" déjà
   dépouillé de son préfixe) OU `cid` — jamais besoin d'un client_get avant :
   le serveur retrouve le client lui-même (api.php:300-332).
   Erreurs possibles : 'notfound', 'blank' (carte vierge, jamais activée —
   proposer blank_activate), 'recent' (re-scan < 90s, proposer force:true). */
export function addPoint(opts: { card?: string; cid?: string; force?: boolean }) {
  return apiCall<ClientResult & { seconds?: number; unlocked?: Reward | null }>('add_point', {
    card: opts.card,
    cid: opts.cid,
    force: opts.force ? 1 : undefined,
  });
}

/* Active une carte vierge scannée pour la première fois : compte comme la
   première visite (1 point), comme sur le web (api.php:240-260). */
export function activateBlankCard(card: string, name: string, tel = '') {
  return apiCall<ClientResult>('blank_activate', { card, name, tel });
}

export function adjustPoints(cid: string, delta: number) {
  return apiCall<ClientResult>('adjust', { cid, delta });
}

/* `rw` = coût en points de la récompense choisie (pas un index). */
/* `t` (libellé) départage deux récompenses au même prix. */
export function redeemReward(cid: string, rw: number, t: string) {
  return apiCall<ClientResult & { reward: Reward }>('redeem', { cid, rw, t });
}

/* Note sur un client (démo : canal gratuit push/WhatsApp géré ailleurs). */
export function relance(cid: string) {
  return apiCall<ApiResult & { push?: boolean }>('relance', { cid });
}

/* ---------------- Relance auto & bilan du mois (relance.php) ---------------- */
export interface BilanMois {
  mois: string;
  visites: number;
  nouveaux: number;
  retours: number;
  avis: number;
  total: number;
}
export interface BilanResult extends ApiResult {
  cur: BilanMois;
  prev: BilanMois;
  wb: { on: boolean; days: number; gift: number; msg: string };
  wbPending: number;
  repOn: boolean;
}
export function getBilan() {
  return apiCall<BilanResult>('bilan');
}
export function sendBilanMail() {
  return apiCall<ApiResult & { to?: string }>('bilan_mail');
}

/* ---------------- Corbeille (suppressions, 30 j) ---------------- */

export interface TrashItem {
  id: string;
  name: string;
  tel: string;
  points: number;
  at: number;
}
export function listTrash() {
  return apiCall<ApiResult & { trash: TrashItem[] }>('trash');
}
export function restoreTrash(cid: string) {
  return apiCall<ClientResult>('trash_restore', { cid });
}

/* Fusion des doublons (par téléphone normalisé uniquement). */
export function dedup() {
  return apiCall<ApiResult & { merged: number; nClients: number }>('dedup');
}

/* ---------------- Réglages du commerce ---------------- */

export interface ShopResult extends ApiResult {
  shop: Shop;
}
export function setSettings(fields: {
  name?: string;
  goal?: number;
  city?: string;
  googleReview?: string;
  birthdayGift?: boolean;
  owner?: string;
  welcomeBonus?: number;
  refBonus?: number;
  nfcDayMax?: number;
  proxMsg?: string;
  couleur?: string;
  wbOn?: boolean;
  wbDays?: number;
  wbGift?: number;
  wbMsg?: string;
  repOn?: boolean;
}) {
  const params: Record<string, string | number | undefined> = { ...fields } as never;
  if (fields.birthdayGift !== undefined) params.birthdayGift = fields.birthdayGift ? '1' : '0';
  if (fields.wbOn !== undefined) params.wbOn = fields.wbOn ? '1' : '0';
  if (fields.repOn !== undefined) params.repOn = fields.repOn ? '1' : '0';
  return apiCall<ShopResult>('settings_set', params);
}

/* ---------------- Boutique sur Google (lieu.php) ----------------
   Le serveur interroge Google Places et garde les résultats EN SESSION ;
   on ne renvoie ensuite que le placeId choisi (place_set / signup). */
export interface Place {
  id: string;
  name: string;
  address: string;
}
export async function placesStatus(): Promise<boolean> {
  try {
    const r = await fetch(`${BASE_URL}/lieu.php?a=status`);
    const j = (await r.json()) as { on?: boolean };
    return !!j.on;
  } catch {
    return false;
  }
}
export async function placesSearch(q: string): Promise<ApiResult & { places?: Place[] }> {
  try {
    const res = await postForm('/lieu.php?a=search', new URLSearchParams({ q }).toString());
    return (await res.json()) as ApiResult & { places?: Place[] };
  } catch {
    return { ok: false, error: 'network' };
  }
}
export function placeSet(placeId: string) {
  return apiCall<ShopResult>('place_set', { placeId });
}
/* Achat Google Play : le serveur vérifie le jeton auprès de Google avant
   d'activer la formule (voir fidelo/playbilling.php). */
export function gplayVerify(productId: string, token: string) {
  return apiCall<ShopResult & { resilier?: boolean }>('gplay_verify', { productId, token });
}
/* Achat App Store : transaction signée par Apple, vérifiée par le serveur
   (voir fidelo/appstore.php). */
export function appleVerify(jws: string) {
  return apiCall<ShopResult & { resilier?: boolean }>('apple_verify', { jws });
}
/* Kit comptoir (bien physique, 19 €) : renvoie l'URL de paiement Stripe. */
export function kitCheckout(dl: 'livraison' | 'retrait') {
  return apiCall<ApiResult & { url?: string }>('kit_checkout', { dl });
}
export function placeClear() {
  return apiCall<ShopResult>('place_clear');
}

export function setRewards(rewards: Reward[]) {
  return apiCall<ApiResult & { rewards: Reward[] }>('rewards_set', {
    rewards: JSON.stringify(rewards),
  });
}

/* Logo : data URI base64 (png/jpg/webp, 2 Mo max côté serveur). "none" pour
   revenir au monogramme automatique. */
export function setLogo(dataUri: string | 'none') {
  return apiCall<ApiResult & { logo: boolean }>('logo_set', { img: dataUri });
}

/* Photo du commerce sur la carte Wallet : le serveur la recadre (y = 0 en haut,
   100 en bas) et renvoie le bandeau tel que les clients le verront. */
export type CardPhoto = ApiResult & { photo: boolean; apercu: string };
export function getCardPhoto() {
  return apiCall<CardPhoto>('photo_get');
}
export function setCardPhoto(dataUri: string | 'none', y = 50) {
  return apiCall<CardPhoto>('photo_set', { img: dataUri, y: String(Math.round(y)) });
}

/* ---------------- Menu (facultatif) ----------------
   Photos du menu papier (6 max, ré-encodées côté serveur) et/ou carte écrite.
   Visible chez les clients seulement si `on` ET non vide. */
export interface MenuItem {
  n: string;
  p: string;
  d: string;
}
export interface MenuCat {
  t: string;
  items: MenuItem[];
}
export interface Menu {
  on: boolean;
  photos: string[];
  cats: MenuCat[];
  at: number;
}
type MenuResult = ApiResult & { menu: Menu; shop?: Shop };

export function getMenu() {
  return apiCall<MenuResult>('menu_get');
}
export function setMenu(fields: { on?: boolean; cats?: MenuCat[] }) {
  return apiCall<MenuResult>('menu_set', {
    on: fields.on === undefined ? undefined : fields.on ? '1' : '0',
    cats: fields.cats === undefined ? undefined : JSON.stringify(fields.cats),
  });
}
export function addMenuPhoto(dataUri: string) {
  return apiCall<MenuResult>('menu_photo_add', { img: dataUri });
}
export function deleteMenuPhoto(pid: string) {
  return apiCall<MenuResult>('menu_photo_del', { pid });
}
export function moveMenuPhoto(pid: string, dir: -1 | 1) {
  return apiCall<MenuResult>('menu_photo_move', { pid, dir });
}
export function menuPhotoUrl(shopId: string, pid: string) {
  return `${BASE_URL}/menu.php?s=${encodeURIComponent(shopId)}&f=${encodeURIComponent(pid)}`;
}
export function menuPageUrl(shopId: string) {
  return `${BASE_URL}/menu.php?s=${encodeURIComponent(shopId)}`;
}

export function changePassword(oldPass: string, newPass: string, revokeOthers = false) {
  return apiCall<ApiResult & { revoked: number }>('pass_set', {
    old: oldPass,
    new: newPass,
    revoke: revokeOthers ? 1 : undefined,
  });
}

export function changePin(currentPass: string, newPin: string) {
  return apiCall<ApiResult>('pin_set', { pass: currentPass, pin: newPin });
}

/* ---------------- Appareils de confiance ---------------- */

export interface DeviceItem {
  k: string;
  at: number;
  face: boolean;
  me: boolean;
  expire: number;
}
export function listDevices() {
  return apiCall<ApiResult & { devices: DeviceItem[] }>('devices');
}
/* k = identifiant court renvoyé par listDevices, ou 'all' pour tous SAUF
   l'appareil courant (le serveur ne déconnecte jamais l'appareil appelant). */
export function revokeDevice(k: string) {
  return apiCall<ApiResult & { revoked: number }>('device_revoke', { k });
}

/* ---------------- Messages & annonces ---------------- */

/* Message envoyé par un client depuis sa carte (carte.php client_msg) :
   le texte est dans `text` (pas `body`). */
export interface InboxMessage {
  id?: string;
  cid?: string;
  at: number;
  name: string;
  text: string;
  read?: boolean;
}
export function getInbox() {
  return apiCall<ApiResult & { messages: InboxMessage[] }>('inbox');
}

export interface BroadcastItem {
  at: number;
  title: string;
  body: string;
  segment: string;
  clients: number;
  sent: number;
}
export function getBroadcastHistory() {
  return apiCall<ApiResult & { items: BroadcastItem[] }>('broadcast_history');
}

/* L'envoi groupé passe par /push.php (pas /api.php), même session + CSRF. */
export type Segment = 'all' | 'champions' | 'fideles' | 'nouveaux' | 'endormis';
export async function sendBroadcast(title: string, body: string, segment: Segment = 'all') {
  const params = new URLSearchParams();
  params.set('a', 'broadcast');
  params.set('title', title);
  params.set('body', body);
  params.set('segment', segment);
  type R = ApiResult & { clients: number; targets: number; sent: number };
  try {
    const res = await postForm('/push.php', params.toString());
    return (await res.json()) as R;
  } catch {
    return { ok: false, error: 'network', clients: 0, targets: 0, sent: 0 } as R;
  }
}

/* Annonces de l'équipe Fidelo (globales). */
export interface Announcement {
  title: string;
  body: string;
  at: number;
}
export function getAnnouncements() {
  return apiCall<ApiResult & { items: Announcement[] }>('announcements');
}

/* Statistiques : répartition par segment (sert aux compteurs du message groupé). */
export interface Sleeper {
  id: string;
  name: string;
  tel: string;
  points: number;
  days: number;
}
export interface StatsResult extends ApiResult {
  seg: Record<'champions' | 'fideles' | 'nouveaux' | 'endormis', number>;
  sleepers?: Sleeper[];
  top?: { name: string; visits: number; points: number }[];
  series?: { pts: number[]; xl: string[] };
  nClients: number;
  active: number;
}
export function getStats() {
  return apiCall<StatsResult>('stats');
}

/* Export CSV des clients (même action que le bouton « Exporter » du web).
   Réponse = fichier texte (pas du JSON) → appel direct. */
export async function exportCsv(): Promise<{ ok: true; csv: string } | { ok: false }> {
  try {
    const res = await postForm('/api.php', 'a=export');
    const type = res.headers.get('content-type') ?? '';
    if (!res.ok || !type.includes('text/csv')) return { ok: false };
    return { ok: true, csv: await res.text() };
  } catch {
    return { ok: false };
  }
}

/* ---------------- Parrainage entre commerçants ---------------- */

export interface ParrainResult extends ApiResult {
  code: string;
  lien: string;
  filleuls: number;
  creditMois: number;
  histo: unknown[];
}
export function getParrainage() {
  return apiCall<ParrainResult>('parrain');
}

/* ---------------- Cartes vierges (stock physique pré-imprimé) ---------------- */

export function createBlankBatch(n: number) {
  return apiCall<ApiResult & { cards: { id: string; card: string }[] }>('blank_batch', { n });
}

/* ---------------- Compte ---------------- */

/* Suppression DÉFINITIVE du compte (exigence Google Play) — mot de passe exigé. */
export function deleteAccount(pass: string) {
  return apiCall<ApiResult & { clients: number }>('account_delete', { pass });
}

/* Messages d'erreur affichés à l'utilisateur. Volontairement neutres sur la
   formule : aucune incitation à payer hors de l'app (règles Google Play). */
export function errorText(r: ApiResult, fallback = 'Une erreur est survenue. Réessayez.'): string {
  switch (r.error) {
    case 'network':
      return 'Connexion impossible. Vérifiez votre réseau.';
    case 'quota':
      return 'Vous avez atteint le maximum de 20 clients du mois offert. Vos clients actuels restent intacts. Voir Réglages → Nos offres.';
    case 'expired':
      return 'Compte en pause : vos clients et leurs points sont conservés. Choisissez une formule dans Réglages → Nos offres pour reprendre.';
    case 'suspended':
      return 'Ce compte est suspendu. Contactez le support.';
    case 'ratelimit':
      return 'Trop de tentatives — réessayez dans quelques minutes.';
    case 'auth':
      return 'Session expirée — reconnectez-vous.';
    case 'deja':
      return 'Déjà relancé aujourd’hui.';
    default:
      return typeof r.message === 'string' && r.message ? r.message : fallback;
  }
}
