<?php
/* ==================================================================
   Fidelo — écusson automatique d'un commerce sans logo (660×660,
   fond transparent). UN SEUL dessin pour la carte web, Google Wallet
   (brand.php) et Apple Wallet (applewallet.php).
   ================================================================== */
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

function ecusson_im(array $shop) {
  /* ---- Écusson premium généré : bouclier + dégradé + liseré + monogramme serif + laurier ----
     Dessiné à 2× puis réduit (anti-crénelage : bords du bouclier bien lisses). */
  $N = 660; $SS = 2; $M = $N * $SS; [$dark, $light] = brand_colors($shop);
  $FB = __DIR__ . '/fonts/brand-bold.ttf';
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
  $im = imagecreatetruecolor($N, $N); imagealphablending($im, false); imagesavealpha($im, true);
  imagecopyresampled($im, $em, 0, 0, 0, 0, $N, $N, $M, $M);
  imagedestroy($em);
  return $im;
}
