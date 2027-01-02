<?php
/* ==================================================================
   Fidelo — Menu du commerce (FACULTATIF, décidé par le commerçant).
   Deux façons de le remplir, au choix (ou les deux) :
     - photos du menu papier (6 max, ré-encodées en JPEG côté serveur) ;
     - carte écrite : catégories → plats (nom, prix, description).
   Rien n'est visible chez les clients tant que le commerçant n'a pas
   activé « Afficher le menu à mes clients » ET rempli quelque chose.

   Stockage : $shop['menu'] = ['on'=>bool, 'photos'=>[id…], 'cats'=>[…], 'at'=>ts]
   Photos   : data/brand/<shopId>-menu-<id>.jpg (data/ est inaccessible
              en direct ; la suppression du compte efface data/brand/<id>-*).

   Points d'entrée publics (GET) :
     menu.php?s=<shopId>             → page du menu (lecture seule)
     menu.php?s=<shopId>&f=<photoId> → une photo du menu
   Les actions du commerçant passent par api.php (menu_get, menu_set,
   menu_photo_add, menu_photo_del) qui appellent les fonctions ci-dessous.
   ================================================================== */
if (!function_exists('db_load')) require __DIR__ . '/lib.php';

const MENU_MAX_PHOTOS = 6;
const MENU_MAX_CATS   = 20;
const MENU_MAX_ITEMS  = 60;   // par catégorie

function menu_clean_id(string $x): string { return preg_replace('/[^A-Za-z0-9_-]/', '', $x); }
function menu_photo_path(string $sid, string $pid): string {
  return DATA_DIR . '/brand/' . menu_clean_id($sid) . '-menu-' . menu_clean_id($pid) . '.jpg';
}

/* Vue complète (commerçant ET page publique). */
function menu_view(array $s): array {
  $m = $s['menu'] ?? [];
  return [
    'on'     => !empty($m['on']),
    'photos' => array_values($m['photos'] ?? []),
    'cats'   => array_values($m['cats'] ?? []),
    'at'     => (int)($m['at'] ?? 0),
  ];
}

/* Nettoie la carte écrite envoyée par le navigateur / l'app (JSON). */
function menu_clean_cats($raw): array {
  $in = is_string($raw) ? json_decode($raw, true) : $raw;
  if (!is_array($in)) return [];
  $cut = fn($v, $n) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$v)), 0, $n);
  $out = [];
  foreach (array_slice($in, 0, MENU_MAX_CATS) as $c) {
    if (!is_array($c)) continue;
    $items = [];
    foreach (array_slice(is_array($c['items'] ?? null) ? $c['items'] : [], 0, MENU_MAX_ITEMS) as $it) {
      if (!is_array($it)) continue;
      $n = $cut($it['n'] ?? '', 80);
      if ($n === '') continue;
      $items[] = ['n' => $n, 'p' => $cut($it['p'] ?? '', 16), 'd' => $cut($it['d'] ?? '', 200)];
    }
    $t = $cut($c['t'] ?? '', 60);
    if ($t === '' && !$items) continue;
    $out[] = ['t' => $t, 'items' => $items];
  }
  return $out;
}

/* Photo envoyée en data:URI → JPEG ≤ 1600 px (supprime EXIF/GPS au passage). */
function menu_photo_store(string $sid, string $raw, ?string &$err = null): ?string {
  if (!preg_match('#^data:image/(png|jpe?g|webp);base64,#i', $raw)) { $err = 'format'; return null; }
  $bin = base64_decode(substr($raw, strpos($raw, ',') + 1) ?: '', true);
  if ($bin === false || strlen($bin) > 6 * 1024 * 1024) { $err = 'size'; return null; }
  if (!function_exists('imagecreatefromstring')) { $err = 'gd'; return null; }
  if (!img_dims_ok($bin)) { $err = 'image'; return null; }
  $src = @imagecreatefromstring($bin);
  if (!$src) { $err = 'image'; return null; }
  $sw = imagesx($src); $sh = imagesy($src);
  $k = min(1, 1600 / max($sw, $sh));
  $nw = max(1, (int)($sw * $k)); $nh = max(1, (int)($sh * $k));
  $out = imagecreatetruecolor($nw, $nh);
  imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));   // fond blanc si PNG transparent
  imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $sw, $sh);
  $dir = DATA_DIR . '/brand';
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $pid = rid(10);
  $ok = imagejpeg($out, menu_photo_path($sid, $pid), 82);
  imagedestroy($src); imagedestroy($out);
  if (!$ok) { $err = 'write'; return null; }
  return $pid;
}

/* ---------------- points d'entrée publics ---------------- */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  $sid = menu_clean_id((string)($_GET['s'] ?? ''));
  $db = db_load();
  $shop = null;
  foreach ($db['shops'] as $s) if ($s['id'] === $sid) { $shop = $s; break; }
  $m = $shop ? menu_view($shop) : null;
  $visible = $m && $m['on'] && ($m['photos'] || $m['cats']);

  /* Une photo : uniquement si elle appartient au menu (visible) de CE commerce. */
  if (isset($_GET['f'])) {
    $pid = menu_clean_id((string)$_GET['f']);
    $file = menu_photo_path($sid, $pid);
    /* Le commerçant connecté voit ses photos même si le menu est masqué. */
    $own = false;
    if (!$visible && $shop && isset($_COOKIE['fidelo_sid'])) { fidelo_session(); $own = current_shop_id() === $sid; }
    if (!($visible || $own) || !in_array($pid, $m['photos'] ?? [], true) || !is_file($file)) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg');
    header('Cache-Control: ' . ($visible ? 'public, max-age=86400' : 'private, no-store'));
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($file));
    readfile($file); exit;
  }

  $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
  $back = preg_match('#^/carte\.php\?c=[A-Za-z0-9_-]{4,40}$#', (string)($_GET['r'] ?? '')) ? $base . $_GET['r'] : '';
  http_response_code($visible ? 200 : 404);
  ?><!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex"><meta name="theme-color" content="#000000">
<title><?= $shop ? 'Menu — ' . e($shop['name']) : 'Menu' ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e($base) ?>/logo.svg">
<link rel="preload" href="fonts/outfit-800.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="cash-theme.css?v=4">
<style>
*{box-sizing:border-box}html,body{margin:0;background:#000;color:#fff;font-family:"Outfit",system-ui,sans-serif;-webkit-font-smoothing:antialiased}
.w{max-width:620px;margin:0 auto;padding:18px 18px 60px}
.top{display:flex;align-items:center;gap:12px;margin-bottom:18px}
.top a{color:#8b8b8b;text-decoration:none;font-size:14px;font-weight:600}
.ic{width:46px;height:46px;border-radius:50%;background:#1b1b1b url('<?= e($base) ?>/brand.php?s=<?= e($sid) ?>&t=logo') center/cover;flex:none}
h1{font-size:28px;font-weight:800;letter-spacing:-.02em;margin:0}.sub{color:#8b8b8b;font-size:13px;margin-top:2px}
h2{font-size:13px;letter-spacing:.14em;text-transform:uppercase;color:#00d64f;font-weight:700;margin:28px 0 10px}
.it{display:flex;gap:12px;padding:13px 0;border-bottom:1px solid #1b1b1b}.it:last-child{border-bottom:0}
.it .n{flex:1;min-width:0;font-weight:600;font-size:16px}.it .d{display:block;font-weight:400;color:#8b8b8b;font-size:13.5px;margin-top:3px;line-height:1.4}
.it .p{font-weight:800;font-size:16px;white-space:nowrap}
.ph{display:block;width:100%;border-radius:16px;margin:12px 0;background:#111}
.empty{text-align:center;color:#8b8b8b;padding:80px 10px}
</style></head><body><div class="w">
<?php if (!$visible): ?>
  <div class="empty">Ce menu n'est pas disponible.</div>
<?php else: ?>
  <div class="top"><div class="ic"></div><div style="flex:1"><h1>Menu</h1><div class="sub"><?= e($shop['name']) ?></div></div>
    <?php if ($back): ?><a href="<?= e($back) ?>">← Ma carte</a><?php endif; ?></div>
  <?php foreach ($m['cats'] as $c): ?>
    <?php if ($c['t'] !== ''): ?><h2><?= e($c['t']) ?></h2><?php endif; ?>
    <?php foreach ($c['items'] as $it): ?>
      <div class="it"><span class="n"><?= e($it['n']) ?><?php if ($it['d'] !== ''): ?><span class="d"><?= e($it['d']) ?></span><?php endif; ?></span>
      <?php if ($it['p'] !== ''): ?><span class="p"><?= e(preg_match('/^\d+([.,]\d{1,2})?$/', $it['p']) ? str_replace('.', ',', $it['p']) . ' €' : $it['p']) ?></span><?php endif; ?></div>
    <?php endforeach; ?>
  <?php endforeach; ?>
  <?php if ($m['photos']): ?>
    <?php if ($m['cats']): ?><h2>Le menu en photos</h2><?php endif; ?>
    <?php foreach ($m['photos'] as $i => $pid): ?>
      <img class="ph" src="<?= e($base) ?>/menu.php?s=<?= e($sid) ?>&amp;f=<?= e($pid) ?>&amp;v=<?= (int)$m['at'] ?>" alt="Menu, page <?= $i + 1 ?>" loading="<?= $i ? 'lazy' : 'eager' ?>">
    <?php endforeach; ?>
  <?php endif; ?>
<?php endif; ?>
</div></body></html><?php
  exit;
}
