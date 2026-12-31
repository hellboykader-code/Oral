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
   Le client est reconnu par son cookie fidelo_card (comme le badge NFC
   statique historique carte.php?nfc=<shopId>, toujours accepté).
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
const NFC213_SAUT = 60;      // lectures perdues tolérées entre deux points
/* Hors de cette fenêtre (badge resté collé à un téléphone, compteur inventé),
   la lecture est refusée, mais si le MÊME client relit la puce dans les
   5 minutes et que le compteur a avancé, on se recale : le badge ne reste
   jamais bloqué chez le commerçant. Un lien seul, rejoué, reste refusé. */
function nfc213_ok(array $b, int $ctr, string $qui): bool {
  $prec = (int)($b['ctr'] ?? -1);
  if ($prec < 0 || ($ctr > $prec && $ctr - $prec <= NFC213_SAUT)) return true;
  $c = $b['cand'] ?? null;
  return is_array($c) && ($c['q'] ?? '') === $qui && now() - (int)($c['t'] ?? 0) <= 300
      && $ctr > (int)$c['c'] && $ctr - (int)$c['c'] <= NFC213_SAUT;
}
function nfc213_read(string $query): ?array {
  /* UID de 7 octets : 04… chez NXP, autre préfixe (53…, 1D…) sur les puces
     compatibles d'autres fabricants, courantes dans les lots bon marché. */
  if (!preg_match('/(?<![0-9A-Fa-f])([0-9A-F]{14})x([0-9A-F]{6})(?![0-9A-Fa-f])/', $query, $m)) return null;
  $ctr = hexdec($m[2]);
  return $ctr > 0 && $m[1] !== '00000000000000' ? ['uid' => $m[1], 'ctr' => (int)$ctr] : null;
}

/* ---------------- registre des badges ---------------- */
function badges_load(): array { $d = jread(BADGES_FILE); return is_array($d) ? $d : []; }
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

/* ---------------- limite de points NFC par jour ---------------- */
function nfc_today(): string { return (new DateTime('now', new DateTimeZone('Europe/Paris')))->format('Y-m-d'); }
function shop_nfc_day_max(array $shop): int {
  $n = (int)($shop['nfcDayMax'] ?? 1);
  return $n >= 0 && $n <= 5 ? $n : 1;   // 0 = pas de limite journalière
}
function nfc_day_ok(array $shop, array $c, bool $plafond = false): bool {
  $max = shop_nfc_day_max($shop);
  if ($max === 0 && $plafond) $max = 5;      // puce non signée : jamais « sans limite »
  if ($max === 0) return true;
  return ($c['nfcD'] ?? '') !== nfc_today() || (int)($c['nfcN'] ?? 0) < $max;
}
function nfc_day_bump(array &$c): void {
  $d = nfc_today();
  if (($c['nfcD'] ?? '') !== $d) { $c['nfcD'] = $d; $c['nfcN'] = 0; }
  $c['nfcN'] = (int)($c['nfcN'] ?? 0) + 1;
}

/* Ce que la carte doit dire après une lecture : jamais de refus muet. */
function nfc_suite(string $r): string {
  if (preg_match('/^recent:(\d+)$/', $r, $m)) return '&nfcwait=' . max(1, min(90, (int)$m[1]));
  return ['ok' => '&pt=1', 'max' => '&nfcmax=1'][$r] ?? '';
}
/* Crédite +1 point au client porteur du cookie, dans le commerce $shopId.
   Retourne 'ok' | 'recent:<secondes à attendre>' | 'max' | 'off' | 'nocard'. */
function nfc_credit(string $shopId, string $cookieCard, string $via, bool $plafond = false): string {
  if ($cookieCard === '') return 'nocard';
  $LOCK = db_lock($shopId);
  $db = db_load($shopId);
  $found = client_by_card($db, $cookieCard);
  if (!$found || $found['shop']['id'] !== $shopId) return 'nocard';
  if (shop_readonly($db, $found['shop'])) return 'off';     // abonnement arrêté : la carte s'ouvre, sans point
  foreach ($db['shops'] as $si => $s) {
    if ($s['id'] !== $shopId) continue;
    foreach ($s['clients'] as $ci => $cc) {
      if (($cc['card'] ?? '') !== $cookieCard && !in_array($cookieCard, $cc['alias'] ?? [], true)) continue;
      $c = &$db['shops'][$si]['clients'][$ci];
      /* Carte vierge pré-imprimée mais pas encore remise à un client (blank) :
         elle n'a pas de titulaire → on ne crédite jamais de point tant qu'elle
         n'a pas été activée (blank_activate). Sans ce garde, un « tap » NFC sur
         une carte encore en stock lui posait un point fantôme. */
      if (!empty($c['blank'])) return 'nocard';
      if (now() - (int)($c['last'] ?? 0) < 90 && (int)($c['visits'] ?? 0) > 0) return 'recent:' . (90 - (now() - (int)$c['last']));
      if (!nfc_day_ok($s, $c, $plafond)) return 'max';
      $c['points']++; $c['visits']++; $c['last'] = now();
      nfc_day_bump($c);
      $db['shops'][$si]['events'][] = ['at' => now(), 'type' => 'point', 'cid' => $c['id'], 'via' => $via];
      $parrainCard = client_first_visit_rewards($db['shops'][$si], $ci);
      if (count($db['shops'][$si]['events']) > 400) $db['shops'][$si]['events'] = array_slice($db['shops'][$si]['events'], -400);
      db_save($db);
      if ($parrainCard) gw_sync_later($shopId, $parrainCard);
      gw_sync_later($shopId, $cookieCard);
      return 'ok';
    }
  }
  return 'nocard';
}

/* ---------------- point d'entrée public ---------------- */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  header('Cache-Control: no-store, private');
  $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
  /* certaines applis collent « ?m=… » derrière une URL qui a déjà un « ? » */
  $id = (string)preg_replace('/[^A-Za-z0-9].*$/s', '', is_string($_GET['b'] ?? null) ? $_GET['b'] : '');
  $bad = function (string $why) use ($base) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Badge Fidelo</title>'
       . '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#000;color:#fff;font:16px system-ui;text-align:center;padding:24px">'
       . '<div><div style="font-size:42px">⚠️</div><h1 style="font-size:20px">' . e($why) . '</h1>'
       . '<p style="color:#8b8b8b">Approchez à nouveau votre téléphone du badge du commerçant.</p></div>';
    exit;
  };
  if (!badge_id_ok($id)) $bad('Badge inconnu');

  /* 1) vérification + consommation du compteur, sous verrou du registre */
  $BL = db_lock('badges');
  $all = badges_load();
  $b = $all[$id] ?? null;
  if (!$b || empty($b['on'])) $bad('Badge inconnu ou désactivé');
  $shopId = (string)$b['shop'];
  $cookieCard = cookie_card_for($shopId);   // le téléphone peut porter les cartes de plusieurs commerces
  $db0 = db_load();
  $shop0 = null; foreach ($db0['shops'] as $s) if ($s['id'] === $shopId) { $shop0 = $s; break; }
  if (!$shop0) $bad('Commerce introuvable');
  $join = $base . '/rejoindre.php?s=' . rawurlencode((string)($shop0['joinToken'] ?? ''));

  if ($b['kind'] !== 'point') {           // badge « inscription »
    $all[$id]['n'] = (int)($b['n'] ?? 0) + 1; $all[$id]['last'] = now(); badges_save($all);
    flock($BL, LOCK_UN);
    $found = $cookieCard !== '' ? client_by_card($db0, $cookieCard) : null;
    header('Location: ' . ($found && $found['shop']['id'] === $shopId ? $base . '/carte.php?c=' . rawurlencode($cookieCard) : $join));
    exit;
  }

  $b213 = badge_is213($b);
  $v = $b213 ? nfc213_read((string)($_SERVER['QUERY_STRING'] ?? ''))
             : nfc_verify((string)$b['key'], (string)($_GET['p'] ?? ''), (string)($_GET['m'] ?? ''));
  if (!$v) $bad('Lecture du badge non valide');
  if (!empty($b['uid']) && $b['uid'] !== $v['uid']) $bad('Badge non reconnu');
  if ($b213) {
    /* Sans carte dans ce commerce, on n'use pas le compteur : un robot ou
       un curieux ne peut pas bloquer le badge. */
    $f = $cookieCard !== '' ? client_by_card($db0, $cookieCard) : null;
    if (!$f || $f['shop']['id'] !== $shopId) { flock($BL, LOCK_UN); header('Location: ' . $join); exit; }
    $qui = substr(hash('sha256', $cookieCard), 0, 16);
    $prec = (int)($b['ctr'] ?? -1);
    if ($v['ctr'] === $prec && ($b['qui'] ?? '') === $qui) {   // simple rechargement de la page
      flock($BL, LOCK_UN);
      header('Location: ' . $base . '/carte.php?c=' . rawurlencode($cookieCard)); exit;
    }
    if (!nfc213_ok($b, $v['ctr'], $qui)) {
      $all[$id]['refus'] = (int)($b['refus'] ?? 0) + 1;
      $all[$id]['cand'] = ['c' => $v['ctr'], 'q' => $qui, 't' => now()];
      badges_save($all);
      $bad($v['ctr'] <= $prec ? 'Ce lien a déjà été utilisé' : 'Lecture du badge non valide');
    }
    $all[$id]['qui'] = $qui; unset($all[$id]['cand']);
  } elseif ($v['ctr'] <= (int)($b['ctr'] ?? -1)) $bad('Ce lien a déjà été utilisé');
  $all[$id]['uid'] = $v['uid']; $all[$id]['ctr'] = $v['ctr'];
  $all[$id]['n'] = (int)($b['n'] ?? 0) + 1; $all[$id]['last'] = now();
  badges_save($all);
  flock($BL, LOCK_UN);

  /* 2) crédit du point au client du cookie */
  $r = nfc_credit($shopId, $cookieCard, 'badge', $b213);
  if ($r === 'nocard') { header('Location: ' . $join); exit; }
  header('Location: ' . $base . '/carte.php?c=' . rawurlencode($cookieCard) . nfc_suite($r));
  exit;
}
