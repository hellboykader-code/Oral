<?php
/* ==================================================================
   Fidelo — identité visuelle de chaque commerce (PNG générés).
     brand.php?s=<shopId>&t=logo   → 660×660  (logo rond du programme)
     brand.php?s=<shopId>&t=hero   → 1032×336 (bandeau de la carte)
     brand.php?s=<shopId>&t=photo  → photo du commerce, sans texte (App Clip et app iPhone)
   Si le commerçant a téléversé SON logo, c'est celui-là qui sert ;
   sinon on dessine un monogramme soigné aux couleurs du commerce.
   Ces URL sont lues par Google Wallet ET par la carte du client.
   ================================================================== */
require __DIR__ . '/lib.php';

require __DIR__ . '/ecusson.php';

$sid = preg_replace('/[^A-Za-z0-9_-]/', '', $_GET['s'] ?? '');
$type = ($_GET['t'] ?? 'logo') === 'hero' ? 'hero' : 'logo';
$dir = __DIR__ . '/data/brand';
$up  = $dir . '/' . $sid . '-logo.png';          // logo téléversé par le commerçant

/* La photo seule : le téléphone la recadre, un nom écrit dedans serait coupé. */
if (($_GET['t'] ?? '') === 'photo') {
  $f = $dir . '/' . $sid . '-photo.jpg';
  if ($sid === '' || !is_file($f)) { http_response_code(404); exit; }
  header('Content-Type: image/jpeg'); header('Cache-Control: public, max-age=31536000, immutable');
  readfile($f); exit;
}

/* ⚡ Le cache disque est consulté AVANT d'ouvrir la base : une carte client
   demande deux images, inutile de relire les données du site à chaque fois. */
define('BRAND_VER', 'e2');          // version du rendu : à changer force la régénération de tous les logos
$stamp = (int)($_GET['v'] ?? 0);
$cache = $dir . '/' . $sid . '-' . $type . '-' . BRAND_VER . '-' . $stamp . '.png';
if ($stamp > 0 && is_file($cache)) {
  header('Content-Type: image/png');
  header('Cache-Control: public, max-age=31536000, immutable');
  readfile($cache); exit;
}

$db = db_load();
$shop = null;
foreach ($db['shops'] as $s) if ($s['id'] === $sid) { $shop = $s; break; }
if (!$shop) { http_response_code(404); exit; }
$stamp = (int)($shop['brandAt'] ?? 0);
if ($stamp < 1) $stamp = 1;          // aligne sur le v=1 envoyé par la carte → le cache est réutilisé
$cache = $dir . '/' . $sid . '-' . $type . '-' . BRAND_VER . '-' . $stamp . '.png';
if (is_file($cache)) {
  header('Content-Type: image/png');
  header('Cache-Control: public, max-age=31536000, immutable');
  readfile($cache); exit;
}
if (!is_dir($dir)) @mkdir($dir, 0775, true);

/* Écrit le cache d'un seul coup (fichier provisoire puis renommage) : plusieurs
   téléphones arrivent en même temps, et une image lue à moitié écrite resterait
   cassée un an dans leur navigateur. */
function brand_sert($im, string $cache): void {
  ob_start(); imagepng($im, null, 9); $png = (string)ob_get_clean();
  $tmp = $cache . '.' . bin2hex(random_bytes(4));
  if (@file_put_contents($tmp, $png) === strlen($png)) @rename($tmp, $cache); else @unlink($tmp);
  header('Content-Type: image/png'); header('Cache-Control: public, max-age=31536000, immutable');
  exit($png);
}

$FB = __DIR__ . '/fonts/brand-bold.ttf';
$FR = __DIR__ . '/fonts/brand-regular.ttf';
$hasFont = is_file($FB) && function_exists('imagettftext');
[$dark, $light] = brand_colors($shop);

/* ---------- LOGO 660×660 ---------- */
if ($type === 'logo') {
  $N = 660;
  $im = imagecreatetruecolor($N, $N);
  imagesavealpha($im, true);
  imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));

  if (is_file($up) && ($src = @imagecreatefrompng($up))) {
    // logo du commerçant, centré dans un disque blanc
    $disc = imagecolorallocate($im, 255, 255, 255);
    imagefilledellipse($im, $N/2, $N/2, $N, $N, $disc);
    $sw = imagesx($src); $sh = imagesy($src);
    $k = min(($N*0.66)/$sw, ($N*0.66)/$sh);
    $nw = (int)($sw*$k); $nh = (int)($sh*$k);
    imagecopyresampled($im, $src, (int)(($N-$nw)/2), (int)(($N-$nh)/2), 0, 0, $nw, $nh, $sw, $sh);
    imagedestroy($src);
  } else {
    $im = ecusson_im($shop);
  }
  brand_sert($im, $cache);
}

/* ---------- HERO 1032×336 ---------- */
$W = 1032; $H = 336;
$im = imagecreatetruecolor($W, $H);
[$r1,$g1,$b1] = rgb($dark); [$r2,$g2,$b2] = rgb($light);
for ($x = 0; $x < $W; $x++) {                    // dégradé diagonal doux
  for ($y = 0; $y < $H; $y += 8) {
    $p = min(1, max(0, ($x/$W)*0.75 + ($y/$H)*0.25));
    imagefilledrectangle($im, $x, $y, $x, $y+7, imagecolorallocate($im,
      (int)($r1+($r2-$r1)*$p), (int)($g1+($g2-$g1)*$p), (int)($b1+($b2-$b1)*$p)));
  }
}
// photo du commerce, assombrie côté texte
$pho = $dir . '/' . $sid . '-photo.jpg';
$ph = is_file($pho) ? @imagecreatefromjpeg($pho) : false;
if ($ph) {
  $ph_h = (int)(imagesx($ph) * $H / $W);
  imagecopyresampled($im, $ph, 0, 0, 0, (int)((imagesy($ph) - $ph_h) / 2), $W, $H, imagesx($ph), $ph_h);
  for ($x = 0; $x < $W; $x++)
    imageline($im, $x, 0, $x, $H, imagecolorallocatealpha($im, (int)($r1 * .5), (int)($g1 * .5), (int)($b1 * .5), (int)min(100, 22 + 90 * $x / $W)));
}
// arcs décoratifs discrets
imagesetthickness($im, 3);
$soft = imagecolorallocatealpha($im, 255, 255, 255, 108);
if (!$ph) for ($i = 0; $i < 5; $i++) imageellipse($im, $W-150, $H/2, 260+$i*90, 260+$i*90, $soft);
// texte
if ($hasFont) {
  $name = $shop['name'];
  $size = 58; $bb = imagettfbbox($size, 0, $FB, $name);
  while (($bb[2]-$bb[0]) > $W-300 && $size > 26) { $size -= 2; $bb = imagettfbbox($size, 0, $FB, $name); }
  imagettftext($im, $size, 0, 70, 175, imagecolorallocate($im, 255,255,255), $FB, $name);
  if (is_file($FR)) {
    imagettftext($im, 22, 0, 72, 225, imagecolorallocatealpha($im, 255,255,255, 40), $FR,
      mb_strtoupper($shop['type'] ?? 'Commerce') . '  ·  CARTE DE FIDÉLITÉ');
  }
}
brand_sert($im, $cache);
