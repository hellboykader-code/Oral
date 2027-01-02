<?php
/* ==================================================================
   Fidelo — réponses de l'App Clip iPhone et de l'espace client de
   l'application. Une puce ou un QR de comptoir ouvre la petite carte
   du système, puis l'écran natif interroge ce fichier.

   POST clip.php  a=ouvrir  u=<adresse lue>  cartes=<carte.carte…>
                  a=rejoindre s=<joinToken> prenom nom tel [par] [tap]
                  a=carte   c=<carte>
                  a=avis    s=<joinToken>   (nouveau client parti sur Google : compteur)
                  a=cartes  cartes=<carte.carte…>

   Aucune règle ici : tout passe par badge_visite() (badge.php) et
   client_inscrire() (lib.php), comme le site. Pas de cookie : le
   téléphone envoie les cartes qu'il possède (celles de son Wallet et
   celles gardées par l'écran), et la carte elle-même est le secret,
   comme dans carte.php?c=.
   ================================================================== */
require __DIR__ . '/lib.php'; require __DIR__ . '/gwallet.php'; require __DIR__ . '/badge.php';
if (!function_exists('aw_live')) require_once __DIR__ . '/applewallet.php';

/* L'association entre fidelo.site et l'application (Apple la lit avant d'ouvrir la
   carte) : « appclips » sans l'application, « applinks » quand elle est installée —
   sans ce dernier, la puce ouvrait Safari. carte.php reste une page du site. Le numéro d'équipe vient des réglages Wallet : jamais dans le dépôt. */
function clip_association(array $db): bool {
  $team = (string)(aw_conf($db)['team'] ?? '');
  if (!preg_match('/^[A-Z0-9]{10}$/', $team)) return false;
  $dir = __DIR__ . '/.well-known'; $f = $dir . '/apple-app-site-association';
  $j = json_encode(['applinks' => ['details' => [['appIDs' => [$team . '.site.fidelo.merchant'],
      'components' => [['/' => '/badge.php'], ['/' => '/rejoindre.php'], ['/' => '/j/*']]]]],
    'appclips' => ['apps' => [$team . '.site.fidelo.merchant.Clip']]], JSON_UNESCAPED_SLASHES);
  if (@file_get_contents($f) === $j) return true;
  if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
  /* Fichier sans extension : sans cette ligne, le serveur l'envoie sans type. */
  if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "<Files \"apple-app-site-association\">\n  ForceType application/json\n</Files>\n");
  return @file_put_contents($f . '.tmp', $j) === strlen($j) && @rename($f . '.tmp', $f);
}

/* Ce que l'écran affiche du commerce : rien de plus que la page d'inscription. */
function clip_shop(array $s): array {
  $b = aw_base(); [$c1, $c2] = brand_colors($s); $v = (int)($s['brandAt'] ?? 1); $id = rawurlencode($s['id']);
  $rw = array_values($s['rewards'] ?? []); usort($rw, fn($a, $b) => $a['pts'] - $b['pts']);
  /* Sans le nom du commerce (le bandeau Google Wallet l'a dans l'image : l'iPhone le coupait). */
  $photo = is_file(aw_photo((string)$s['id'])) ? "$b/brand.php?s=$id&t=photo&v=$v" : "$b/media/wallet-" . (AW_METIERS[$s['type'] ?? ''] ?? 'commerce') . '.jpg';
  return ['id' => $s['id'], 'nom' => (string)$s['name'], 'type' => (string)($s['type'] ?? 'Commerce'),
    'logo' => "$b/brand.php?s=$id&t=logo&v=$v", 'photo' => $photo, 'c1' => $c1, 'c2' => $c2,
    'cadeaux' => array_map(fn($r) => ['pts' => (int)$r['pts'], 't' => (string)$r['t']], $rw),
    'bonus' => shop_welcome_bonus($s), 's' => (string)($s['joinToken'] ?? ''),
    'menu' => shop_has_menu($s) ? "$b/menu.php?s=$id" : '',
    'avis' => web_url_ok((string)($s['googleReview'] ?? '')) ? (string)$s['googleReview'] : ''];
}
function clip_carte(array &$db, string $card): ?array {
  $f = client_by_card($db, $card);
  if (!$f || !empty($f['client']['blank'])) return null;
  $c = $f['client']; $pts = (int)$c['points'];
  return ['shop' => clip_shop($f['shop']),
    'client' => ['nom' => (string)$c['name'], 'points' => $pts, 'visites' => (int)$c['visits'], 'carte' => $card, 'qr' => 'FIDELO:' . $card,
      'message' => (string)($c['msg']['body'] ?? '')],
    'wallet' => aw_live($db) ? aw_base() . '/applewallet.php?c=' . rawurlencode($card) : ''];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  header('Cache-Control: no-store, private');
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
  $txt = fn(string $k, int $n = 200): string => is_string($_POST[$k] ?? null) ? substr($_POST[$k], 0, $n) : '';
  $db = db_load();
  clip_association($db);        // ne réécrit le fichier que s'il a changé

  /* Les cartes de ce téléphone : même liste, mêmes limites que le cookie du site. */
  $_COOKIE['fidelo_card'] = $txt('cartes', 2000);
  $info = fn(string $titre, string $texte): never => json_out(['ok' => true, 'etat' => 'info', 'titre' => $titre, 'note' => $texte]);
  $rend = function (string $card, string $note = '', bool $point = false, string $accueil = '') use (&$db, $info): never {
    $db = db_load();                          // le point vient d'être écrit
    $v = clip_carte($db, $card);
    if (!$v) $info('Carte introuvable', 'Demandez au commerçant de vous montrer son QR code.');
    json_out(['ok' => true, 'etat' => 'carte', 'note' => $note, 'point' => $point, 'accueil' => $accueil] + $v);
  };
  $forme = function (string $shopId, string $tap = '') use (&$db, $info): never {
    $s = shop_ref($db, $shopId);
    if (!$s) $info('Lien invalide', 'Demandez au commerçant de vous montrer son QR code.');
    json_out(['ok' => true, 'etat' => 'inscription', 'note' => '', 'tap' => $tap, 'shop' => clip_shop($s)]);
  };
  $visite = function (array $g, string $q, callable $carteDe, string $accueil = '') use (&$db, $info, $rend, $forme): never {
    $v = badge_visite($db, $g, $q, $carteDe);
    if ($v['t'] === 'inscription') $forme($v['shopId'], $v['tap']);
    if ($v['t'] === 'carte') $rend($v['card'], nfc_texte($v['r']), $v['r'] === 'ok', $accueil);
    $info($v['titre'], $v['texte']);
  };

  switch ($txt('a')) {
    case 'ouvrir':
      $u = parse_url($txt('u', 1000)) ?: [];
      $q = (string)($u['query'] ?? ''); parse_str($q, $g);
      $fichier = basename((string)($u['path'] ?? ''));
      if ($fichier === 'badge.php') $visite($g, $q, 'cookie_card_for');
      if ($fichier === 'carte.php' && is_string($g['c'] ?? null)) $rend(preg_replace('/[^A-Za-z0-9_-]/', '', $g['c']));
      $s = null;
      if ($fichier === 'rejoindre.php' && is_string($g['s'] ?? null)) $s = shop_by_join($db, $g['s']);
      elseif (preg_match('#/j/([A-Za-z0-9]{3,8})/?$#', (string)($u['path'] ?? ''), $m)) $s = shop_by_short($db, $m[1]);
      if (!$s) $info('Lien invalide', 'Demandez au commerçant de vous montrer son QR code.');
      if (($c = cookie_card_for($s['id'])) !== '') $rend($c);
      $forme($s['id']);

    case 'rejoindre':
      $s = shop_by_join($db, $txt('s'));
      if (!$s) json_out(['ok' => false, 'message' => 'Lien invalide. Demandez au commerçant de vous montrer son QR code.'], 404);
      $LOCK = db_lock($s['id']); shop_hydrate($db, $s['id']); $s = shop_ref($db, $s['id']);
      $par = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($txt('par'))), 0, 12);
      $r = client_inscrire($db, $s, $txt('prenom'), $txt('nom'), $txt('tel'), client_parrain($s, $par));
      if ($LOCK) flock($LOCK, LOCK_UN);
      if (isset($r['err'])) json_out(['ok' => false, 'message' => $r['err']]);
      /* La lecture de la puce gardée pendant l'inscription donne le premier point. */
      if ($t = tap_lire($txt('tap'))) $visite($t, 'b=' . $t['b'] . ($t['p'] !== '' ? '&p=' . $t['p'] : '') . '&m=' . $t['m'], fn($id) => $r['card'], $r['quoi']);
      $rend($r['card'], '', false, $r['quoi']);

    case 'carte': $rend(preg_replace('/[^A-Za-z0-9_-]/', '', $txt('c')));

    /* Avis ouvert avant d'avoir une carte : même compteur que carte.php, sans client.
       Quelques-uns par jour et par réseau : le Wi-Fi du commerce est partagé. */
    case 'avis':
      $s = shop_by_join($db, $txt('s'));
      if (!$s) json_out(['ok' => false, 'error' => 'notfound'], 404);
      $LOCK = db_lock($s['id']); shop_hydrate($db, $s['id']);
      if (rate_hit($db, 'avisn:' . $s['id'] . ':' . client_ip(), 5, 86400))
        foreach ($db['shops'] as $i => $x) if ($x['id'] === $s['id']) $db['shops'][$i]['events'][] = ['at' => now(), 'type' => 'avis'];
      db_save($db);
      if ($LOCK) flock($LOCK, LOCK_UN);
      json_out(['ok' => true]);

    case 'cartes':
      $l = []; foreach (cookie_cards() as $c) if ($v = clip_carte($db, $c)) $l[] = $v;
      json_out(['ok' => true, 'cartes' => $l]);
  }
  json_out(['ok' => false, 'error' => 'unknown'], 400);
}
