<?php
/* ==================================================================
   Fidelo — noyau backend (données + auth + sécurité).
   Aucune sortie ici ; inclus par index/carte/inscription/console/api.
   Stockage : data/db.json (protégé par .htaccess). Multi-commerçant.
   ================================================================== */
declare(strict_types=1);
mb_internal_encoding('UTF-8');
if (!headers_sent()) header_remove('X-Powered-By');   // ne pas afficher la version de PHP

/* Entrées : Fidelo n'attend que des TEXTES. « ?c[]=1 » envoie un tableau et
   faisait planter la page (erreur 500) : on l'ignore dès l'entrée. */
foreach (['_GET', '_POST', '_COOKIE'] as $g) $GLOBALS[$g] = array_filter($GLOBALS[$g] ?? [], 'is_string');
unset($g);

/* L'en-tête Host vient du visiteur et sert à construire des liens (retour de
   paiement Stripe, e-mails, parrainage). Hors liste → adresse officielle. */
if (isset($_SERVER['HTTP_HOST'])
    && !preg_match('/^((www\.)?fidelo\.site|localhost|127\.0\.0\.1)(:\d{1,5})?$/i', (string)$_SERVER['HTTP_HOST']))
  $_SERVER['HTTP_HOST'] = 'fidelo.site';

define('FIDELO_ROOT', __DIR__);
define('DATA_DIR', __DIR__ . '/data');
define('DB_FILE',  DATA_DIR . '/db.json');

/* Un appareil de confiance (déverrouillage par code/visage) n'est pas
   éternel : au-delà, il faut repasser par le mot de passe. */
define('DEVICE_TTL', 120 * 86400);      // 120 jours
define('ADMIN_TTL', 8 * 3600);          // console : 8 h d'inactivité → reconnexion
define('SESSION_TTL', 60 * 60 * 24 * 30);

/* Clé de secours de la console propriétaire (?k=…), pour le jour où le mot
   de passe est perdu — la porte normale reste le mot de passe.
   ⚠️ Ne JAMAIS écrire la vraie clé ici : ce fichier est suivi par un dépôt
   Git PUBLIC. Réglez FIDELO_ADMIN_KEY comme variable d'environnement sur
   le serveur, ou modifiez cette ligne UNIQUEMENT sur la copie EN LIGNE
   (jamais dans Git) avec une valeur générée par vous
   (ex. bin2hex(random_bytes(24))). Tant qu'aucune vraie clé n'est réglée,
   la clé de secours reste désactivée (strlen < 16 ci-dessous) — seul le
   mot de passe permet de se connecter.
   Méthode recommandée : un fichier config.ini posé UNIQUEMENT sur le
   serveur, à côté de lib.php (jamais dans Git ni dans un zip livré) :
       ADMIN_KEY = "votre-cle"
   Le .htaccess refuse déjà tout accès web aux .ini, et le fichier est LU
   (parse_ini_file), jamais exécuté : une faute de frappe ne peut pas
   afficher la clé dans une page. lib.php peut ainsi être remplacé sans
   jamais toucher à la clé. */
if (!defined('ADMIN_KEY')) {
  $cfgIni = __DIR__ . '/config.ini';
  $cfg = is_file($cfgIni) ? (@parse_ini_file($cfgIni) ?: []) : [];
  define('ADMIN_KEY', (string)($cfg['ADMIN_KEY'] ?? (getenv('FIDELO_ADMIN_KEY') ?: '')));
  unset($cfgIni, $cfg);
}

/* ---------- session durcie ---------- */
function fidelo_session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  $secure = is_https();
  session_set_cookie_params([
    'lifetime' => SESSION_TTL,
    'path'     => '/',
    'secure'   => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  session_name('fidelo_sid');
  session_start();
}

/* ==================================================================
   STOCKAGE — un fichier par commerce.

   data/db.json          index léger : réglages + fiche de chaque commerce
                         (nom, récompenses, appareils, compteurs). PAS les clients.
   data/shops/<id>.json  les clients et l'historique de CE commerce.
   data/cards.json       carte → commerce (pour ouvrir une carte sans tout lire).
   data/.lock-<id>       verrou par commerce : deux commerçants ne s'attendent plus.

   Pourquoi : avec tout dans un seul fichier, à 150 commerces la lecture
   dépassait la mémoire autorisée (page blanche) et un scan bloquait tout
   le monde. Ici chaque requête ne lit que ce qu'elle utilise.
   ================================================================== */
define('SHOPS_DIR', DATA_DIR . '/shops');
define('CARDS_FILE', DATA_DIR . '/cards.json');

function jread(string $file) {
  if (!is_file($file)) return null;
  $d = json_decode((string)file_get_contents($file), true);
  return is_array($d) ? $d : null;
}
function jwrite(string $file, array $data): bool {
  $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  if ($json === false) { error_log('Fidelo : encodage impossible ' . $file); return false; }
  $dir = dirname($file);
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $tmp = $file . '.' . getmypid() . '.tmp';
  if (@file_put_contents($tmp, $json) !== strlen($json)) { @unlink($tmp);
    error_log('Fidelo : écriture incomplète ' . $file . ' (disque plein ?)'); return false; }
  if (!@rename($tmp, $file)) { @unlink($tmp); error_log('Fidelo : rename impossible ' . $file); return false; }
  return true;
}

/* ---------- index carte → commerce ---------- */
function cards_load(): array { return jread(CARDS_FILE) ?? []; }
function cards_save(array $m): bool { return jwrite(CARDS_FILE, $m); }
/* Met à jour l'index pour UN commerce (ses cartes et ses alias). */
function cards_sync(string $shopId, array $clients): void {
  /* data/cards.json est partagé par TOUS les commerces : sans verrou, deux
     commerces qui écrivent en même temps perdaient les cartes de l'autre
     (carte « introuvable » au scan suivant). */
  $L = @fopen(DATA_DIR . '/.cardslock', 'c');
  if ($L) @flock($L, LOCK_EX);
  cards_sync_locked($shopId, $clients);
  if ($L) { @flock($L, LOCK_UN); @fclose($L); }
}
function cards_sync_locked(string $shopId, array $clients): void {
  $m = cards_load();
  foreach ($m as $card => $sid) if ($sid === $shopId) unset($m[$card]);
  foreach ($clients as $c) {
    if (!empty($c['card'])) $m[$c['card']] = $shopId;
    foreach (($c['alias'] ?? []) as $al) if ($al !== '') $m[$al] = $shopId;
  }
  cards_save($m);
}

/* ---------- données d'un commerce ---------- */
function shard_file(string $id): string { return SHOPS_DIR . '/' . preg_replace('/[^A-Za-z0-9_-]/', '', $id) . '.json'; }
function shard_read(string $id): array {
  $d = jread(shard_file($id));
  return ['clients' => $d['clients'] ?? [], 'events' => $d['events'] ?? []];
}
function shard_write(string $id, array $clients, array $events): bool {
  stats_roll($id, $clients, $events);   // compteurs mensuels AVANT la troncature des events
  if (count($events) > 300) $events = array_slice($events, -300);
  $ok = jwrite(shard_file($id), ['clients' => array_values($clients), 'events' => array_values($events)]);
  if ($ok) cards_sync($id, $clients);
  return $ok;
}

/* ---------- compteurs mensuels (rapport du commerçant) ----------
   Les events sont tronqués à 300 : on les cumule donc par mois dans
   data/shops/<id>.stats.json au moment de l'écriture, sans jamais les
   compter deux fois (curseur lastAt + nombre déjà vus à cette seconde).
   Un retour « grâce à la relance » = 1er point d'un client après sa
   relance automatique (client.wbAt) → client.wbBackAt posé ici. */
function stats_file(string $id): string { return SHOPS_DIR . '/' . preg_replace('/[^A-Za-z0-9_-]/', '', $id) . '.stats.json'; }
function stats_read(string $id): array {
  $d = jread(stats_file($id));
  return ['months' => $d['months'] ?? [], 'lastAt' => (int)($d['lastAt'] ?? 0), 'lastAtN' => (int)($d['lastAtN'] ?? 0)];
}
function stats_roll(string $id, array &$clients, array $events): void {
  if (!$events) return;
  $st = stats_read($id);
  $lastAt = $st['lastAt']; $seenAtLast = 0; $changed = false;
  $byId = [];
  foreach ($clients as $i => $c) if (isset($c['id'])) $byId[$c['id']] = $i;
  foreach ($events as $ev) {
    $at = (int)($ev['at'] ?? 0);
    if ($at < $st['lastAt']) continue;
    if ($at === $st['lastAt']) { $seenAtLast++; if ($seenAtLast <= $st['lastAtN']) continue; }
    $m = date('Y-m', $at); $t = preg_replace('/[^a-z_]/', '', (string)($ev['type'] ?? '')) ?: 'autre';
    $st['months'][$m][$t] = (int)($st['months'][$m][$t] ?? 0) + 1;
    if ($t === 'point' && isset($ev['cid'], $byId[$ev['cid']])) {
      $c = &$clients[$byId[$ev['cid']]];
      if (!empty($c['wbAt']) && $at > (int)$c['wbAt'] && empty($c['wbBackAt'])) {
        $c['wbBackAt'] = $at;
        $st['months'][$m]['wbBack'] = (int)($st['months'][$m]['wbBack'] ?? 0) + 1;
      }
      unset($c);
    }
    $changed = true; $lastAt = $at;
  }
  if (!$changed) return;
  $n = 0; foreach ($events as $ev) if ((int)($ev['at'] ?? 0) === $lastAt) $n++;
  $st['lastAt'] = $lastAt; $st['lastAtN'] = $n;
  ksort($st['months']); $st['months'] = array_slice($st['months'], -24, null, true);
  jwrite(stats_file($id), $st);
}

/* ---------- verrous ---------- */
function db_lock(?string $shopId = null) {
  if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0775, true);
  $f = DATA_DIR . ($shopId ? '/.lock-' . preg_replace('/[^A-Za-z0-9_-]/', '', $shopId) : '/.dblock');
  $fh = @fopen($f, 'c');
  if ($fh) @flock($fh, LOCK_EX);
  return $fh;   // gardé vivant jusqu'à la fin de la requête
}

/* ---------- chargement ----------
   $hydrate = identifiant du commerce dont on a besoin des clients.
   Les autres commerces reviennent sans leurs clients (juste le compteur). */
function db_load(?string $hydrate = null): array {
  if (!is_dir(DATA_DIR)) @mkdir(DATA_DIR, 0775, true);
  if (!is_file(DB_FILE)) { $db = db_seed(); db_save($db); return $db; }
  db_backup();
  $raw = file_get_contents(DB_FILE);
  $db  = json_decode($raw ?: '', true);

  if (!is_array($db) || !isset($db['shops'])) {
    /* Fichier illisible : on ne repart JAMAIS de zéro. */
    @copy(DB_FILE, DATA_DIR . '/db.corrompu-' . date('Ymd-His') . '.json');
    $backups = glob(DATA_DIR . '/backups/db-*.json*') ?: [];
    rsort($backups);
    foreach ($backups as $b) {
      $c = str_ends_with($b, '.gz') ? gzdecode((string)file_get_contents($b)) : file_get_contents($b);
      $try = json_decode((string)$c, true);
      if (is_array($try) && isset($try['shops'])) {
        @file_put_contents(DB_FILE, json_encode($try, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        error_log('Fidelo : index corrompu, restauré depuis ' . basename($b));
        $db = $try; break;
      }
    }
    if (!is_array($db) || !isset($db['shops'])) {
      error_log('Fidelo : index corrompu et aucune sauvegarde exploitable.');
      http_response_code(503);
      header('Content-Type: text/plain; charset=utf-8');
      exit("Service momentanément indisponible. Vos données sont conservées dans data/.\n");
    }
  }

  /* Migration automatique depuis l'ancien format (tout dans db.json). */
  $migre = false;
  foreach ($db['shops'] as $i => $sh) {
    if (isset($sh['clients']) || isset($sh['events'])) {
      shard_write($sh['id'], $sh['clients'] ?? [], $sh['events'] ?? []);
      $db['shops'][$i]['nClients'] = count(real_clients($sh['clients'] ?? []));
      unset($db['shops'][$i]['clients'], $db['shops'][$i]['events']);
      $migre = true;
    }
  }
  if ($migre) { jwrite(DB_FILE, $db); error_log('Fidelo : migration vers un fichier par commerce effectuée.'); }

  if (!isset($db['settings']['promos'])) {          // base créée avant les codes promo
    $db['settings']['promos'] = promos_defaut();
    jwrite(DB_FILE, $db);
  }
  db_base_mark($db);
  if ($hydrate !== null && $hydrate !== '') shop_hydrate($db, $hydrate);
  return $db;
}

/* ---------- écritures concurrentes de l'index ----------
   Chaque requête ne verrouille que SON commerce (api.php, carte.php…), mais
   toutes réécrivent data/db.json en entier. Sans précaution, une requête
   lente écrasait les changements faits entre-temps par une autre : mot de
   passe de la console qui « revient » à l'ancien, clé Stripe effacée, kit
   payé (webhook) perdu pendant que le commerçant actualise sa page…
   → db_load() garde une copie de ce qu'il a lu ; db_save() relit le fichier
   sous un verrou dédié et ne réécrit QUE ce que cette requête a modifié
   (fusion à 3 voies : réglage par réglage, commerce par commerce, champ par
   champ). Ce qu'une autre requête a changé entre-temps est conservé. */
function db_base_mark(array &$db): void {
  static $n = 0;
  $id = 'b' . (++$n);
  $GLOBALS['FIDELO_DB_BASES'][$id] = $db;
  if (count($GLOBALS['FIDELO_DB_BASES']) > 8) array_shift($GLOBALS['FIDELO_DB_BASES']);
  $db['_bid'] = $id;
}
/* fusion d'une valeur : si je n'y ai pas touché, la version disque gagne */
function db_merge_val(bool $hasBase, $base, bool $hasMine, $mine, bool $hasDisk, $disk, bool &$keep) {
  $mineChanged = $hasMine !== $hasBase || ($hasMine && $mine !== $base);
  if ($mineChanged) { $keep = $hasMine; return $mine; }
  $keep = $hasDisk; return $disk;
}
function db_merge_map(array $base, array $mine, array $disk): array {
  $out = [];
  foreach (array_keys($disk + $mine + $base) as $k) {
    $keep = false;
    $v = db_merge_val(array_key_exists($k, $base), $base[$k] ?? null,
                      array_key_exists($k, $mine), $mine[$k] ?? null,
                      array_key_exists($k, $disk), $disk[$k] ?? null, $keep);
    if ($keep) $out[$k] = $v;
  }
  return $out;
}
function db_merge_shops(array $base, array $mine, array $disk): array {
  $byId = function (array $l): array { $m = []; foreach ($l as $s) if (isset($s['id'])) $m[$s['id']] = $s; return $m; };
  $B = $byId($base); $M = $byId($mine); $D = $byId($disk);
  $ordre = array_keys($D);
  foreach (array_keys($M) as $id) if (!isset($D[$id])) $ordre[] = $id;
  $out = [];
  foreach ($ordre as $id) {
    $inB = isset($B[$id]); $inM = isset($M[$id]); $inD = isset($D[$id]);
    if ($inM && !$inB) { $out[] = $M[$id]; continue; }              // créé par moi
    if (!$inM && $inB) continue;                                     // supprimé par moi
    if (!$inM) { if ($inD) $out[] = $D[$id]; continue; }             // inconnu de moi : disque
    if (!$inD) {                                                     // supprimé ailleurs
      if ($M[$id] !== $B[$id]) $out[] = $M[$id];                     // … mais modifié par moi
      continue;
    }
    $out[] = db_merge_map($B[$id], $M[$id], $D[$id]);
  }
  return $out;
}
function db_merge_index(array $base, array $mine, array $disk): array {
  $out = [];
  foreach (array_keys($disk + $mine + $base) as $k) {
    $hb = array_key_exists($k, $base); $hm = array_key_exists($k, $mine); $hd = array_key_exists($k, $disk);
    if ($k === 'shops') { $out['shops'] = db_merge_shops($base['shops'] ?? [], $mine['shops'] ?? [], $disk['shops'] ?? []); continue; }
    if (in_array($k, ['settings', '_rl'], true) && is_array($mine[$k] ?? null) && is_array($disk[$k] ?? null)) {
      $out[$k] = db_merge_map(is_array($base[$k] ?? null) ? $base[$k] : [], $mine[$k], $disk[$k]); continue;
    }
    $keep = false;
    $v = db_merge_val($hb, $base[$k] ?? null, $hm, $mine[$k] ?? null, $hd, $disk[$k] ?? null, $keep);
    if ($keep) $out[$k] = $v;
  }
  return $out;
}

/* Charge les clients d'un commerce dans $db (et le marque comme « à écrire »). */
function shop_hydrate(array &$db, string $id): bool {
  foreach ($db['shops'] as $i => $sh) {
    if ($sh['id'] !== $id) continue;
    if (!empty($sh['_h'])) return true;
    $d = shard_read($id);
    $db['shops'][$i]['clients'] = $d['clients'];
    $db['shops'][$i]['events']  = $d['events'];
    $db['shops'][$i]['_h'] = true;
    return true;
  }
  return false;
}

/* Écrit l'index + le fichier de chaque commerce chargé. */
function db_save(array $db): bool {
  if (!isset($db['shops'])) { error_log('Fidelo : db_save refusé (structure invalide)'); return false; }
  $index = $db;
  /* ⚠️ Une référence vivante (`$ref = &shop_ref(...)`) survit à la copie du
     tableau : sans cette recopie, le unset() ci-dessous vidait aussi les
     clients de l'appelant (relance auto et bilan lancés sur 0 client). */
  $index['shops'] = array_map(fn($s) => $s, $db['shops']);
  foreach ($index['shops'] as $i => $sh) {
    if (!empty($sh['_h'])) {
      if (!shard_write($sh['id'], $sh['clients'] ?? [], $sh['events'] ?? [])) return false;
      $index['shops'][$i]['nClients'] = count(real_clients($sh['clients'] ?? []));
    }
    unset($index['shops'][$i]['clients'], $index['shops'][$i]['events'], $index['shops'][$i]['_h']);
  }
  $bid = (string)($index['_bid'] ?? ''); unset($index['_bid']);
  $base = $GLOBALS['FIDELO_DB_BASES'][$bid] ?? null;
  /* verrou court, dédié à l'index (pris en dernier, relâché aussitôt :
     aucun risque d'interblocage avec les verrous des commerces) */
  $L = @fopen(DATA_DIR . '/.indexlock', 'c');
  if ($L) @flock($L, LOCK_EX);
  if (is_array($base)) {
    unset($base['_bid']);
    $disk = jread(DB_FILE);
    if (is_array($disk) && isset($disk['shops'])) $index = db_merge_index($base, $index, $disk);
  }
  $ok = jwrite(DB_FILE, $index);
  if ($ok) {
    @chmod(DB_FILE, 0640);
    if ($bid !== '') $GLOBALS['FIDELO_DB_BASES'][$bid] = $index;
  }
  if ($L) { @flock($L, LOCK_UN); @fclose($L); }
  return $ok;
}

/* Registre des badges NFC (badge.php). Fichier perdu ou illisible : on reprend la
   dernière archive au lieu de repartir d'un registre vide, sinon la prochaine
   écriture effacerait tous les badges déjà distribués aux commerçants. */
function badges_registre(): array {
  $d = jread(DATA_DIR . '/badges.json');
  if (is_array($d)) return $d;
  $l = glob(DATA_DIR . '/backups/db-*.json.gz') ?: [];
  rsort($l);
  foreach ($l as $f) {
    $a = json_decode((string)@gzdecode((string)@file_get_contents($f)), true);
    if (!is_array($a['badges'] ?? null)) continue;          // archive d'avant le 31/12/2026
    if ($a['badges']) error_log('Fidelo : registre des badges repris de ' . basename($f));
    return $a['badges'];
  }
  return [];
}
/* Archive complète (index + tous les commerces + index des cartes + badges NFC). */
function backup_write(string $chemin): bool {
  if (!is_file(DB_FILE)) return false;
  $dir = dirname($chemin);
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $all = ['index' => jread(DB_FILE), 'shops' => [], 'cards' => cards_load(), 'badges' => badges_registre(), 'at' => now()];
  foreach (glob(SHOPS_DIR . '/*.json') ?: [] as $f)
    $all['shops'][basename($f, '.json')] = jread($f);
  $gz = gzencode(json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '', 6);
  if ($gz === false) return false;
  return @file_put_contents($chemin, $gz) !== false;
}

/* Sauvegarde automatique : une par jour, RAFRAÎCHIE si la journée avance
   (sinon une panne à 18 h ne laisserait que l'état de 8 h du matin). */
function db_backup(): void {
  $dir = DATA_DIR . '/backups';
  $today = $dir . '/db-' . date('Y-m-d') . '.json.gz';
  if (!is_file(DB_FILE)) return;
  $age = is_file($today) ? (now() - filemtime($today)) : PHP_INT_MAX;
  if ($age < 4 * 3600) return;                 // au plus une archive toutes les 4 h
  backup_write($today);
  backups_purge();
}

/* Durée promise aux commerçants (politique de confidentialité, page de
   suppression, application) : une archive disparaît au bout de 30 jours.
   Avant, une archive par mois était gardée un an : les données d'un compte
   supprimé y restaient. L'archive du jour n'est jamais effacée. */
const BACKUP_JOURS = 30;
function backups_purge(): int {
  $dir = DATA_DIR . '/backups'; $n = 0;
  $limite = date('Y-m-d', now() - BACKUP_JOURS * 86400);
  foreach (glob($dir . '/db-*.json*') ?: [] as $f) {
    if (!preg_match('/^db-(\d{4}-\d{2}-\d{2})\.json(\.gz)?$/', basename($f), $m)) continue;
    if (($m[1] < $limite || empty($m[2])) && @unlink($f)) $n++;      // trop ancienne, ou ancien format non compressé
  }
  foreach (array_merge(glob($dir . '/avant-restauration-*') ?: [], glob(DATA_DIR . '/db.corrompu-*') ?: []) as $f)
    if ((int)@filemtime($f) < now() - BACKUP_JOURS * 86400 && @unlink($f)) $n++;
  return $n;
}

/* ---------- certificat HTTPS ---------- */
const SSL_ALERTE = 14;       // prévenir quand il reste ce nombre de jours
/* Jours restants avant la fin du certificat HTTPS (null = pas pu le lire). Le
   certificat est seulement lu, donc accepté même expiré. */
function ssl_jours(string $hote): ?int {
  $x = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $hote]]);
  $s = @stream_socket_client('ssl://' . $hote . ':443', $no, $msg, 8, STREAM_CLIENT_CONNECT, $x);
  if (!$s) return null;
  $pem = stream_context_get_params($s)['options']['ssl']['peer_certificate'] ?? null;
  fclose($s);
  $c = $pem ? openssl_x509_parse($pem) : false;
  return isset($c['validTo_time_t']) ? (int)floor(($c['validTo_time_t'] - time()) / 86400) : null;
}

/* ---------- helpers ---------- */
/* Compteurs « aujourd'hui » de l'espace commerçant (points, cadeaux). */
function jour_reset(array &$shop): void {
  $d = date('Y-m-d');
  if (($shop['today']['day'] ?? '') !== $d) $shop['today'] = ['pts' => 0, 'rw' => 0, 'day' => $d];
}
/* Une image de quelques Mo peut faire 30 000 × 30 000 px une fois décodée et
   épuiser la mémoire du serveur : on lit ses dimensions AVANT de la décoder. */
function img_dims_ok(string $bin, int $maxSide = 8000, int $maxPx = 40000000): bool {
  $i = @getimagesizefromstring($bin);
  if (!$i || empty($i[0]) || empty($i[1])) return false;
  return $i[0] <= $maxSide && $i[1] <= $maxSide && $i[0] * $i[1] <= $maxPx;
}
function e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
function rid(int $n = 6): string { return substr(strtoupper(bin2hex(random_bytes($n))), 0, $n); }
function tok(int $n = 20): string { return rtrim(strtr(base64_encode(random_bytes($n)), '+/', '-_'), '='); }
/* Code court lisible pour saisie manuelle (sans 0/O/1/I/L). */
function shortcode(int $n = 4): string {
  $al = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; $s = '';
  for ($i = 0; $i < $n; $i++) $s .= $al[random_int(0, strlen($al) - 1)];
  return $s;
}
function now(): int { return time(); }
function norm_tel(string $t): string {
  $d = preg_replace('/\D/', '', $t);
  if (strlen($d) === 11 && str_starts_with($d, '33')) $d = '0' . substr($d, 2);
  return $d;
}
function json_out($x, int $code = 200): void {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($x, JSON_UNESCAPED_UNICODE);
  exit;
}
/* ⚠️ SÉCURITÉ : ne JAMAIS faire confiance à X-Forwarded-For envoyé par le
   client — n'importe qui peut l'inventer et contourner toutes les limites
   de tentatives. On prend l'adresse réelle de la connexion. Les en-têtes de
   proxy ne sont lus que si l'hébergeur est explicitement déclaré de confiance
   (constante FIDELO_TRUSTED_PROXY dans ce fichier). */
function client_ip(): string {
  $real = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
  if (defined('FIDELO_TRUSTED_PROXY') && FIDELO_TRUSTED_PROXY) {
    // Cloudflare / proxy déclaré : on prend la PREMIÈRE adresse de la chaîne
    $h = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($h !== '') {
      $first = trim(explode(',', $h)[0]);
      if (filter_var($first, FILTER_VALIDATE_IP)) return $first;
    }
  }
  return $real;
}

/* HTTPS réel, y compris derrière un proxy qui termine le TLS (cPanel, CDN). */
function is_https(): bool {
  return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
      || (($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on')
      || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
}

/* ---------- WebAuthn (déverrouillage par le visage / l'empreinte) ---------- */
function b64u_dec(string $s): string { return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }
function spki_pem(string $der): string { return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n"; }
function wa_rpid(): string { return preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'); }
function wa_origin(): string {
  return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}
/* Vérifie une assertion WebAuthn (signature de l'authentificateur). Strict :
   type, challenge, origin, rpIdHash, présence utilisateur, puis signature. */
function wa_verify_assertion(string $authDataB64, string $clientDataB64, string $sigB64, string $pubSpkiB64, string $challengeB64u): bool {
  if (strlen($challengeB64u) < 32) return false;       // aucun défi émis dans cette session
  $clientData = base64_decode($clientDataB64);
  $cd = json_decode($clientData, true);
  if (!is_array($cd)) return false;
  if (($cd['type'] ?? '') !== 'webauthn.get') return false;
  if (!hash_equals($challengeB64u, (string)($cd['challenge'] ?? ''))) return false;
  if (($cd['origin'] ?? '') !== wa_origin()) return false;
  $authData = base64_decode($authDataB64);
  if (strlen($authData) < 37) return false;
  if (!hash_equals(hash('sha256', wa_rpid(), true), substr($authData, 0, 32))) return false;
  // Présence requise (0x01). L'identité (visage/empreinte, 0x04) est exigée
  // côté navigateur (userVerification:'required') : l'imposer AUSSI ici bloquait
  // des passkeys réels (Chrome/iCloud sur Mac) → on vérifie UV seulement s'il a
  // été enregistré avec, sans jamais verrouiller le gérant légitime dehors.
  if ((ord($authData[32]) & 0x01) === 0) return false;
  $signed = $authData . hash('sha256', $clientData, true);
  $pem = spki_pem(base64_decode($pubSpkiB64));
  return openssl_verify($signed, base64_decode($sigB64), $pem, OPENSSL_ALGO_SHA256) === 1;
}

/* ---------- CSRF ---------- */
function csrf_token(): string {
  fidelo_session();
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = tok(24);
  return $_SESSION['csrf'];
}
function csrf_check(): void {
  fidelo_session();
  $sent = $_SERVER['HTTP_X_CSRF'] ?? ($_POST['_csrf'] ?? '');
  if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)$sent)) {
    /* On joint un jeton neuf : l'app garde le sien en mémoire et resterait
       bloquée après une déconnexion ou une session expirée. Sans risque : un
       autre site ne peut pas lire cette réponse (comme celle de `me`). */
    json_out(['ok' => false, 'error' => 'csrf', 'csrf' => csrf_token()], 403);
  }
}

/* ---------- limitation de débit (anti-brute-force) ---------- */
function rate_hit(array &$db, string $key, int $max, int $window): bool {
  // retourne true si AUTORISÉ, false si bloqué
  $db['_rl'] = $db['_rl'] ?? [];
  $k = sha1($key);
  $t = now();
  $arr = array_values(array_filter($db['_rl'][$k] ?? [], fn($ts) => $ts > $t - $window));
  if (count($arr) >= $max) { $db['_rl'][$k] = $arr; return false; }
  $arr[] = $t; $db['_rl'][$k] = $arr;
  /* Purge : d'abord les compteurs périmés (aucune fenêtre ne dépasse 24 h),
     puis seulement les plus anciens. Avant, on coupait aveuglément à 500
     entrées : quelqu'un pouvait inonder la table de clés bidon et effacer
     le compteur qui protège la connexion à la console (essais illimités). */
  if (count($db['_rl']) > 3000) {
    foreach ($db['_rl'] as $kk => $ts) if (!$ts || max($ts) < $t - 86400) unset($db['_rl'][$kk]);
    if (count($db['_rl']) > 3000) {
      uasort($db['_rl'], fn($x, $y) => (max($y ?: [0])) <=> (max($x ?: [0])));
      $db['_rl'] = array_slice($db['_rl'], 0, 3000, true);
    }
  }
  return true;
}
function rate_reset(array &$db, string $key): void {
  $db['_rl'][sha1($key)] = [];
}

/* ---------- contrôle des saisies ---------- */
/* Adresse e-mail simple. ⚠️ FILTER_VALIDATE_EMAIL seul accepte des adresses
   comme "<img onerror=…>"@x.fr : du code qui s'exécutait ensuite dans la
   console du propriétaire. */
function email_ok(string $m): bool {
  return strlen($m) <= 120 && filter_var($m, FILTER_VALIDATE_EMAIL) !== false
    && preg_match('/^[a-z0-9_][a-z0-9._%+\-]*@(?:[a-z0-9\-]+\.)+[a-z]{2,24}$/i', $m) === 1;
}
const SHOP_TYPES = ['Café', 'Restaurant', 'Boulangerie', 'Boucherie', 'Salon', 'Commerce'];
const PASS_MIN = 8;
/* Codes et mots de passe que tout le monde essaie en premier. */
function pin_weak(string $pin): bool {
  return preg_match('/^(\d)\1{3}$/', $pin) === 1
    || in_array($pin, ['1234', '4321', '1212', '0123', '2580', '1122', '1313', '2468'], true);
}
function pass_weak(string $p): bool {
  $p = mb_strtolower($p);
  return mb_strlen($p) < PASS_MIN || preg_match('/^(.)\1*$/u', $p) === 1
    || in_array($p, ['12345678', '123456789', '1234567890', '87654321', 'password', 'password1', 'motdepasse',
      'azertyui', 'azertyuiop', 'azerty123', 'qwertyui', 'qwerty123', 'demo1234', 'test1234', 'fidelo123', '11223344'], true);
}
/* Cellule CSV : Excel exécute un texte qui commence par = + - @. Un client
   peut choisir son prénom → on neutralise (les numéros +33… restent tels quels). */
function csv_cell(string $v): string {
  if (preg_match('/^[=+\-@\t\r]/', $v) && !preg_match('/^\+[\d\s.]+$/', $v)) $v = "'" . $v;
  return '"' . str_replace('"', '""', $v) . '"';
}
/* Lien web saisi par le commerçant : http(s) uniquement (jamais javascript:). */
function web_url_ok(string $u): bool {
  return preg_match('#^https?://#i', $u) === 1 && filter_var($u, FILTER_VALIDATE_URL) !== false;
}

/* ================================================================
   COMMERÇANTS (multi-tenant). Toute opération est cloisonnée par
   l'id du commerce en SESSION — jamais par un id venu de la requête.
   ================================================================ */
function &shop_ref(array &$db, string $id) {
  foreach ($db['shops'] as $i => $s) if ($s['id'] === $id) return $db['shops'][$i];
  $null = null; return $null;
}
function shop_by_email(array $db, string $email): ?array {
  $email = mb_strtolower(trim($email));
  foreach ($db['shops'] as $s) if (mb_strtolower($s['email']) === $email) return $s;
  return null;
}
/* Tous les commerces portant cet e-mail (des doublons historiques peuvent
   exister). Sert à la connexion : on choisit celui dont le mot de passe
   correspond, pas simplement le premier de la liste. */
function shops_by_email(array $db, string $email): array {
  $email = mb_strtolower(trim($email));
  $out = [];
  foreach ($db['shops'] as $s) if (mb_strtolower($s['email']) === $email) $out[] = $s;
  return $out;
}
function shop_by_join(array $db, string $token): ?array {
  if ($token === '') return null;
  foreach ($db['shops'] as $s) if (hash_equals((string)($s['joinToken'] ?? ''), $token)) return $s;
  return null;
}
function shop_by_short(array $db, string $code): ?array {
  $code = strtoupper($code);
  if ($code === '') return null;
  foreach ($db['shops'] as $s) if (strtoupper($s['shortCode'] ?? '') === $code) return $s;
  return null;
}
/* Génération GARANTIE unique (anti-collision) d'un code court / d'une carte. */
function unique_short(array $db): string { do { $c = shortcode(4); } while (shop_by_short($db, $c)); return $c; }
function unique_card(array $db): string { do { $t = tok(8); } while (card_taken($t)); return $t; }
/* Cartes pré-imprimées à l'avance (stock physique), pas encore remises à un
   client précis : présentes dans clients[] (même stockage, même carte QR)
   mais marquées 'blank'=>true, exclues des listes/quota/stats tant qu'elles
   ne sont pas activées (blank_activate). */
function real_clients(array $clients): array {
  return array_values(array_filter($clients, fn($c) => empty($c['blank'])));
}
/* Un client identique existe-t-il déjà dans CE commerce (anti-doublon) ?
   Match UNIQUEMENT par téléphone normalisé (identifiant fiable) : deux personnes
   du même nom ne seront JAMAIS fusionnées par erreur. Sans téléphone → pas de match. */
function client_find_existing(array $shop, string $name, string $tel): ?array {
  $tn = norm_tel($tel);
  if (strlen($tn) < 9) return null;
  foreach (($shop['clients'] ?? []) as $c) if (norm_tel($c['tel'] ?? '') === $tn) return $c;
  return null;
}
/* Même personne ? Prénom identique, et nom identique si la fiche en a un
   (sans tenir compte des accents, majuscules, espaces). */
function same_person(string $a, string $b): bool {
  $n = function (string $s): array {
    $s = mb_strtolower($s);
    $s = strtr($s, ['à'=>'a','â'=>'a','ä'=>'a','á'=>'a','ç'=>'c','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e','î'=>'i','ï'=>'i','í'=>'i',
                    'ô'=>'o','ö'=>'o','ó'=>'o','ù'=>'u','û'=>'u','ü'=>'u','ú'=>'u','ÿ'=>'y','ñ'=>'n','œ'=>'oe','æ'=>'ae']);
    return preg_split('/[^\p{L}\p{N}]+/u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];
  };
  $x = $n($a); $y = $n($b);
  if (!$x || !$y || $x[0] !== $y[0]) return false;
  return count($y) === 1 || $x === $y;                 // $b = la fiche enregistrée
}
/* Client parrain d'un lien ?par=<code> (même commerce uniquement), ou null. */
function client_parrain(array $shop, string $par): ?array {
  if ($par !== '' && shop_ref_bonus($shop) > 0) foreach ($shop['clients'] ?? [] as $pc)
    if (($pc['rc'] ?? '') !== '' && hash_equals($pc['rc'], $par) && empty($pc['corbeille'])) return $pc;
  return null;
}
/* Inscription par le client lui-même (page rejoindre.php et App Clip) : mêmes limites,
   même anti-doublon. $shop est hydraté et verrouillé par l'appelant.
   → ['card'=>…, 'quoi'=>'bienvenue'|'deja'] ou ['err'=>message à afficher]. */
function client_inscrire(array &$db, array $shop, string $prenom, string $nom, string $tel, ?array $parrain = null): array {
  /* Par commerce : ses clients partagent souvent une même adresse (Wi-Fi du magasin,
     opérateur mobile). Avant : 12 par heure tous commerces confondus. */
  if (!rate_hit($db, 'join:' . $shop['id'] . ':' . client_ip(), 60, 3600) || !rate_hit($db, 'join:' . client_ip(), 120, 3600)) { db_save($db); return ['err' => 'Trop de demandes, réessayez plus tard.']; }
  $prenom = trim($prenom);
  if ($prenom === '') return ['err' => 'Indiquez votre prénom.'];
  $name = mb_substr(trim($prenom . ' ' . trim($nom)), 0, 50);
  $tel  = mb_substr(trim($tel), 0, 30);
  // ANTI-DOUBLON : si cette personne a déjà une carte ici, on la lui rend (pas de 2e carte)
  $dup = client_find_existing($shop, $name, $tel);
  if ($dup && !same_person($name, (string)($dup['name'] ?? ''))) {
    /* Connaître le numéro de quelqu'un ne suffit pas pour ouvrir SA carte. */
    $err = rate_hit($db, 'joindup:' . client_ip(), 5, 3600)
      ? "Ce numéro a déjà une carte ici. Écrivez le même prénom et le même nom que le jour de l'inscription, ou demandez au commerçant."
      : 'Trop de demandes, réessayez plus tard.';
    db_save($db);
    return ['err' => $err];
  }
  if ($dup) return ['card' => (string)$dup['card'], 'quoi' => 'deja'];
  if (shop_readonly($db, $shop)) return ['err' => "Ce commerce n'accepte pas de nouvelle carte pour le moment."];
  $q = quota_restant($shop, count(real_clients($shop['clients'] ?? [])));
  if ($q !== null && $q <= 0) return ['err' => "Ce commerce ne peut pas créer de nouvelle carte pour le moment. Parlez-en au commerçant."];
  $card = unique_card($db); $bonus = shop_welcome_bonus($shop);
  foreach ($db['shops'] as $i => $sh) if ($sh['id'] === $shop['id']) {
    $nc = [
      'id' => 'F' . rid(6), 'name' => $name, 'tel' => $tel ?: '—',
      'points' => $bonus, 'visits' => 0, 'last' => now(), 'card' => $card, 'push' => [], 'created' => now(),
    ];
    if ($bonus > 0) $nc['welcomeGift'] = $bonus;
    if ($parrain) $nc['refBy'] = $parrain['id'];
    $db['shops'][$i]['clients'][] = $nc;
    if ($bonus > 0) $db['shops'][$i]['events'][] = ['at' => now(), 'type' => 'bienvenue', 'cid' => $nc['id'], 'pts' => $bonus];
    db_save($db);
    return ['card' => $card, 'quoi' => 'bienvenue'];
  }
  return ['err' => 'Commerce introuvable.'];
}
/* ---------- premier mois offert ----------
   Un commerce a MOIS_OFFERT jours gratuits, avec PLAN_FREE_MAX clients au plus.
   Au-delà de 20 clients : abonnement pour en ajouter. À la fin du mois, sans
   abonnement, l'espace est suspendu (lecture seule) jusqu'au paiement.
   Rien n'est jamais effacé.
   - 'offre' = 'mois' : commerce inscrit avec cette règle, fin = trialEnds.
   - sans 'offre' : inscrit avant le 26/12/2026, son mois part de OFFRE_DEPUIS
     (prévenu, jamais coupé du jour au lendemain).
   - 'offertFin' : cadeau (parrainage, code promo) en clients illimités.
   Statut « Actif » posé dans la console = jamais suspendu. */
const MOIS_OFFERT = 30;
const OFFRE_DEPUIS = 1798326000;                    // 27/12/2026 00:00, heure de Paris
function offre_fin(array $s): int {
  $f = (int)($s['trialEnds'] ?? 0);
  if (($s['offre'] ?? '') !== 'mois')
    $f = max($f, max(OFFRE_DEPUIS, (int)($s['createdAt'] ?? 0)) + MOIS_OFFERT * 86400);
  return max($f, (int)($s['offertFin'] ?? 0));
}
function quota_concerne(array $s): bool {
  return ($s['status'] ?? 'trial') === 'trial' && !plan_illimite($s);
}
/* Date de suspension (0 = pas concerné). */
function quota_fin(array $s): int { return quota_concerne($s) ? offre_fin($s) : 0; }
function quota_suspendu(array $s): bool { $f = quota_fin($s); return $f > 0 && now() >= $f; }

/* Alerte d'abonnement (impayé / mois offert terminé / 20 clients / bientôt fini) :
   bandeau dans l'espace commerçant. */
function shop_alert(array $s): string {
  if (($s['status'] ?? 'trial') === 'impaye') return 'impaye';
  $f = quota_fin($s);
  if ($f <= 0) return '';
  if (now() >= $f) return 'quota_off';
  $j = (int)ceil(($f - now()) / 86400);
  if (!essai_actif($s) && (int)($s['nClients'] ?? 0) >= PLAN_FREE_MAX) return 'quota_' . $j;
  return $j <= 7 ? 'trial_' . $j : '';
}
/* Jours restants du mois offert (négatif = terminé depuis N jours). */
function trial_days(array $s): ?int {
  $f = quota_fin($s);
  return $f > 0 ? (int)ceil(($f - now()) / 86400) : null;
}
/* Lecture seule : l'espace reste consultable mais on ne crédite plus de points.
   Formule gratuite : à la fin du mois offert (offre_fin).
   Impayé : après un délai de grâce configurable (0 = jamais, défaut 14 jours). */
function shop_readonly(array $db, array $s): bool {
  if (($s['status'] ?? 'trial') === 'trial') return quota_suspendu($s);
  $st = $s['status'];
  /* Un commerce résilié à la main (console) est TOUJOURS en lecture seule,
     quel que soit le délai de grâce — sinon, avec grace=0 (« Impayé jamais
     suspendu »), un compte « Annulé » continuait d'accepter de nouvelles
     cartes et des points NFC via rejoindre.php / le badge statique. */
  if ($st === 'annule') return true;
  $grace = (int)($db['settings']['grace'] ?? 14);
  if ($grace <= 0) return false;
  if ($st === 'active') return false;
  $fin = (int)($s['impayeDepuis'] ?? 0);
  if ($fin <= 0) return false;
  return now() > $fin + $grace * 86400;
}
function current_shop_id(): ?string {
  fidelo_session();
  return $_SESSION['shop_id'] ?? null;
}
/* ---------- sessions révocables ----------
   Avant : une session ouverte restait valable 30 jours quoi qu'il arrive.
   Changer le mot de passe ou « couper » un appareil n'expulsait PAS celui qui
   était déjà entré. Chaque session retient donc la version (sessV) du commerce
   et l'appareil d'où elle vient : version dépassée ou appareil coupé → dehors. */
function dev_tag(string $dev): string { return $dev === '' ? '' : substr(sha1($dev), 0, 16); }
function shop_session_open(array $shop, string $dev = ''): void {
  fidelo_session();
  session_regenerate_id(true);
  $_SESSION['shop_id'] = $shop['id'];
  $_SESSION['sessV'] = (int)($shop['sessV'] ?? 0);
  $_SESSION['devT'] = dev_tag($dev);
  $_SESSION['csrf'] = tok(24);
  unset($_SESSION['as_admin']);
}
/* Expulse toutes les sessions du commerce (sauf celle en cours si $keepMe). */
function shop_sessions_kill(array &$shop, bool $keepMe = false): void {
  $shop['sessV'] = (int)($shop['sessV'] ?? 0) + 1;
  if ($keepMe) $_SESSION['sessV'] = $shop['sessV'];
}
/* Expulse les sessions ouvertes depuis UN appareil. */
function shop_device_kill(array &$shop, string $dev): void {
  $l = array_filter($shop['devKill'] ?? [], fn($at) => (int)$at > now() - SESSION_TTL);
  $l[dev_tag($dev)] = now();
  $shop['devKill'] = array_slice($l, -60, null, true);
}
/* Le commerce de la session, seulement si cette session est encore valable. */
function session_shop(array $db): ?array {
  $id = current_shop_id();
  $s = $id ? shop_ref($db, $id) : null;
  if (!$s) return null;
  $t = (string)($_SESSION['devT'] ?? '');
  if ((int)($_SESSION['sessV'] ?? 0) !== (int)($s['sessV'] ?? 0) || ($t !== '' && isset($s['devKill'][$t]))) {
    unset($_SESSION['shop_id'], $_SESSION['sessV'], $_SESSION['devT'], $_SESSION['as_admin']);
    return null;
  }
  /* session ouverte avant cette version : on la rattache à son appareil */
  $dev = $_COOKIE['fidelo_dev'] ?? '';
  if (!isset($_SESSION['devT']) && $dev !== '' && !empty($s['devices'][$dev])) $_SESSION['devT'] = dev_tag($dev);
  return $s;
}
/* Session de la console encore valable ? (durée + mot de passe inchangé depuis) */
function admin_ok(array $db): bool {
  fidelo_session();
  return !empty($_SESSION['admin']) && now() - (int)($_SESSION['admin_at'] ?? 0) <= ADMIN_TTL
    && (int)($_SESSION['admin_v'] ?? 0) === (int)($db['settings']['admin']['at'] ?? 0);
}
function require_shop(array $db): array {
  $s = session_shop($db);
  if (!$s) json_out(['ok' => false, 'error' => 'auth'], 401);
  if (($s['status'] ?? '') === 'annule') json_out(['ok' => false, 'error' => 'suspended'], 403);
  return $s;
}

/* Mot de passe correct ? Le calcul est fait même si le compte n'existe pas :
   sinon le temps de réponse révélait quels e-mails ont un compte. */
function shop_pass_ok(array $db, ?array $s, string $pass): bool {
  $h = $s['passHash'] ?? ($db['shops'][0]['passHash'] ?? '');
  return password_verify($pass, (string)$h) && $s !== null;
}

/* Connexion complète (email + mot de passe) → ouvre la session. */
function auth_login(array &$db, string $email, string $pass): array {
  // limite large (plusieurs employés derrière une même connexion) : 30 essais / 15 min / IP
  if (!rate_hit($db, 'login:' . client_ip(), 30, 900)) return ['ok' => false, 'error' => 'ratelimit'];
  /* Un même e-mail peut exister sur plusieurs commerces (doublons créés avant
     le contrôle d'unicité). On choisit celui dont le mot de passe correspond,
     jamais « le premier de la liste » — sinon un ancien doublon capte la
     connexion et la vraie fiche refuse le mot de passe à chaque essai. */
  $tous = shops_by_email($db, $email);
  $s = $tous[0] ?? null; $okPass = false;
  foreach ($tous as $cand) if (!empty($cand['passHash']) && password_verify($pass, $cand['passHash'])) { $s = $cand; $okPass = true; break; }
  /* E-mail inconnu : une vérification « à blanc » pour que le temps de réponse
     ne révèle pas si le compte existe (même coût qu'un commerce au mot de passe
     faux). */
  if (empty($tous)) password_verify($pass, $db['shops'][0]['passHash'] ?? '$2y$10$0000000000000000000000000000000000000000000000000000O');
  /* + 20 essais / 15 min PAR COMPTE, quelle que soit l'adresse IP (un pirate en
     change facilement). L'appareil habituel du commerçant n'est jamais bloqué
     par les essais d'un autre. */
  $connu = $s && device_valid($s, (string)($_COOKIE['fidelo_dev'] ?? ''));
  $kAcc = 'loginacc:' . mb_strtolower(trim($email));
  /* 5 essais ratés / 15 min pour un même compte DEPUIS une même adresse : un
     inconnu est arrêté vite, sans pouvoir bloquer le vrai commerçant (qui se
     connecte d'une autre adresse). Vérifié avant le compteur global du compte,
     pour qu'un attaquant bloqué ne le consomme pas. */
  $kPair = 'loginpair:' . mb_strtolower(trim($email)) . '|' . client_ip();
  if (!$connu && !rate_hit($db, $kPair, 5, 900)) { db_save($db); return ['ok' => false, 'error' => 'ratelimit']; }
  if (!$connu && !rate_hit($db, $kAcc, 20, 900)) { db_save($db); return ['ok' => false, 'error' => 'ratelimit']; }
  if (!$okPass) {
    db_save($db);
    return ['ok' => false, 'error' => 'bad'];
  }
  if (!$connu) { rate_reset($db, $kAcc); rate_reset($db, $kPair); }
  // appareil de confiance (permet le déverrouillage par code ensuite)
  $dev = tok(24);
  $ref = &shop_ref($db, $s['id']);
  $ref['devices'] = $ref['devices'] ?? [];
  /* Même navigateur qui se reconnecte : il remplace son ancienne entrée et garde
     sa clé visage / empreinte, sinon elle était perdue à chaque mot de passe. */
  $avant = (string)($_COOKIE['fidelo_dev'] ?? ''); $cles = [];
  if ($connu) { $cles = $ref['devices'][$avant]['creds'] ?? []; unset($ref['devices'][$avant]); }
  $ref['devices'][$dev] = ['at' => now(), 'ip' => client_ip()] + ($cles ? ['creds' => $cles] : []);
  if (count($ref['devices']) > 12) $ref['devices'] = array_slice($ref['devices'], -12, null, true);
  $ref['lastLogin'] = now();
  shop_session_open($ref, $dev);
  db_save($db);
  setcookie('fidelo_dev', $dev, ['expires' => now() + DEVICE_TTL, 'path' => '/',
    'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
  return ['ok' => true, 'shop' => shop_public($ref)];
}

/* Déverrouillage rapide par code à 4 chiffres — EXIGE un appareil de confiance. */
function device_valid(array $shop, string $dev): bool {
  if ($dev === '' || empty($shop['devices'][$dev])) return false;
  $at = (int)($shop['devices'][$dev]['at'] ?? 0);
  return $at > 0 && (now() - $at) < DEVICE_TTL;
}
function auth_pin(array &$db, string $pin): array {
  $dev = $_COOKIE['fidelo_dev'] ?? '';
  // le code ne fonctionne QUE sur un appareil déjà connecté par mot de passe,
  // et pas indéfiniment (un vieux téléphone perdu ne doit plus ouvrir)
  $shop = null;
  foreach ($db['shops'] as $s) if (device_valid($s, $dev)) { $shop = $s; break; }
  if (!$shop) return ['ok' => false, 'error' => 'nodevice'];
  if (!rate_hit($db, 'pin:' . $dev, 5, 900)) { db_save($db); return ['ok' => false, 'error' => 'locked']; }
  if (!password_verify($pin, $shop['pinHash'] ?? '')) { db_save($db); return ['ok' => false, 'error' => 'bad']; }
  rate_reset($db, 'pin:' . $dev);
  $ref = &shop_ref($db, $shop['id']);
  if ($ref) $ref['devices'][$dev]['at'] = now();      // appareil encore utilisé → prolongé
  shop_session_open($shop, $dev);
  db_save($db);
  return ['ok' => true, 'shop' => shop_public($shop)];
}
function auth_logout(): void {
  fidelo_session();
  $_SESSION = [];
  session_regenerate_id(true);   // session vide et neuve : l'ancien identifiant ne vaut plus rien
}
/* Un appareil de confiance existe-t-il (→ proposer visage/code au lieu du mot de passe) ? */
function device_known(array $db): bool {
  $dev = $_COOKIE['fidelo_dev'] ?? '';
  if (!$dev) return false;
  foreach ($db['shops'] as $s) if (device_valid($s, $dev)) return true;
  return false;
}

/* Vue publique d'un commerce (jamais les hash/tokens). */
/* Menu facultatif (menu.php) : visible chez les clients seulement si le
   commerçant l'a activé ET rempli (photos ou carte écrite). */
function shop_has_menu(array $s): bool {
  $m = $s['menu'] ?? [];
  return !empty($m['on']) && (!empty($m['photos']) || !empty($m['cats']));
}

/* Jeton de compte transmis à Apple lors d'un achat (format UUID exigé) :
   relie l'achat à UN commerce sans exposer son identifiant. */
function apple_account_token(string $shopId): string {
  $h = hash('sha256', 'fidelo-apple:' . $shopId);
  return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-5' . substr($h, 13, 3) . '-a' . substr($h, 17, 3) . '-' . substr($h, 20, 12);
}

function shop_public(array $s): array {
  return [
    'id'      => $s['id'],
    'name'    => $s['name'],
    'type'    => $s['type'] ?? 'Commerce',
    'couleur' => couleur_ok($s['couleur'] ?? ''),
    'city'    => $s['city'] ?? '',
    'email'   => $s['email'],
    'goal'    => $s['goal'] ?? 25,
    'rewards' => array_values($s['rewards'] ?? []),
    'status'  => $s['status'] ?? 'trial',
    'join'    => $s['joinToken'] ?? '',
    'short'   => $s['shortCode'] ?? '',
    'alert'   => shop_alert($s),
    'quotaFin'=> quota_fin($s),
    'trialDays' => trial_days($s),
    'plan'    => plan_of($s),
    'essai'   => essai_actif($s),
    'billing' => in_array($s['billing'] ?? '', ['stripe','gplay','apple'], true) ? $s['billing'] : '',
    'portal'  => !empty($s['stripeCustomer']),
    'gpAcct'  => hash('sha256', 'fidelo-gplay:' . $s['id']),
    'gpProduct' => (string)($s['gplayProduct'] ?? ''),
    'apAcct'  => apple_account_token((string)$s['id']),
    'nfcDayMax' => (int)($s['nfcDayMax'] ?? 1),
    'trialEnds' => offre_fin($s),
    'freeMax' => PLAN_FREE_MAX,
    'parrainCode' => parrain_code($s),
    'filleuls'    => (int)($s['filleuls'] ?? 0),
    'creditMois'  => (int)($s['creditMois'] ?? 0),
    'googleReview' => $s['googleReview'] ?? '',
    'birthdayGift' => ($s['birthdayGift'] ?? true) !== false,
    'owner'        => $s['owner'] ?? '',
    'address'      => $s['address'] ?? '',
    'placeId'      => $s['placeId'] ?? '',
    'hasMenu'      => shop_has_menu($s),
    'proxMsg'      => $s['proxMsg'] ?? '',
    'welcomeBonus' => shop_welcome_bonus($s),
    'refBonus'     => shop_ref_bonus($s),
    'wbOn'         => ($s['wbOn'] ?? true) !== false,
    'wbDays'       => (int)($s['wbDays'] ?? 30),
    'wbGift'       => max(0, min(3, (int)($s['wbGift'] ?? 1))),
    'wbMsg'        => (string)($s['wbMsg'] ?? ''),
    'repOn'        => ($s['repOn'] ?? true) !== false,
    'kit'          => kit_public($s),
  ];
}

/* Kit comptoir (1 badge NFC + 1 carte de comptoir NFC) : dernière commande non
   annulée, vue commerçant (cf. kit.php). null = jamais commandé. */
function kit_public(array $s): ?array {
  $l = $s['kits'] ?? [];
  for ($i = count($l) - 1; $i >= 0; $i--) {
    $k = $l[$i];
    if (($k['st'] ?? '') === 'annule') continue;
    return ['id'=>$k['id'] ?? '', 'st'=>$k['st'] ?? 'paye', 'dl'=>$k['dl'] ?? 'livraison',
      'at'=>(int)($k['at'] ?? 0), 'track'=>(string)($k['track'] ?? '')];
  }
  return null;
}

/* Cadeau de bienvenue : points offerts au client qui crée sa carte lui-même
   (QR/NFC « Rejoindre »). 0 = désactivé. Réglable par le commerçant (0-3). */
function shop_welcome_bonus(array $s): int { return max(0, min(3, (int)($s['welcomeBonus'] ?? 0))); }
/* Parrainage client : points offerts AU PARRAIN ET AU FILLEUL au 1er passage
   du filleul. 0 = désactivé. Activé par défaut (1 point chacun). */
function shop_ref_bonus(array $s): int { return max(0, min(3, (int)($s['refBonus'] ?? 1))); }
/* Plafond anti-abus : filleuls récompensés par parrain et par mois. */
const REF_MAX_MOIS = 10;

/* Fiche Google du commerce (choisie dans la recherche Google Places, voir
   lieu.php) → champs stockés sur le commerce. Le lien d'avis est construit
   depuis le placeId officiel : il ouvre directement la fenêtre « Écrire un
   avis » de la bonne fiche, sans que le commerçant ait à le chercher. */
function place_fields(array $p): array {
  $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($p['id'] ?? ''));
  if ($id === '') return [];
  return [
    'placeId'      => $id,
    'address'      => mb_substr(trim((string)($p['address'] ?? '')), 0, 200),
    'lat'          => round((float)($p['lat'] ?? 0), 6),
    'lng'          => round((float)($p['lng'] ?? 0), 6),
    'googleReview' => 'https://search.google.com/local/writereview?placeid=' . $id,
  ];
}

/* Code de parrainage d'un client (créé à la demande, jamais son id interne). */
function client_ref_code(array &$c): string {
  if (empty($c['rc'])) $c['rc'] = rid(7);
  return $c['rc'];
}

/* 1er passage d'un client parrainé : le parrain ET le filleul gagnent
   refBonus point(s), une seule fois par filleul, plafonné par parrain/mois.
   À appeler juste APRÈS l'incrément de points/visites (visits passe à 1).
   $shop = tableau du commerce (avec clients/events) passé par référence.
   Retourne la carte du parrain récompensé (pour la synchro Wallet) ou null. */
function client_first_visit_rewards(array &$shop, int $ci): ?string {
  $bonus = shop_ref_bonus($shop);
  $f = &$shop['clients'][$ci];
  if ($bonus <= 0 || (int)($f['visits'] ?? 0) !== 1 || empty($f['refBy']) || !empty($f['refPaid'])) return null;
  $f['refPaid'] = true;   // une seule tentative, même si le parrain a disparu
  foreach ($shop['clients'] as $pi => $pc) {
    if (($pc['id'] ?? '') !== $f['refBy'] || !empty($pc['corbeille'])) continue;
    $p = &$shop['clients'][$pi];
    $mois = date('Y-m');
    if (($p['refMois'] ?? '') !== $mois) { $p['refMois'] = $mois; $p['refN'] = 0; }
    if ((int)$p['refN'] >= REF_MAX_MOIS) return null;
    $p['refN'] = (int)$p['refN'] + 1;
    $p['points'] = (int)$p['points'] + $bonus;
    $f['points'] = (int)$f['points'] + $bonus;
    $prenom = explode(' ', trim((string)$f['name']))[0] ?: 'Votre ami';
    $p['msg'] = ['title' => '🎉 Merci pour le parrainage !',
                 'body'  => $prenom . ' est venu grâce à vous : +' . $bonus . ' point' . ($bonus > 1 ? 's' : '') . ' sur votre carte.',
                 'at'    => now()];
    $shop['events'][] = ['at' => now(), 'type' => 'parrain', 'cid' => $p['id'], 'from' => $f['id'], 'pts' => $bonus];
    return (string)($p['card'] ?? '');
  }
  return null;
}

/* Création d'un commerce (inscription). */
function shop_create(array &$db, array $in): array {
  $name = mb_substr(trim($in['name'] ?? ''), 0, 60);
  $email = mb_strtolower(trim($in['email'] ?? ''));
  $pass = (string)($in['pass'] ?? '');
  $pin  = (string)($in['pin'] ?? '');
  if ($name === '') return ['ok' => false, 'error' => 'name'];
  if (!email_ok($email)) return ['ok' => false, 'error' => 'email'];
  if (pass_weak($pass)) return ['ok' => false, 'error' => 'pass'];
  if (!preg_match('/^\d{4}$/', $pin)) return ['ok' => false, 'error' => 'pin'];
  if (pin_weak($pin)) return ['ok' => false, 'error' => 'weak'];
  if (shop_by_email($db, $email)) return ['ok' => false, 'error' => 'exists'];
  $id = 'S' . rid(8);
  $db['shops'][] = [
    'id'       => $id,
    'name'     => $name,
    'type'     => in_array($in['type'] ?? '', SHOP_TYPES, true) ? $in['type'] : 'Commerce',
    'city'     => mb_substr(trim($in['city'] ?? ''), 0, 60),
    'owner'    => mb_substr(trim($in['owner'] ?? ''), 0, 60),
    'email'    => $email,
    'couleur'  => couleur_ok($in['couleur'] ?? ''),
    'passHash' => password_hash($pass, PASSWORD_DEFAULT),
    'pinHash'  => password_hash($pin, PASSWORD_DEFAULT),
    'devices'  => [],
    'joinToken'=> tok(10),
    'shortCode'=> unique_short($db),
    'goal'     => 25,
    'rewards'  => $in['rewards'] ?? [
      ['pts' => 3,  't' => 'Boisson offerte',      'd' => ''],
      ['pts' => 6,  't' => 'Dessert maison',       'd' => ''],
      ['pts' => 10, 't' => '−15 % sur l\'addition','d' => ''],
      ['pts' => 20, 't' => 'Menu offert · VIP',    'd' => ''],
    ],
    'nClients' => 0,
    'status'   => 'trial',
    'plan'     => 'decouverte',
    'offre'    => 'mois',
    'trialEnds'=> now() + MOIS_OFFERT * 86400,
    'createdAt'=> now(),
  ] + (is_array($in['place'] ?? null) ? place_fields($in['place']) : []);
  shard_write($id, [], []);
  db_save($db);
  return ['ok' => true, 'id' => $id];
}

/* ---------- clients (cloisonnés au commerce en session) ---------- */
function &client_ref(array &$shop, string $cid) {
  foreach (($shop['clients'] ?? []) as $i => $c) if ($c['id'] === $cid) return $shop['clients'][$i];
  $null = null; return $null;
}
/* Retrouve une carte SANS parcourir toute la base : l'index dit à quel
   commerce elle appartient, on ne charge que celui-là. */
function client_by_card(array &$db, string $token): array {
  if ($token === '') return [];
  $m = cards_load();
  $sid = $m[$token] ?? null;
  if ($sid === null) return [];
  if (!shop_hydrate($db, $sid)) return [];
  foreach ($db['shops'] as $s) {
    if ($s['id'] !== $sid) continue;
    foreach ($s['clients'] as $c)
      if (($c['card'] ?? '') === $token || in_array($token, $c['alias'] ?? [], true))
        return ['shop' => $s, 'client' => $c];
  }
  return [];
}
/* ---------- cartes gardées par le téléphone du client ----------
   Un client a une carte dans PLUSIEURS commerces. Le cookie fidelo_card les
   garde toutes, la plus récente d'abord, séparées par « . » (une valeur sans
   point = ancien cookie, une seule carte). Avant le 31/12/2026 il n'en gardait
   qu'une : ouvrir la carte B faisait oublier la carte A, et le badge NFC du
   commerce A renvoyait un client inscrit vers le formulaire d'inscription. */
const COOKIE_CARTES_MAX = 20;
function cookie_cards(): array {
  $v = $_COOKIE['fidelo_card'] ?? '';
  if (!is_string($v)) return [];
  $l = preg_grep('/^[A-Za-z0-9_-]{4,64}$/', explode('.', substr($v, 0, 2000))) ?: [];
  return array_slice(array_values(array_unique($l)), 0, COOKIE_CARTES_MAX);
}
/* La carte de ce téléphone dans CE commerce ('' si aucune). */
function cookie_card_for(string $shopId): string {
  if (!($l = cookie_cards())) return '';
  $m = cards_load();
  foreach ($l as $c) if (($m[$c] ?? null) === $shopId) return $c;
  return '';
}
/* Met cette carte en tête ; une ancienne carte du même commerce est remplacée. */
function cookie_card_set(string $card): void {
  $m = cards_load(); $sid = $m[$card] ?? null;
  $l = [$card];
  foreach (cookie_cards() as $c) if ($c !== $card && isset($m[$c]) && $m[$c] !== $sid) $l[] = $c;
  $v = implode('.', array_slice($l, 0, COOKIE_CARTES_MAX));
  setcookie('fidelo_card', $v, ['expires' => now() + 60*60*24*365, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
  $_COOKIE['fidelo_card'] = $v;
}
/* Cette fiche porte-t-elle cette carte (l'actuelle ou une ancienne, gardée en
   alias après une fusion de doublons) ? */
function client_has_card(array $c, string $card): bool {
  return $card !== '' && (($c['card'] ?? '') === $card || in_array($card, $c['alias'] ?? [], true));
}
/* Une carte est-elle déjà utilisée ? (index seul, aucun fichier commerce lu) */
function card_taken(string $token): bool { $m = cards_load(); return isset($m[$token]); }
function next_reward(array $rewards, int $p): ?array {
  $sorted = $rewards; usort($sorted, fn($a,$b)=>$a['pts']-$b['pts']);
  foreach ($sorted as $r) if ($r['pts'] > $p) return $r;
  return null;
}
function claimable(array $rewards, int $p): ?array {
  $sorted = $rewards; usort($sorted, fn($a,$b)=>$b['pts']-$a['pts']);
  foreach ($sorted as $r) if ($r['pts'] <= $p) return $r;
  return null;
}

/* ---------- base neuve ----------
   ⚠️ AUCUN commerce de démonstration : des comptes livrés avec un mot de
   passe connu (« demo1234 ») seraient une porte ouverte en production.
   Le propriétaire crée ses commerces depuis la console. */
function db_seed(): array {
  return [
    'shops' => [],
    'settings' => ['vapidPub'=>'','vapidPriv'=>'','adminEmail'=>'',
                   'price'=>TARIFS['mensuel'],'promos'=>promos_defaut()],
    '_rl' => [],
  ];
}

/* ------------------------------------------------------------------
   Clés VAPID (notifications push gratuites).
   Générées AUTOMATIQUEMENT au premier besoin : le commerçant n'a rien
   à activer, et l'envoi groupé ne peut plus échouer faute de clés.
   ------------------------------------------------------------------ */
function vapid_ensure(array &$db): string {
  if (!empty($db['settings']['vapidPem']) && !empty($db['settings']['vapidPub'])) return $db['settings']['vapidPub'];
  if (!function_exists('openssl_pkey_new')) return '';
  $res = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
  if (!$res) return '';
  openssl_pkey_export($res, $pem);
  $d = openssl_pkey_get_details($res);
  if (empty($d['ec']['x'])) return '';
  $b = fn(string $x): string => rtrim(strtr(base64_encode($x), '+/', '-_'), '=');
  $db['settings']['vapidPub']  = $b("\x04" . $d['ec']['x'] . $d['ec']['y']);
  $db['settings']['vapidPriv'] = $b($d['ec']['d']);
  $db['settings']['vapidPem']  = $pem;
  db_save($db);
  return $db['settings']['vapidPub'];
}

/* Segment RFM simplifié d'un client (aligné sur l'action stats de api.php). */
function client_segment(array $c, int $t): string {
  if (($t - (int)($c['last'] ?? 0)) > 14 * 86400) return 'endormis';
  $p = (int)($c['points'] ?? 0);
  if ($p >= 20) return 'champions';
  if ($p >= 10) return 'fideles';
  return 'nouveaux';
}

/* Dernier message du commerce affiché sur la carte du client.
   $targetIds = null → tous les clients ; sinon uniquement les id listés. */
function shop_broadcast_set(array &$ref, string $title, string $body, ?array $targetIds = null): int {
  $n = 0;
  foreach ($ref['clients'] as $i => $c) {
    if ($targetIds !== null && !in_array($c['id'], $targetIds, true)) continue;
    $ref['clients'][$i]['msg'] = ['title' => $title, 'body' => $body, 'at' => now()];
    if (function_exists('aw_sync_later')) aw_sync_later((string)$ref['id'], (string)($c['card'] ?? ''));
    $n++;
  }
  return $n;
}

/* Annonce du propriétaire de la plateforme à TOUS les commerçants (20
   dernières, globales — pas propres à un commerce). */
function admin_announce(array &$db, string $title, string $body): void {
  $db['settings']['announcements'] = $db['settings']['announcements'] ?? [];
  array_unshift($db['settings']['announcements'], ['title' => $title, 'body' => $body, 'at' => now()]);
  $db['settings']['announcements'] = array_slice($db['settings']['announcements'], 0, 20);
}

/* Historique des messages groupés envoyés par le commerce (30 derniers). */
function shop_broadcast_log(array &$ref, string $title, string $body, string $segment, int $clients, int $sent): void {
  $ref['broadcasts'] = $ref['broadcasts'] ?? [];
  array_unshift($ref['broadcasts'], [
    'title' => $title, 'body' => $body, 'segment' => $segment,
    'clients' => $clients, 'sent' => $sent, 'at' => now(),
  ]);
  $ref['broadcasts'] = array_slice($ref['broadcasts'], 0, 30);
}

/* Valide une date de naissance envoyée par un <input type="date"> (YYYY-MM-DD)
   et ne renvoie QUE le mois-jour (MM-DD) : aucune année n'est jamais stockée. */
function bday_norm(string $in): ?string {
  $in = trim($in);
  if ($in === '') return '';   // effacement volontaire du champ
  if (!preg_match('/^\d{4}-(\d{2})-(\d{2})$/', $in, $m)) return null;
  [, $mo, $da] = $m;
  if (!checkdate((int)$mo, (int)$da, 2000)) return null;
  return $mo . '-' . $da;
}

/* Cadeau anniversaire : 1 point + message automatique le jour J, une seule
   fois par an et par client. Désactivable par commerce (birthdayGift=false).
   Aucune année de naissance n'est jamais stockée (MM-DD uniquement). */
function bday_gifts_process(array &$ref, int $t): int {
  if (($ref['birthdayGift'] ?? true) === false) return 0;
  $mmdd = date('m-d', $t); $year = (int)date('Y', $t);
  $n = 0;
  foreach ($ref['clients'] as $i => $c) {
    if (empty($c['bday']) || $c['bday'] !== $mmdd) continue;
    if ((int)($c['bdayLastYear'] ?? 0) === $year) continue;
    $ref['clients'][$i]['points'] = (int)($c['points'] ?? 0) + 1;
    $ref['clients'][$i]['bdayLastYear'] = $year;
    $ref['clients'][$i]['msg'] = ['title' => 'Joyeux anniversaire 🎂',
      'body' => 'Un point cadeau de la part de ' . ($ref['name'] ?? 'votre commerce') . ' !', 'at' => $t];
    $ref['events'][] = ['at' => $t, 'type' => 'bday', 'cid' => $c['id']];
    if (function_exists('gw_sync_later')) gw_sync_later((string)$ref['id'], (string)($c['card'] ?? ''));
    $n++;
  }
  return $n;
}

/* ---------- palette du commerce ---------- */
/* Couleurs proposées au commerçant : clé => [nom, foncé, clair]. Le même choix
   sert à la carte web, au logo automatique et à Google Wallet.
   ⚠️ Mêmes valeurs dans essai.js (aperçu de la page d'accueil). */
const CARTE_COULEURS = [
  'vert'     => ['Vert',     '#0B4A2A', '#1E9E57'],
  'nuit'     => ['Nuit',     '#12161D', '#4A5568'],
  'ocean'    => ['Océan',    '#0B2F52', '#2F7FC1'],
  'violet'   => ['Violet',   '#35205E', '#8456D6'],
  'rose'     => ['Rose',     '#6B1D4A', '#CF4F88'],
  'bordeaux' => ['Bordeaux', '#561426', '#B23A55'],
  'orange'   => ['Orange',   '#7A3208', '#D9742A'],
  'cafe'     => ['Café',     '#4A2E1A', '#A8763F'],
];
function couleur_ok($c): string { return is_string($c) && isset(CARTE_COULEURS[$c]) ? $c : ''; }
function brand_colors(array $shop): array {
  if (($c = couleur_ok($shop['couleur'] ?? '')) !== '') return [CARTE_COULEURS[$c][1], CARTE_COULEURS[$c][2]];
  $byType = [
    'Café'        => ['#5B3A1E', '#A8763F'],
    'Restaurant'  => ['#7A2E2E', '#C06A4A'],
    'Boulangerie' => ['#8A5A12', '#D9A441'],
    'Boucherie'   => ['#5E1220', '#C2474C'],
    'Salon'       => ['#3B2A55', '#8A6FB0'],
    'Commerce'    => ['#123B4A', '#3E8FA3'],
  ];
  $t = $shop['type'] ?? '';
  if (isset($byType[$t])) return $byType[$t];
  $pal = [['#0A2E38', '#2B7A8C'], ['#1E3A5F', '#4E7FB8'], ['#2F4F3E', '#5E9B76'],
          ['#4A2D45', '#9A6A90'], ['#5A3A22', '#B07A4A']];
  return $pal[hexdec(substr(md5($shop['id']), 0, 2)) % count($pal)];
}
function rgb(string $hex): array {
  return [hexdec(substr($hex,1,2)), hexdec(substr($hex,3,2)), hexdec(substr($hex,5,2))];
}
/* initiales : « Pâtisserie Signature » → « PS » */
function monogram(string $name): string {
  $w = preg_split('/[\s\-\']+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
  $out = '';
  foreach ($w as $x) {
    $x = preg_replace('/^[^\p{L}\p{N}]+/u', '', $x) ?? $x;   // « "Léa" » → L
    if (mb_strlen($x) < 2) continue;
    $out .= mb_strtoupper(mb_substr($x, 0, 1));
    if (mb_strlen($out) >= 2) break;
  }
  return $out !== '' ? $out : mb_strtoupper(mb_substr($name, 0, 2));
}

/* ==================================================================
   FORMULES, CODES PROMO ET PARRAINAGE
   ------------------------------------------------------------------
   decouverte : premier mois offert, 20 clients au plus ; ensuite abonnement
                obligatoire, sinon suspension (voir offre_fin)
   mensuel / annuel / avie : tout illimité
   Un commerce suspendu ne perd JAMAIS ses clients ni leurs points.
   ================================================================== */
/* ---------------- éditeur du service (pages légales) ----------------
   Source unique : mentions légales, politique de confidentialité, factures. */
define('EDITEUR', [
  'marque'    => 'Fidelo',
  'societe'   => 'AK DEV',
  'dirigeant' => 'Hammou-Boutrig Abdelkader',
  'forme'     => 'Entreprise individuelle',
  'adresse'   => '4 avenue du Maréchal de Lattre de Tassigny',
  'cp_ville'  => '94000 Créteil, France',
  'siret'     => '991 470 212 00010',
  'tva'       => 'TVA non applicable, art. 293 B du CGI',
  'email'     => 'contact@fidelo.site',
  'inbox'     => 'kaderhb33@gmail.com',                 // où arrivent réellement les messages du formulaire
  'tel'       => '+33 7 45 92 95 20',
  'tel_raw'   => '33745929520',
  'maps'      => 'https://maps.app.goo.gl/e4fkWmbeKHQstK9a8',
  'site'      => 'https://fidelo.site',
  'hebergeur' => 'Namecheap, Inc. — 4600 East Washington Street, Suite 305, Phoenix, AZ 85034, États-Unis — namecheap.com',
  'maj'       => '17 septembre 2026',
]);

define('PLAN_FREE_MAX', 20);          // clients au plus pendant le mois offert
define('TARIFS', ['mensuel' => 29, 'annuel' => 250, 'avie' => 525, 'domaine' => 50]);

function plan_of(array $s): string {
  $p = $s['plan'] ?? '';
  if (in_array($p, ['mensuel','annuel','avie'], true)) return $p;
  return 'decouverte';
}
function plan_illimite(array $s): bool { return plan_of($s) !== 'decouverte'; }
/* Clients illimités offerts en ce moment ? (parrainage, code promo ; ou essai
   de 10 jours promis à un commerce inscrit avant le mois offert) */
function essai_actif(array $s): bool {
  $f = max((int)($s['offertFin'] ?? 0), ($s['offre'] ?? '') === 'mois' ? 0 : (int)($s['trialEnds'] ?? 0));
  return plan_of($s) === 'decouverte' && $f > now();
}
/* Combien de clients ce commerce peut-il encore inscrire ? null = illimité */
function quota_restant(array $s, int $nClients): ?int {
  if (plan_illimite($s) || essai_actif($s)) return null;
  return max(0, PLAN_FREE_MAX - $nClients);
}

/* Cadeau en clients illimités, à la suite d'un cadeau déjà en cours. Le mois
   offert (20 clients) recule d'autant : le cadeau s'ajoute, il ne le remplace pas. */
function offrir_jours(array &$s, int $j): void {
  $fin = offre_fin($s);
  $deja = max((int)($s['offertFin'] ?? 0), ($s['offre'] ?? '') === 'mois' ? 0 : (int)($s['trialEnds'] ?? 0));
  $s['offertFin'] = max(now(), $deja) + $j * 86400;
  $s['trialEnds'] = max(now(), $fin) + $j * 86400; $s['offre'] = 'mois';
}

/* ---------------- codes promo ---------------- */
function promo_norm(string $c): string { return strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $c)); }

/* Retourne le code s'il est utilisable, sinon un motif de refus. */
function promo_check(array $db, string $code): array {
  $code = promo_norm($code);
  if ($code === '') return ['ok' => false, 'error' => 'vide'];
  $p = $db['settings']['promos'][$code] ?? null;
  if (!$p) return ['ok' => false, 'error' => 'inconnu'];
  if (empty($p['actif'])) return ['ok' => false, 'error' => 'inactif'];
  if (!empty($p['jusqu']) && (int)$p['jusqu'] < now()) return ['ok' => false, 'error' => 'expire'];
  if (!empty($p['max']) && (int)($p['utilise'] ?? 0) >= (int)$p['max'])
    return ['ok' => false, 'error' => 'epuise'];
  return ['ok' => true, 'code' => $code, 'promo' => $p,
          'restant' => !empty($p['max']) ? (int)$p['max'] - (int)($p['utilise'] ?? 0) : null];
}

/* Applique un code à un commerce (à l'inscription). */
function promo_apply(array &$db, string $shopId, string $code): array {
  $v = promo_check($db, $code);
  if (!$v['ok']) return $v;
  $ref = &shop_ref($db, $shopId);
  if (!$ref) return ['ok' => false, 'error' => 'commerce'];
  $p = $v['promo'];
  switch ($p['type']) {
    case 'jours':                                  // jours complets offerts, puis le mois offert
      offrir_jours($ref, (int)$p['valeur']);
      break;
    case 'remise':                                 // réduction sur le 1er paiement
    case 'avie':                                   // tarif de lancement à vie
      break;                                       // appliqué au paiement
  }
  $ref['promo'] = ['code' => $v['code'], 'at' => now(), 'type' => $p['type'], 'valeur' => $p['valeur'] ?? 0];
  $db['settings']['promos'][$v['code']]['utilise'] = (int)($p['utilise'] ?? 0) + 1;
  return ['ok' => true, 'code' => $v['code'], 'label' => $p['label'] ?? ''];
}

/* ---------------- parrainage ---------------- */
function parrain_code(array $s): string { return 'FID-' . strtoupper($s['shortCode'] ?? substr($s['id'], 1, 4)); }
function shop_by_parrain(array $db, string $code): ?array {
  $code = promo_norm($code);
  foreach ($db['shops'] as $s) if (parrain_code($s) === $code) return $s;
  return null;
}
/* Enregistre le lien parrain → filleul et crédite les deux de 2 mois. */
function parrain_link(array &$db, string $filleulId, string $code): bool {
  $par = shop_by_parrain($db, $code);
  if (!$par || $par['id'] === $filleulId) return false;
  $f = &shop_ref($db, $filleulId);
  if (!$f || !empty($f['parrain'])) return false;
  $f['parrain'] = $par['id'];
  offrir_jours($f, 60);                                                     // 2 mois au filleul
  $p = &shop_ref($db, $par['id']);
  if ($p) {
    $p['filleuls'] = (int)($p['filleuls'] ?? 0) + 1;
    $p['creditMois'] = (int)($p['creditMois'] ?? 0) + 2;                    // 2 mois au parrain
    $p['creditHisto'] = $p['creditHisto'] ?? [];
    $p['creditHisto'][] = ['at' => now(), 'shop' => $f['name'], 'mois' => 2];
    if (count($p['creditHisto']) > 50) $p['creditHisto'] = array_slice($p['creditHisto'], -50);
  }
  return true;
}

/* Codes fournis à l'installation (modifiables depuis la console). */
function promos_defaut(): array {
  return [
    'LANCEMENT15' => ['type'=>'avie','valeur'=>525,'label'=>"À vie + site web à 525 € au lieu de 890 €",
                      'max'=>15,'utilise'=>0,'actif'=>true,'jusqu'=>0],
    'PARRAIN'     => ['type'=>'jours','valeur'=>60,'label'=>"2 mois de Fidelo complet offerts",
                      'max'=>0,'utilise'=>0,'actif'=>true,'jusqu'=>0],
    'QUARTIER'    => ['type'=>'jours','valeur'=>30,'label'=>"1 mois complet offert en plus",
                      'max'=>0,'utilise'=>0,'actif'=>true,'jusqu'=>0],
  ];
}
