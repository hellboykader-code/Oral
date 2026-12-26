<?php
/* ==================================================================
   Fidelo — identité visuelle de chaque commerce (PNG générés).
     brand.php?s=<shopId>&t=logo   → 660×660  (logo rond du programme)
     brand.php?s=<shopId>&t=hero   → 1032×336 (bandeau de la carte)
   Si le commerçant a téléversé SON logo, c'est celui-là qui sert ;
   sinon on dessine un monogramme soigné aux couleurs du commerce.
   Ces URL sont lues par Google Wallet ET par la carte du client.
   ================================================================== */
require __DIR__ . '/lib.php';

/* polygones compatibles PHP 7 (4 args) et PHP ≥ 8.1 (3 args) */
function poly_fill($img, array $pts, int $col): void {
  if (PHP_VERSION_ID >= 80100) imagefilledpolygon($img, $pts, $col);
  else imagefilledpolygon($img, $pts, (int)(count($pts) / 2), $col);
}
function poly_line($img, array $pts, int $col): void {
  if (PHP_VERSION_ID >= 80100) imagepolygon($img, $pts, $col);
  else imagepolygon($img, $pts, (int)(count($pts) / 2), $col);
}
/* échantillonne une courbe de Bézier cubique en points écran (×$k) */
function bez_cubic(array $p0, array $p1, array $p2, array $p3, int $steps, array &$out, float $k): void {
  for ($i = 1; $i <= $steps; $i++) {
    $t = $i / $steps; $u = 1 - $t;
    $out[] = ($u*$u*$u*$p0[0] + 3*$u*$u*$t*$p1[0] + 3*$u*$t*$t*$p2[0] + $t*$t*$t*$p3[0]) * $k;
    $out[] = ($u*$u*$u*$p0[1] + 3*$u*$u*$t*$p1[1] + 3*$u*$t*$t*$p2[1] + $t*$t*$t*$p3[1]) * $k;
  }
}

$sid = preg_replace('/[^A-Za-z0-9_-]/', '', $_GET['s'] ?? '');
$type = ($_GET['t'] ?? 'logo') === 'hero' ? 'hero' : 'logo';
$dir = __DIR__ . '/data/brand';
$up  = $dir . '/' . $sid . '-logo.png';          // logo téléversé par le commerçant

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
    /* ---- Écusson premium généré : bouclier + dégradé + liseré + monogramme serif + laurier ----
       Dessiné à 2× puis réduit (anti-crénelage : bords du bouclier bien lisses). */
    $SS = 2; $M = $N * $SS;
    $k  = $M / 140.0;                 // le dessin est défini dans un carré de 140
    $FS = __DIR__ . '/fonts/brand-serif.ttf';
    $serif = (is_file($FS) && function_exists('imagettftext')) ? $FS : $FB;

    $em = imagecreatetruecolor($M, $M);
    imagesavealpha($em, true);
    imagefill($em, 0, 0, imagecolorallocatealpha($em, 0, 0, 0, 127));

    // contour extérieur du bouclier (lignes + 2 cubiques)
    $po = [70*$k,8*$k, 122*$k,26*$k, 122*$k,70*$k];
    bez_cubic([122,70],[122,100],[100,120],[70,132], 48, $po, $k);
    bez_cubic([70,132],[40,120],[18,100],[18,70],   48, $po, $k);
    $po[] = 18*$k; $po[] = 26*$k;

    // dégradé vertical (clair en haut → foncé en bas)
    [$r1,$g1,$b1] = rgb($light); [$r2,$g2,$b2] = rgb($dark);
    $tmp = imagecreatetruecolor($M, $M);
    for ($y = 0; $y < $M; $y++) {
      $p = $y / ($M - 1);
      imageline($tmp, 0, $y, $M, $y, imagecolorallocate($tmp,
        (int)($r1+($r2-$r1)*$p), (int)($g1+($g2-$g1)*$p), (int)($b1+($b2-$b1)*$p)));
    }
    // masque = bouclier plein → on recopie le dégradé à l'intérieur
    $mask = imagecreatetruecolor($M, $M);
    imagesavealpha($mask, true);
    imagefill($mask, 0, 0, imagecolorallocatealpha($mask, 0, 0, 0, 127));
    poly_fill($mask, array_map('intval', $po), imagecolorallocate($mask, 255, 255, 255));
    for ($y = 0; $y < $M; $y++) for ($x = 0; $x < $M; $x++) {
      if (((imagecolorat($mask, $x, $y) >> 24) & 0x7F) < 64)
        imagesetpixel($em, $x, $y, imagecolorat($tmp, $x, $y));
    }
    imagedestroy($tmp); imagedestroy($mask);

    // liseré intérieur clair
    $pi = [70*$k,18*$k, 112*$k,32*$k, 112*$k,70*$k];
    bez_cubic([112,70],[112,94],[95,111],[70,121], 40, $pi, $k);
    bez_cubic([70,121],[45,111],[28,94],[28,70],   40, $pi, $k);
    $pi[] = 28*$k; $pi[] = 32*$k;
    imagesetthickness($em, max(2, (int)round(1.7*$k)));
    poly_line($em, array_map('intval', $pi), imagecolorallocatealpha($em, 255,255,255, 86));

    // monogramme serif, centré, ajusté à la largeur du bouclier
    $mg = monogram($shop['name']);
    if (function_exists('imagettftext')) {
      $maxW = 80 * $k;                              // largeur utile du bouclier
      $size = (mb_strlen($mg) > 1 ? 46 : 56) * $k;
      $bb = imagettfbbox($size, 0, $serif, $mg);
      while (($bb[2]-$bb[0]) > $maxW && $size > 10) { $size *= 0.94; $bb = imagettfbbox($size, 0, $serif, $mg); }
      $w = $bb[2]-$bb[0];
      $tx = (int)(($M - $w)/2 - $bb[0]);
      $ty = (int)(63*$k - ($bb[1]+$bb[7])/2);       // centre vertical ≈ y=63
      imagettftext($em, $size, 0, $tx+2*$SS, $ty+2*$SS, imagecolorallocatealpha($em, 0,0,0, 98), $serif, $mg);
      imagettftext($em, $size, 0, $tx,       $ty,       imagecolorallocate($em, 255,255,255), $serif, $mg);
    }

    // laurier (arc) + point
    $lp = [];
    for ($i = 0; $i <= 32; $i++) { $t=$i/32; $u=1-$t;      // quadratique 52,92 → 70,102 → 88,92
      $lp[] = ($u*$u*52 + 2*$u*$t*70 + $t*$t*88) * $k;
      $lp[] = ($u*$u*92 + 2*$u*$t*102 + $t*$t*92) * $k;
    }
    imagesetthickness($em, max(2, (int)round(2.4*$k)));
    $lc = imagecolorallocatealpha($em, 255,255,255, 56);
    for ($i = 0; $i < count($lp)-2; $i += 2)
      imageline($em, (int)$lp[$i], (int)$lp[$i+1], (int)$lp[$i+2], (int)$lp[$i+3], $lc);
    imagefilledellipse($em, (int)(70*$k), (int)(99*$k), (int)(5.2*$k), (int)(5.2*$k),
      imagecolorallocatealpha($em, 255,255,255, 66));
    imagesetthickness($em, 1);

    // réduction 2× → 1× (lissage des bords)
    imagealphablending($im, false);
    imagecopyresampled($im, $em, 0, 0, 0, 0, $N, $N, $M, $M);
    imagealphablending($im, true);
    imagedestroy($em);
  }
  imagepng($im, $cache, 9);
  header('Content-Type: image/png'); header('Cache-Control: public, max-age=31536000, immutable');
  readfile($cache); imagedestroy($im); exit;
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
// arcs décoratifs discrets
imagesetthickness($im, 3);
$soft = imagecolorallocatealpha($im, 255, 255, 255, 108);
for ($i = 0; $i < 5; $i++) imageellipse($im, $W-150, $H/2, 260+$i*90, 260+$i*90, $soft);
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
imagepng($im, $cache, 9);
header('Content-Type: image/png'); header('Cache-Control: public, max-age=31536000, immutable');
readfile($cache); imagedestroy($im);
