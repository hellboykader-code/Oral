<?php
/* ==================================================================
   Fidelo — badges NFC sécurisés (NTAG 424 DNA, mode SUN / SDM).

   Deux sortes de badges, enregistrés par le propriétaire de la
   plateforme dans console.php (registre data/badges.json) :
   - « inscription » : posé sur le comptoir, simple lien vers la page
     rejoindre du commerce (copier ce lien ne donne rien de plus) ;
   - « point » : gardé par le commerçant. À chaque lecture la puce
     produit une URL NEUVE, signée :
       badge.php?b=<id>&p=<PICC chiffré, 32 hex>&m=<SDM MAC, 16 hex>
     Le serveur déchiffre p (UID + compteur de lecture), recalcule la
     signature AES-CMAC (NXP AN12196) avec la clé du badge, et refuse
     tout compteur déjà vu : une URL copiée puis rejouée ne vaut rien.
     Garde-fou supplémentaire : N points max par client et par jour
     via NFC (réglable par le commerçant, 1 par défaut).
   Variante « point » sur NTAG213 (champ chip = '213') : la puce ajoute
   d'elle-même son UID et un compteur de lecture à l'URL (miroir ASCII,
   « <UID 14 hex>x<compteur 6 hex> », fiche NXP NTAG213 §8.7.3). Le lien
   rechargé, gardé ou partagé est refusé, mais RIEN n'est signé : un
   bidouilleur peut écrire à la main le compteur suivant. La limite par
   jour reste donc le vrai plafond de la triche.
   Le client est reconnu par son cookie fidelo_card. L'ancien lien fixe
   carte.php?nfc=<shopId> ouvre la carte, sans point (rejouable de chez soi).
   ================================================================== */
if (!function_exists('db_load')) require __DIR__ . '/lib.php';
if (!function_exists('gw_sync_later')) require_once __DIR__ . '/gwallet.php';

const BADGES_FILE = DATA_DIR . '/badges.json';

/* ---------------- AES-128 / CMAC (RFC 4493) ---------------- */
function nfc_aes_ecb(string $key, string $block): string {
  return (string)openssl_encrypt($block, 'aes-128-ecb', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);
}
function nfc_shl1(string $b): string {
  $out = ''; $carry = 0;
  for ($i = 15; $i >= 0; $i--) { $v = ord($b[$i]); $out = chr((($v << 1) | $carry) & 0xff) . $out; $carry = $v >> 7; }
  return $out;
}
function nfc_cmac(string $key, string $msg): string {
  $L = nfc_aes_ecb($key, str_repeat("\0", 16));
  $K1 = nfc_shl1($L);  if (ord($L[0]) & 0x80)  $K1[15] = chr(ord($K1[15]) ^ 0x87);
  $K2 = nfc_shl1($K1); if (ord($K1[0]) & 0x80) $K2[15] = chr(ord($K2[15]) ^ 0x87);
  $n = (int)ceil(strlen($msg) / 16);
  if ($n === 0) { $n = 1; $complet = false; } else $complet = strlen($msg) % 16 === 0;
  $last = substr($msg, ($n - 1) * 16);
  $last = $complet ? ($last ^ $K1) : (str_pad($last . "\x80", 16, "\0") ^ $K2);
  $X = str_repeat("\0", 16);
  for ($i = 0; $i < $n - 1; $i++) $X = nfc_aes_ecb($key, $X ^ substr($msg, $i * 16, 16));
  return nfc_aes_ecb($key, $X ^ $last);
}

/* Déchiffre les données PICC (AN12196 §4.4) → ['uid'=>hex, 'ctr'=>int] ou null. */
function nfc_picc(string $key, string $piccHex): ?array {
  if (!preg_match('/^[0-9A-Fa-f]{32}$/', $piccHex)) return null;
  $p = openssl_decrypt(hex2bin($piccHex), 'aes-128-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, str_repeat("\0", 16));
  if ($p === false || strlen($p) !== 16) return null;
  $tag = ord($p[0]);
  /* bit7 = UID présent, bit6 = compteur présent, bits 0-3 = longueur UID (7) */
  if (($tag & 0xC0) !== 0xC0 || ($tag & 0x0F) !== 7) return null;
  $uid = substr($p, 1, 7); $ctr = substr($p, 8, 3);
  return ['uid' => strtoupper(bin2hex($uid)), 'uidb' => $uid, 'ctrb' => $ctr,
          'ctr' => ord($ctr[0]) | (ord($ctr[1]) << 8) | (ord($ctr[2]) << 16)];
}

/* Signature SUN attendue (8 octets hex) pour une entrée MAC donnée. */
function nfc_sdm_mac(string $key, array $picc, string $input = ''): string {
  $sv2 = "\x3C\xC3\x00\x01\x00\x80" . $picc['uidb'] . $picc['ctrb'];
  $ks = nfc_cmac($key, $sv2);
  $full = nfc_cmac($ks, $input);
  $t = ''; for ($i = 1; $i < 16; $i += 2) $t .= $full[$i];
  return strtoupper(bin2hex($t));
}

/* Vérifie une lecture. La signature peut porter sur une entrée vide (MAC
   input offset = MAC offset) ou sur le texte « <picc>&m= » (MAC input
   offset placé au début des données PICC) : les deux réglages courants. */
function nfc_verify(string $keyHex, string $piccHex, string $macHex): ?array {
  if (!preg_match('/^[0-9a-fA-F]{32}$/', $keyHex) || !preg_match('/^[0-9A-Fa-f]{16}$/', $macHex)) return null;
  $key = hex2bin($keyHex);
  $picc = nfc_picc($key, $piccHex);
  if (!$picc) return null;
  $mac = strtoupper($macHex);
  foreach (['', $piccHex . '&m='] as $in)
    if (hash_equals(nfc_sdm_mac($key, $picc, $in), $mac)) return ['uid' => $picc['uid'], 'ctr' => $picc['ctr']];
  return null;
}

/* NTAG213 : UID + compteur en clair, où que l'appli d'écriture les ait
   placés dans l'URL. → ['uid'=>hex, 'ctr'=>int] ou null. */
function nfc213_read(string $query): ?array {
  /* UID de 7 octets : 04… chez NXP, autre préfixe (53…, 1D…) sur les puces
     compatibles d'autres fabricants, courantes dans les lots bon marché. */
  if (!preg_match('/(?<![0-9A-Fa-f])([0-9A-F]{14})x([0-9A-F]{6})(?![0-9A-Fa-f])/', $query, $m)) return null;
  $ctr = hexdec($m[2]);
  return $ctr > 0 && $m[1] !== '00000000000000' ? ['uid' => $m[1], 'ctr' => (int)$ctr] : null;
}
/* Puce dont la programmation n'est pas finie : quelle étape manque (numéros du
   guide « Programmer avec un iPhone » de console.php). '' = rien à signaler. */
function nfc_manque(bool $b213, string $q): string {
  if (!$b213) return preg_match('/[?&]p=0{32}(&|$)/', '?' . $q) ? "Le lien est écrit, mais la puce n'ajoute pas encore sa signature (mode SUN à activer)." : '';
  if (preg_match('/(?<![0-9A-Fa-f])0{14}x0{6}(?![0-9A-Fa-f])/', $q)) return "Le lien est écrit, mais la puce n'y ajoute pas encore son compteur : il reste les étapes 3 et 4.";
  if (preg_match('/(?<![0-9A-Fa-f])[0-9A-F]{14}x0{6}(?![0-9A-Fa-f])/', $q)) return "La puce ajoute son identifiant, mais son compteur est éteint : refaites l'étape 3.";
  return preg_match('/[?&]m=(&|$)/', '?' . $q) ? "Le lien écrit dans la puce doit finir par 00000000000000x000000 : refaites l'étape 1." : '';
}

/* ---------------- registre des badges ---------------- */
function badges_load(): array { return badges_registre(); }   // lib.php : reprend l'archive si le fichier est perdu
function badges_save(array $b): bool { return jwrite(BADGES_FILE, $b); }
function badge_id_ok(string $id): bool { return (bool)preg_match('/^[A-Za-z0-9]{6,16}$/', $id); }
function badges_of(string $shopId): array {
  $out = [];
  foreach (badges_load() as $id => $b) if (($b['shop'] ?? '') === $shopId) $out[$id] = $b;
  return $out;
}
function badge_is213(array $b): bool { return $b['kind'] === 'point' && ($b['chip'] ?? '') === '213'; }
function badge_url(string $base, string $id, array $b): string {
  if (badge_is213($b)) return $base . '/badge.php?b=' . $id . '&m=';   // la puce ajoute UID + compteur à la fin
  return $b['kind'] === 'point'
    ? $base . '/badge.php?b=' . $id . '&p=00000000000000000000000000000000&m=0000000000000000'
    : $base . '/badge.php?b=' . $id;
}

/* ---------------- une lecture = un point au plus ----------------
   À chaque contact la puce donne un numéro de plus. Un numéro vaut UNE fois, le
   jour même : l'iPhone garde sa notification jusqu'à ce qu'on appuie dessus et le
   réseau peut manquer, donc les liens arrivent souvent dans le désordre. Avant le
   31/12/2026, le client qui ouvrait après le suivant perdait son point.
   Champs du badge : ctr = plus grand numéro accepté (-1 : puce neuve), bas = tout
   ce qui est à ce niveau ou en dessous est périmé, vus = numéros du jour déjà servis. */
const NFC_SAUT = 60;         // NTAG213 : un numéro plus en avance que ça est suspect
/* NTAG213, numéro inattendu (badge resté collé à un téléphone, numéro inventé par un
   bidouilleur) : refus, mais si le MÊME client relit la puce dans les 5 minutes et que
   le numéro a avancé, on se recale : le badge ne reste jamais bloqué chez le
   commerçant. Un lien seul, rejoué, reste refusé. */
function nfc213_recale(array $b, int $c, string $qui): bool {
  $x = $b['cand'] ?? null;
  return is_array($x) && ($x['q'] ?? '') === $qui && now() - (int)($x['t'] ?? 0) <= 300
      && $c > (int)$x['c'] && $c - (int)$x['c'] <= NFC_SAUT;
}
/* Consomme une lecture (registre verrouillé par l'appelant, qui enregistre $b).
   → 'ok' | 'recharge' (lien déjà compté pour ce client) | 'encore' (déjà servi à un
   autre, périmé ou suspect) | 'puce' (une autre puce porte le même lien). */
function badge_lire(array &$b, array $v, string $qui): string {
  $c = $v['ctr']; $b213 = badge_is213($b); $t = now();
  if (!empty($b['uid']) && $b['uid'] !== $v['uid']) { $b['autre'] = $v['uid']; return 'puce'; }
  $ctr = (int)($b['ctr'] ?? -1);
  if (($b['jour'] ?? '') !== nfc_today()) { $b['jour'] = nfc_today(); $b['bas'] = $ctr; $b['vus'] = []; }
  $par = $b['vus'][$c] ?? '';
  if ($par === $qui) return 'recharge';
  if ($par !== '' || ($ctr >= 0 && ($c <= $b['bas'] || ($b213 && $c - $ctr > NFC_SAUT)))) {
    if (!$b213 || !nfc213_recale($b, $c, $qui)) {
      $b['refus'] = (int)($b['refus'] ?? 0) + 1;
      if ($b213) $b['cand'] = ['c' => $c, 'q' => $qui, 't' => $t];
      return 'encore';
    }
    $b['bas'] = $c - 1; $ctr = -1;
  }
  $b['uid'] = $v['uid']; $b['ctr'] = max($ctr, $c); $b['vus'][$c] = $qui;
  $b['n'] = (int)($b['n'] ?? 0) + 1; $b['last'] = $t;
  unset($b['cand'], $b['qui']);
  return 'ok';
}
/* Puce reprogrammée ou remplacée : on oublie tout ce qu'on savait d'elle. */
function badge_oublie(array &$b): void {
  $b['ctr'] = -1;
  unset($b['uid'], $b['jour'], $b['bas'], $b['vus'], $b['cand'], $b['refus'], $b['autre']);
}

/* ---------------- limite de points NFC par jour ---------------- */
/* La journée change à 5 h du matin, commerces fermés : à minuit, un bar ouvert donnait
   un 2e point pour la même soirée et refusait la notification ouverte à 0 h 01. */
function nfc_today(): string { return (new DateTime('-5 hours', new DateTimeZone('Europe/Paris')))->format('Y-m-d'); }
/* 1 à 5 points par jour, 0 = sans limite, -1 = badge coupé par le commerçant
   (perdu ou volé). Puce non signée : jamais « sans limite ». */
function shop_nfc_day_max(array $shop, bool $plafond = false): int {
  $n = (int)($shop['nfcDayMax'] ?? 1);
  if ($n < -1 || $n > 5) $n = 1;
  return $n === 0 && $plafond ? 5 : $n;
}
function nfc_day_bump(array &$c): void {
  $d = nfc_today();
  if (($c['nfcD'] ?? '') !== $d) { $c['nfcD'] = $d; $c['nfcN'] = 0; }
  $c['nfcN'] = (int)($c['nfcN'] ?? 0) + 1;
}
/* Pourquoi ce client ne peut pas recevoir de point maintenant ('' = il peut) :
   'nocard' | 'off' (abonnement du commerce arrêté) | 'coupe' | 'recent:<secondes>'
   | 'max:<points par jour>'. */
function nfc_refus(array $db, array $s, array $c, bool $plafond): string {
  /* Carte vierge pré-imprimée mais pas encore remise à un client (blank) : elle
     n'a pas de titulaire, donc jamais de point avant son activation. */
  if (!empty($c['blank'])) return 'nocard';
  if (shop_readonly($db, $s)) return 'off';
  $max = shop_nfc_day_max($s, $plafond);
  if ($max < 0) return 'coupe';
  $age = now() - (int)($c['last'] ?? 0);
  if ($age < 90 && (int)($c['visits'] ?? 0) > 0) return 'recent:' . (90 - $age);
  if ($max > 0 && ($c['nfcD'] ?? '') === nfc_today() && (int)($c['nfcN'] ?? 0) >= $max) return 'max:' . $max;
  return '';
}

/* Ce que la carte doit dire après une lecture (carte.php, nfcNote) : jamais de
   refus muet. */
function nfc_suite(string $r): string {
  [$k, $n] = explode(':', $r . ':');
  if ($k === 'ok') return '&pt=1';
  if ($k === 'recent') return '&nfcwait=' . max(1, min(90, (int)$n));
  if ($k === 'max') return '&nfcmax=' . max(1, (int)$n);
  return in_array($k, ['carte', 'encore', 'puce', 'coupe', 'off'], true) ? '&nfcinfo=' . $k : '';
}
/* Le même message en toutes lettres : lu par carte.php (JavaScript) et par l'App Clip. */
const NFC_TXT = [
  'carte'  => 'Voici votre carte. Pour votre point, montrez-la au commerçant.',
  'encore' => 'Point pas encore ajouté : approchez encore une fois votre téléphone du badge.',
  'puce'   => 'Badge non reconnu. Montrez votre carte au commerçant : il ajoutera votre point.',
  'coupe'  => 'Badge désactivé. Montrez votre carte au commerçant : il ajoutera votre point.',
  'off'    => 'Les points sont en pause dans ce commerce pour le moment.'];
function nfc_texte(string $r): string {
  [$k, $n] = explode(':', $r . ':');
  if ($k === 'recent') return '✓ Votre dernier point est bien compté. Le prochain sera possible dans ' . max(1, min(90, (int)$n)) . ' s.';
  if ($k === 'max') return (int)$n > 1 ? 'Maximum ' . (int)$n . ' points par jour avec le badge. À demain !' : 'Votre point du jour est déjà validé. À demain !';
  return NFC_TXT[$k] ?? '';
}
/* Crédite +1 point au client porteur du cookie, dans le commerce $shopId.
   Retourne 'ok', sinon un motif de nfc_refus(). */
function nfc_credit(string $shopId, string $cookieCard, string $via, bool $plafond = false): string {
  if ($cookieCard === '') return 'nocard';
  $LOCK = db_lock($shopId);
  $db = db_load($shopId);
  $found = client_by_card($db, $cookieCard);
  if (!$found || $found['shop']['id'] !== $shopId) return 'nocard';
  foreach ($db['shops'] as $si => $s) {
    if ($s['id'] !== $shopId) continue;
    foreach ($s['clients'] as $ci => $cc) {
      if (!client_has_card($cc, $cookieCard)) continue;
      if (($r = nfc_refus($db, $s, $cc, $plafond)) !== '') return $r;
      $ref = &$db['shops'][$si]; $c = &$ref['clients'][$ci];
      $c['points']++; $c['visits']++; $c['last'] = now();
      nfc_day_bump($c);
      jour_reset($ref); $ref['today']['pts']++;      // « points aujourd'hui » du commerçant
      $ref['events'][] = ['at' => now(), 'type' => 'point', 'cid' => $c['id'], 'via' => $via];
      $parrainCard = client_first_visit_rewards($ref, $ci);
      if (count($ref['events']) > 400) $ref['events'] = array_slice($ref['events'], -400);
      db_save($db);
      if ($parrainCard) gw_sync_later($shopId, $parrainCard);
      gw_sync_later($shopId, (string)($c['card'] ?? ''));   // la carte actuelle : le téléphone peut porter une ancienne (fusion)
      return 'ok';
    }
  }
  return 'nocard';
}

/* ---------------- une visite par la puce ----------------
   Commun au site (plus bas) et à l'App Clip (clip.php) : mêmes règles, même ordre.
   $g : paramètres b, p, m de l'adresse. $q : adresse brute (miroir NTAG213).
   $carteDe($shopId) : la carte que ce téléphone porte dans ce commerce, '' si aucune.
   → ['t'=>'page', code, titre, texte, card] : badge inconnu, coupé ou mal programmé
     ['t'=>'carte', shopId, card, r]          : r = 'ok' ou motif (voir nfc_suite)
     ['t'=>'inscription', shopId, tap]        : pas encore de carte ici. */
function badge_visite(array $db, array $g, string $q, callable $carteDe): array {
  /* certaines applis collent « ?m=… » derrière une URL qui a déjà un « ? » */
  $x = fn(string $k): string => is_string($g[$k] ?? null) ? $g[$k] : '';
  $id = (string)preg_replace('/[^A-Za-z0-9].*$/s', '', $x('b'));
  $page = fn(int $code, string $titre, string $texte, string $card = ''): array => ['t' => 'page', 'code' => $code, 'titre' => $titre, 'texte' => $texte, 'card' => $card];
  $b = badge_id_ok($id) ? (badges_load()[$id] ?? null) : null;
  $shopId = (string)($b['shop'] ?? '');
  $shop = null; foreach ($db['shops'] as $s) if ($b && $s['id'] === $shopId) { $shop = $s; break; }
  if (!$shop) return $page(404, 'Badge inconnu', "Montrez votre carte au commerçant : il peut ajouter votre point lui-même.");

  $card = (string)$carteDe($shopId);          // le téléphone peut porter les cartes de plusieurs commerces
  $f = $card !== '' ? client_by_card($db, $card) : [];
  if (!$f || $f['shop']['id'] !== $shopId || !empty($f['client']['blank'])) $card = '';
  $carte = fn(string $r): array => ['t' => 'carte', 'shopId' => $shopId, 'card' => $card, 'r' => $r];
  $inscr = fn(string $tap = ''): array => ['t' => 'inscription', 'shopId' => $shopId, 'tap' => $tap];
  if (empty($b['on'])) return $card !== '' ? $carte('coupe') : $page(404, 'Badge désactivé', "Demandez au commerçant son QR code pour créer votre carte.");

  if ($b['kind'] !== 'point') {               // badge « inscription »
    $BL = db_lock('badges');
    $all = badges_load();
    if (isset($all[$id])) { $all[$id]['n'] = (int)($all[$id]['n'] ?? 0) + 1; $all[$id]['last'] = now(); badges_save($all); }
    if ($BL) flock($BL, LOCK_UN);
    return $card !== '' ? $carte('carte') : $inscr();
  }

  $b213 = badge_is213($b);
  $v = $b213 ? nfc213_read($q) : nfc_verify((string)$b['key'], $x('p'), $x('m'));
  if (!$v) {
    if (($quoi = nfc_manque($b213, $q)) !== '') return $page(200, 'Badge pas encore prêt', $quoi, $card);
    return $card !== '' ? $carte('encore') : $inscr();
  }
  /* Pas encore de carte ici : le numéro n'est pas consommé (un robot ou un curieux
     ne peut rien bloquer), il suit l'inscription et donnera le premier point. */
  if ($card === '') return $inscr($id . '.' . ($b213 ? sprintf('%sx%06X', $v['uid'], $v['ctr']) : $x('p') . '.' . $x('m')));

  /* 1) ce client peut-il recevoir un point ? Sinon le numéro reste intact : on ne
        fait pas avancer le compteur d'un commerce sans gagner de point. */
  if (($r = nfc_refus($db, $f['shop'], $f['client'], $b213)) !== '') return $carte($r);

  /* 2) vérification + consommation du numéro, sous verrou du registre */
  $BL = db_lock('badges');
  $all = badges_load();
  if (empty($all[$id]['on']) || ($all[$id]['shop'] ?? '') !== $shopId) $r = 'coupe';   // coupé entre-temps
  else {
    $r = badge_lire($all[$id], $v, substr(hash('sha256', $card), 0, 16));
    if ($r !== 'recharge') badges_save($all);
  }
  if ($BL) flock($BL, LOCK_UN);

  /* 3) crédit du point */
  if ($r === 'ok') $r = nfc_credit($shopId, $card, 'badge', $b213);
  return $r === 'nocard' ? $inscr() : $carte($r);
}
/* Lecture gardée pendant une inscription (<badge>.<numéro>) → [b, p, m], ou null. */
const TAP_RE = '/^([A-Za-z0-9]{6,16})\.(?:([0-9A-Fa-f]{32})\.)?([0-9A-Fa-f]{16}|[0-9A-F]{14}x[0-9A-F]{6})$/D';
function tap_lire($tap): ?array {
  return is_string($tap) && preg_match(TAP_RE, $tap, $m) ? ['b' => $m[1], 'p' => $m[2], 'm' => $m[3]] : null;
}

/* ---------------- point d'entrée public ----------------
   Un client qui a sa carte arrive TOUJOURS sur sa carte, avec un message si le
   point n'est pas ajouté. Une page seule ne sert qu'aux badges inconnus et aux
   puces mal programmées. */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  header('Cache-Control: no-store, private');
  $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
  $va = function (string $u) use ($base) { header('Location: ' . $base . $u); exit; };
  /* nv : retour de l'inscription (rejoindre.php), le tableau d'accueil doit s'ouvrir */
  $nv = $_GET['nv'] ?? '';
  $nv = in_array($nv, ['bienvenue', 'deja'], true) ? '&' . $nv . '=1' : '';
  $db = db_load();
  $v = badge_visite($db, $_GET, (string)($_SERVER['QUERY_STRING'] ?? ''), 'cookie_card_for');
  if ($v['t'] === 'carte') $va('/carte.php?c=' . rawurlencode($v['card']) . $nv . nfc_suite($v['r']));
  if ($v['t'] === 'inscription') {
    $s = shop_ref($db, $v['shopId']);
    $va('/rejoindre.php?s=' . rawurlencode((string)($s['joinToken'] ?? '')) . ($v['tap'] !== '' ? '&tap=' . $v['tap'] : ''));
  }
  $c = $v['card'] !== '' ? '/carte.php?c=' . rawurlencode($v['card']) . $nv : (($l = cookie_cards()) ? '/carte.php?c=' . rawurlencode($l[0]) : '');
  http_response_code($v['code']);
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Badge Fidelo</title>'
     . '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#000;color:#fff;font:16px/1.5 system-ui;text-align:center">'
     . '<div style="max-width:360px;padding:24px"><div style="font-size:42px" aria-hidden="true">⚠️</div><h1 style="font-size:21px;margin:12px 0 8px">' . e($v['titre']) . '</h1>'
     . '<p style="color:#b5b5b5;margin:0;text-wrap:balance">' . e($v['texte']) . '</p>'
     . ($c !== '' ? '<a href="' . e($base . $c) . '" style="display:inline-block;margin-top:22px;padding:14px 28px;border-radius:99px;background:#00d64f;color:#000;font-weight:700;text-decoration:none">Ouvrir ma carte</a>' : '')
     . '</div>';
}
