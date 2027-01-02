<?php
/* ==================================================================
   Fidelo — Apple Wallet (cartes de fidélité iPhone, fichiers .pkpass).
   PHP pur, aucun SDK :
   - fabrique la carte (pass.json + images + manifest + signature PKCS#7) ;
   - sert le service web demandé par Apple (inscription d'un iPhone, liste
     des cartes modifiées, carte à jour) : /applewallet.php/v1/… ;
   - prévient les iPhone (APNs) quand les points ou le message changent.

   Réglages : console.php → « 🍎 Apple ». La clé privée est créée ICI, sur
   le serveur (demande de certificat) et n'en sort jamais : le propriétaire
   dépose seulement cette demande chez Apple, puis envoie le certificat reçu.
   Tout vit dans data/ (dossier protégé), JAMAIS dans le code.
   ================================================================== */
if (!function_exists('db_load')) require __DIR__ . '/lib.php';
require_once __DIR__ . '/gwallet.php';

define('AW_DIR', DATA_DIR . '/aw');
const AW_APNS = 'https://api.push.apple.com/3/device/';
/* Certificat intermédiaire PUBLIC d'Apple (WWDR G4, valable jusqu'au 10/12/2030),
   à joindre à chaque signature. Source : apple.com/certificateauthority */
const AW_WWDR = <<<'PEM'
-----BEGIN CERTIFICATE-----
MIIEVTCCAz2gAwIBAgIUE9x3lVJx5T3GMujM/+Uh88zFztIwDQYJKoZIhvcNAQEL
BQAwYjELMAkGA1UEBhMCVVMxEzARBgNVBAoTCkFwcGxlIEluYy4xJjAkBgNVBAsT
HUFwcGxlIENlcnRpZmljYXRpb24gQXV0aG9yaXR5MRYwFAYDVQQDEw1BcHBsZSBS
b290IENBMB4XDTIwMTIxNjE5MzYwNFoXDTMwMTIxMDAwMDAwMFowdTFEMEIGA1UE
Aww7QXBwbGUgV29ybGR3aWRlIERldmVsb3BlciBSZWxhdGlvbnMgQ2VydGlmaWNh
dGlvbiBBdXRob3JpdHkxCzAJBgNVBAsMAkc0MRMwEQYDVQQKDApBcHBsZSBJbmMu
MQswCQYDVQQGEwJVUzCCASIwDQYJKoZIhvcNAQEBBQADggEPADCCAQoCggEBANAf
eKp6JzKwRl/nF3bYoJ0OKY6tPTKlxGs3yeRBkWq3eXFdDDQEYHX3rkOPR8SGHgjo
v9Y5Ui8eZ/xx8YJtPH4GUnadLLzVQ+mxtLxAOnhRXVGhJeG+bJGdayFZGEHVD41t
QSo5SiHgkJ9OE0/QjJoyuNdqkh4laqQyziIZhQVg3AJK8lrrd3kCfcCXVGySjnYB
5kaP5eYq+6KwrRitbTOFOCOL6oqW7Z+uZk+jDEAnbZXQYojZQykn/e2kv1MukBVl
PNkuYmQzHWxq3Y4hqqRfFcYw7V/mjDaSlLfcOQIA+2SM1AyB8j/VNJeHdSbCb64D
YyEMe9QbsWLFApy9/a8CAwEAAaOB7zCB7DASBgNVHRMBAf8ECDAGAQH/AgEAMB8G
A1UdIwQYMBaAFCvQaUeUdgn+9GuNLkCm90dNfwheMEQGCCsGAQUFBwEBBDgwNjA0
BggrBgEFBQcwAYYoaHR0cDovL29jc3AuYXBwbGUuY29tL29jc3AwMy1hcHBsZXJv
b3RjYTAuBgNVHR8EJzAlMCOgIaAfhh1odHRwOi8vY3JsLmFwcGxlLmNvbS9yb290
LmNybDAdBgNVHQ4EFgQUW9n6HeeaGgujmXYiUIY+kchbd6gwDgYDVR0PAQH/BAQD
AgEGMBAGCiqGSIb3Y2QGAgEEAgUAMA0GCSqGSIb3DQEBCwUAA4IBAQA/Vj2e5bbD
eeZFIGi9v3OLLBKeAuOugCKMBB7DUshwgKj7zqew1UJEggOCTwb8O0kU+9h0UoWv
p50h5wESA5/NQFjQAde/MoMrU1goPO6cn1R2PWQnxn6NHThNLa6B5rmluJyJlPef
x4elUWY0GzlxOSTjh2fvpbFoe4zuPfeutnvi0v/fYcZqdUmVIkSoBPyUuAsuORFJ
EtHlgepZAE9bPFo22noicwkJac3AfOriJP6YRLj477JxPxpd1F1+M02cHSS+APCQ
A1iZQT0xWmJArzmoUUOSqwSonMJNsUvSq3xKX+udO7xPiEAGE/+QF4oIRynoYpgp
pU8RBWk6z/Kf
-----END CERTIFICATE-----
PEM;

/* ---------------- réglages ---------------- */
function aw_conf(array $db): array {
  $a = $db['settings']['aw'] ?? [];
  $ok = !empty($a['cert']) && !empty($a['key']) && !empty($a['pass']) && !empty($a['team']) && !empty($a['secret']);
  return ['ok' => $ok, 'cert' => (string)($a['cert'] ?? ''), 'key' => (string)($a['key'] ?? ''),
          'pass' => (string)($a['pass'] ?? ''), 'team' => (string)($a['team'] ?? ''),
          'secret' => (string)($a['secret'] ?? ''), 'exp' => (int)($a['exp'] ?? 0)];
}
function aw_on(array $db): bool { $c = aw_conf($db); return $c['ok'] && $c['exp'] > now(); }
function aw_live(array $db): bool { return aw_on($db) && !empty($db['settings']['aw']['live']); }

/* Petit fichier de configuration OpenSSL : certains hébergements n'en ont pas,
   et la création de clé échouait alors sans explication. */
function aw_ssl_conf(): array {
  if (!is_dir(AW_DIR)) @mkdir(AW_DIR, 0700, true);
  $f = AW_DIR . '/openssl.cnf';
  if (!is_file($f)) @file_put_contents($f, "[req]\ndistinguished_name=dn\nprompt=no\n[dn]\n");
  return ['config' => $f, 'digest_alg' => 'sha256', 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
}
/* Demande de certificat (.certSigningRequest). La nouvelle clé reste « en
   attente » : l'ancienne carte continue de marcher pendant un renouvellement. */
function aw_csr(array &$db): ?string {
  $o = aw_ssl_conf();
  $k = openssl_pkey_new($o);
  if (!$k) return null;
  $csr = openssl_csr_new(['countryName' => 'FR', 'commonName' => 'Fidelo Apple Wallet'], $k, $o);
  if (!$csr || !openssl_csr_export($csr, $pem) || !openssl_pkey_export($k, $priv, null, $o)) return null;
  $db['settings']['aw'] = $db['settings']['aw'] ?? [];
  $db['settings']['aw']['keyNew'] = $priv;
  if (empty($db['settings']['aw']['secret'])) $db['settings']['aw']['secret'] = bin2hex(random_bytes(32));
  return $pem;
}
/* Certificat reçu d'Apple (.cer binaire ou texte) → '' si accepté, sinon la raison. */
function aw_cert_set(array &$db, string $bin): string {
  $pem = str_contains($bin, '-----BEGIN CERTIFICATE-----') ? $bin
       : "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($bin), 64, "\n") . "-----END CERTIFICATE-----\n";
  $x = @openssl_x509_read($pem);
  if (!$x) return 'Ce fichier n’est pas un certificat.';
  $i = openssl_x509_parse($x);
  $uid = $i['subject']['UID'] ?? ($i['subject']['userId'] ?? ''); $team = $i['subject']['OU'] ?? '';
  if (is_array($uid)) $uid = $uid[0]; if (is_array($team)) $team = $team[0];
  if (!preg_match('/^pass\.[A-Za-z0-9.-]+$/', $uid) || !preg_match('/^[A-Z0-9]{10}$/', $team))
    return 'Ce n’est pas un certificat « Pass Type ID ». Choisissez bien ce type chez Apple.';
  if ((int)$i['validTo_time_t'] < now()) return 'Ce certificat a expiré.';
  if (openssl_x509_verify($x, AW_WWDR) !== 1) return 'Ce certificat n’est pas signé par l’autorité Apple attendue (WWDR G4).';
  $a = $db['settings']['aw'] ?? [];
  $key = '';
  foreach (['keyNew', 'key'] as $n) if (!empty($a[$n]) && openssl_x509_check_private_key($x, $a[$n])) { $key = $a[$n]; break; }
  if ($key === '') return 'Ce certificat ne correspond pas à la dernière demande créée ici. Créez une demande, déposez-la chez Apple, puis envoyez le certificat obtenu.';
  if (!empty($a['pass']) && $a['pass'] !== $uid && glob(AW_DIR . '/c-*.json'))
    return 'Des clients ont déjà une carte sous « ' . $a['pass'] . ' ». Utilisez ce même identifiant, sinon leurs cartes ne seraient plus à jour.';
  openssl_x509_export($x, $clean);
  $db['settings']['aw'] = array_merge($a, ['cert' => $clean, 'key' => $key, 'pass' => $uid, 'team' => $team, 'exp' => (int)$i['validTo_time_t']]);
  unset($db['settings']['aw']['keyNew']);
  return '';
}

/* ---------------- adresses et jetons ---------------- */
function aw_base(): string {
  if (PHP_SAPI === 'cli') return 'https://fidelo.site';
  return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'fidelo.site')
       . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
}
/* Jeton propre à chaque carte : l'iPhone le renvoie à chaque demande. */
function aw_auth(array $db, string $serial): string { return hash_hmac('sha256', 'aw:' . $serial, aw_conf($db)['secret']); }

/* ---------------- images ---------------- */
function aw_png($im): string { ob_start(); imagepng($im, null, 6); return (string)ob_get_clean(); }
/* Logo carré du commerce : le sien, sinon son écusson automatique. */
function aw_logo(array $shop, int $n): ?string {
  if (!function_exists('imagecreatetruecolor')) return null;
  $im = imagecreatetruecolor($n, $n);
  $sid = preg_replace('/[^A-Za-z0-9_-]/', '', $shop['id']);
  $up = DATA_DIR . '/brand/' . $sid . '-logo.png';
  [$dark, $light] = brand_colors($shop);
  $src = is_file($up) ? @imagecreatefrompng($up) : false;
  if ($src) {
    imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
    $k = min($n * 0.86 / imagesx($src), $n * 0.86 / imagesy($src));
    $w = (int)(imagesx($src) * $k); $h = (int)(imagesy($src) * $k);
    imagecopyresampled($im, $src, (int)(($n - $w) / 2), (int)(($n - $h) / 2), 0, 0, $w, $h, imagesx($src), imagesy($src));
    return aw_png($im);
  }
  static $ecu = [];                                   // le même écusson que sur la carte web, sur carreau clair
  $id = $sid . '-' . $shop['name'] . '-' . $dark;
  if (!isset($ecu[$id])) { require_once __DIR__ . '/ecusson.php'; $ecu[$id] = ecusson_im($shop); }
  imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
  $w = (int)round($n * 1.02); $o = (int)round(($n - $w) / 2);
  imagecopyresampled($im, $ecu[$id], $o, $o, 0, 0, $w, $w, 660, 660);
  return aw_png($im);
}
/* Couleurs de la carte : fond profond (couleur du commerce assombrie), accent clair. */
function aw_mix(array $a, array $b, float $p): array { return [(int)round($a[0] + ($b[0] - $a[0]) * $p), (int)round($a[1] + ($b[1] - $a[1]) * $p), (int)round($a[2] + ($b[2] - $a[2]) * $p)]; }
function aw_tons(array $shop): array {
  [$d, $l] = brand_colors($shop); $d = rgb($d); $l = rgb($l);
  $chaud = $d[0] > $d[1] && $d[1] > $d[2];              // bruns : vers le chocolat, pas le kaki
  return ['fond' => aw_mix($d, $chaud ? [24, 2, 12] : [6, 6, 8], $chaud ? 0.56 : 0.5), 'vif' => $l, 'or' => aw_mix($l, [255, 255, 255], 0.5)];
}
/* Image blanche transparente recolorée (la transparence est gardée). */
function aw_teinte($im, array $c): void { imagefilter($im, IMG_FILTER_COLORIZE, $c[0] - 255, $c[1] - 255, $c[2] - 255); }
function aw_vide(int $w, int $h, array $c = [255, 255, 255]) {
  $im = imagecreatetruecolor($w, $h); imagealphablending($im, false); imagesavealpha($im, true);
  imagefill($im, 0, 0, imagecolorallocatealpha($im, $c[0], $c[1], $c[2], 127)); return $im;
}
/* En-tête : logo du commerce + son nom, sur deux lignes au besoin (Apple le
   coupait dès 18 lettres). Null sans police : le nom revient en texte. */
function aw_entete(array $shop, int $k): ?string {
  $f = __DIR__ . '/fonts/brand-bold.ttf';
  if (!function_exists('imagettftext') || !is_file($f)) return null;
  /* arabe, emoji… absents de la police : l'iPhone écrit le nom lui-même */
  if (preg_match('/[^\x{20}-\x{24F}\x{1E00}-\x{1EFF}\x{2010}-\x{2026}€]/u', (string)$shop['name']) !== 0) return null;
  $S = 2; $u = $k * $S; $W = 160 * $u; $H = 50 * $u; $t = 42 * $u; $x = 53 * $u; $place = $W - $x;
  $lg = @imagecreatefromstring((string)aw_logo($shop, $t)); if (!$lg) return null;
  $im = aw_vide($W, $H); $y0 = intdiv($H - $t, 2); $r = 11 * $u;
  imagecopy($im, $lg, 0, $y0, 0, 0, $t, $t);
  $rien = imagecolorallocatealpha($im, 255, 255, 255, 127);
  for ($i = 0; $i < $r; $i++) {                       // coins arrondis
    $c = (int)ceil($r - sqrt($r * $r - ($r - $i - 0.5) ** 2));
    if ($c > 0) foreach ([$y0 + $i, $y0 + $t - 1 - $i] as $y) { imageline($im, 0, $y, $c - 1, $y, $rien); imageline($im, $t - $c, $y, $t - 1, $y, $rien); }
  }
  $larg = function (string $s, float $p) use ($f) { $b = imagettfbbox($p, 0, $f, $s); return $b[2] - $b[0]; };
  $nom = trim(preg_replace('/\s+/u', ' ', (string)$shop['name'])); $mots = explode(' ', $nom);
  $essais = [[$nom]];
  for ($i = 1; $i < count($mots); $i++) $essais[] = [implode(' ', array_slice($mots, 0, $i)), implode(' ', array_slice($mots, $i))];
  $best = null; $px = 0.0;
  foreach ($essais as $e) {
    $m = max(array_map(fn($l) => $larg($l, 100), $e));
    $p = min((count($e) > 1 ? 13.5 : 15.5) * $u, 100 * $place / max(1, $m));
    if ($p > $px + 0.01) { $px = $p; $best = $e; }
  }
  if ($px < 9 * $u) {                                 // nom très long : on coupe proprement
    $px = 9 * $u;
    foreach ($best as &$l) if ($larg($l, $px) > $place) { while (mb_strlen($l) > 1 && $larg($l . '…', $px) > $place) $l = mb_substr($l, 0, -1); $l = rtrim($l) . '…'; }
    unset($l);
  }
  imagealphablending($im, true); $blanc = imagecolorallocate($im, 255, 255, 255);
  $b = imagettfbbox($px, 0, $f, 'H'); $hx = -$b[7]; $pas = $px * 1.42; $n = count($best);
  foreach ($best as $i => $l) imagettftext($im, $px, 0, $x, (int)($H / 2 + $hx / 2 + ($i - ($n - 1) / 2) * $pas), $blanc, $f, $l);
  $o = aw_vide(160 * $k, 50 * $k); imagecopyresampled($o, $im, 0, 0, 0, 0, 160 * $k, 50 * $k, $W, $H);
  return aw_png($o);
}
/* Bandeau : photo du commerce (sinon du métier) fondue dans la couleur de la carte, puis un tampon
   par point jusqu'au prochain cadeau ; le dernier, doré, est le cadeau (barre
   au-delà de 20). media/wallet-tampons.png : cases de 256, disque de 200 ;
   ligne 0 obtenus, ligne 1 à gagner ; colonnes = 5 métiers, cadeau, puis les métiers ajoutés. */
/* Photo du commerce (facultative) : déjà recadrée au format du bandeau. Elle
   remplace la photo du métier, ici et sur le bandeau Google Wallet (brand.php). */
function aw_photo(string $sid): string { return DATA_DIR . '/brand/' . preg_replace('/[^A-Za-z0-9_-]/', '', $sid) . '-photo.jpg'; }
/* Image reçue en data:URI + hauteur du cadrage (0 = haut, 100 = bas) → '' ou l'erreur. */
function aw_photo_set(string $sid, string $raw, int $y): string {
  if (!preg_match('#^data:image/(png|jpe?g|webp);base64,#i', $raw)) return 'format';
  $bin = base64_decode(substr($raw, strpos($raw, ',') + 1) ?: '', true);
  if ($bin === false || strlen($bin) > 6 * 1024 * 1024) return 'size';
  if (!img_dims_ok($bin) || !($src = @imagecreatefromstring($bin))) return 'image';
  $W = 1125; $H = 432; $sw = imagesx($src); $sh = imagesy($src);
  if ($sw < 300 || $sh < 120) return 'petite';
  $h = min($sh, (int)round($sw * $H / $W)); $w = min($sw, (int)round($h * $W / $H));
  $o = imagecreatetruecolor($W, $H); imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255));   // réencodée : ni EXIF ni GPS
  imagecopyresampled($o, $src, 0, 0, intdiv($sw - $w, 2), (int)round(($sh - $h) * max(0, min(100, $y)) / 100), $W, $H, $w, $h);
  $f = aw_photo($sid); if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true);
  return imagejpeg($o, $f . '.tmp', 88) && @rename($f . '.tmp', $f) ? '' : 'write';
}
/* Le bandeau tel que les clients le verront, à mi-parcours du premier cadeau. */
function aw_apercu(array $shop): string {
  $but = (int)((next_reward($shop['rewards'] ?? [], 0) ?? ['pts' => 10])['pts']);
  $im = @imagecreatefromstring((string)aw_strip($shop, intdiv($but + 1, 2), $but, 2)); if (!$im) return '';
  ob_start(); imagejpeg($im, null, 86); return 'data:image/jpeg;base64,' . base64_encode((string)ob_get_clean());
}
const AW_METIERS = ['Café' => 'cafe', 'Restaurant' => 'restaurant', 'Boulangerie' => 'boulangerie', 'Salon' => 'salon', 'Commerce' => 'commerce',
  'Boucherie' => 'boucherie'];   // nouveau métier : toujours à la fin (ordre des colonnes de wallet-tampons.png)
function aw_strip(array $shop, int $pts, int $but, int $k): ?string {
  if (!function_exists('imagecreatefromjpeg')) return null;
  $W = 375 * $k; $H = 144 * $k; $t = aw_tons($shop); $M = __DIR__ . '/media/wallet-';
  $type = isset(AW_METIERS[$shop['type'] ?? '']) ? $shop['type'] : 'Commerce'; $c = (int)array_search($type, array_keys(AW_METIERS), true); if ($c >= 5) $c++;   // colonne 5 = cadeau
  $im = imagecreatetruecolor($W, $H); imagefill($im, 0, 0, imagecolorallocate($im, ...$t['fond']));
  $sien = aw_photo((string)$shop['id']);
  $ph = is_file($sien) ? @imagecreatefromjpeg($sien) : false;
  if (($ph = $ph ?: @imagecreatefromjpeg($M . AW_METIERS[$type] . '.jpg')) && ($vo = @imagecreatefrompng($M . 'voile.png'))) {
    imagealphablending($vo, false); aw_teinte($vo, $t['fond']); imagecopy($ph, $vo, 0, 0, 0, 0, imagesx($vo), imagesy($vo));
    imagecopyresampled($im, $ph, 0, 0, 0, 0, $W, $H, imagesx($ph), imagesy($ph));
  }
  $src = @imagecreatefrompng($M . 'tampons.png'); if (!$src) return aw_png($im);
  $pose = function (int $col, bool $ok, int $cx, int $cy, int $d) use ($im, $src) {
    $n = (int)round($d * 1.28); imagecopyresampled($im, $src, $cx - intdiv($n, 2), $cy - intdiv($n, 2), $col * 256, $ok ? 0 : 256, $n, $n, 256, 256);
  };
  $but = max(1, $but); $ok = min(max(0, $pts), $but);
  if ($but <= 20) {
    $lig = $but > 10 ? 2 : 1; $col = (int)ceil($but / $lig); $L = $W - 28 * $k;
    $d = (int)min(($lig > 1 ? 33 : 47) * $k, $L / ($col + ($col - 1) * 0.1)); $pas = $col > 1 ? min((int)($d * 1.24), (int)(($L - $d) / ($col - 1))) : 0;
    $bas = $H - 14 * $k - intdiv($d, 2) - ($lig === 1 ? (int)((47 * $k - $d) / 4) : 0);
    for ($i = 0; $i < $but; $i++) {
      $l = intdiv($i, $col); $n = $l === 0 ? $col : $but - $col;
      $pose($i === $but - 1 ? 5 : $c, $i < $ok, (int)($W / 2 + (($i % $col) - ($n - 1) / 2) * $pas), $bas - ($lig - 1 - $l) * ($d + 5 * $k), $d);
    }
  } else {
    $S = 3; $d = 50 * $k; $w = $W - 28 * $k - $d - 10 * $k; $h = 14 * $k; $x0 = 14 * $k; $y = $H - 14 * $k - intdiv($d, 2);
    $pilule = function (int $l, array $c, int $a) use ($im, $S, $h, $x0, $y) {
      $g = aw_vide($l * $S, $h * $S, $c); $q = imagecolorallocatealpha($g, $c[0], $c[1], $c[2], $a); $R = $h * $S;
      imagefilledellipse($g, intdiv($R, 2), intdiv($R, 2), $R - 1, $R - 1, $q); imagefilledellipse($g, $l * $S - intdiv($R, 2), intdiv($R, 2), $R - 1, $R - 1, $q);
      imagefilledrectangle($g, intdiv($R, 2), 0, $l * $S - intdiv($R, 2), $R - 1, $q);
      imagecopyresampled($im, $g, $x0, $y - intdiv($h, 2), 0, 0, $l, $h, $l * $S, $R);
    };
    $pilule($w, [255, 255, 255], 92);
    if ($ok > 0) $pilule(max($h, (int)($w * $ok / $but)), [243, 210, 138], 0);
    $pose(5, $ok >= $but, $W - 14 * $k - intdiv($d, 2), $y, $d);
  }
  return aw_png($im);
}

/* ---------------- la carte ---------------- */
function aw_pass_json(array $db, array $shop, array $client, string $serial, bool $sansLogo = false): array {
  $c = aw_conf($db); $pts = (int)($client['points'] ?? 0); $rw = array_values($shop['rewards'] ?? []);
  $next = next_reward($rw, $pts); $eu = claimable($rw, $pts);
  $nom = mb_substr((string)$shop['name'], 0, 40); $lien = aw_base() . '/carte.php?c=' . $serial;
  $sec = [];
  if ($eu) $sec[] = ['key' => 'dispo', 'label' => 'CADEAU DISPONIBLE', 'value' => mb_substr((string)$eu['t'], 0, 60)];
  if ($next) $sec[] = ['key' => 'next', 'label' => 'PROCHAIN CADEAU', 'value' => mb_substr((string)$next['t'], 0, 60)];
  $aux = [];
  if (trim((string)($client['name'] ?? '')) !== '') $aux[] = ['key' => 'nom', 'label' => 'CLIENT', 'value' => mb_substr((string)$client['name'], 0, 40)];
  if ($next) $aux[] = ['key' => 'reste', 'label' => 'ENCORE', 'value' => ((int)$next['pts'] - $pts) . ' point' . ((int)$next['pts'] - $pts > 1 ? 's' : ''), 'textAlignment' => 'PKTextAlignmentRight'];
  usort($rw, fn($a, $b) => $a['pts'] - $b['pts']);
  /* Message du commerce : sa modification s'affiche sur l'écran verrouillé. */
  $msg = trim((string)($client['msg']['body'] ?? ''));
  /* lu sur la carte web, le message y est effacé : ici on garde le dernier,
     sinon son retrait déclencherait une notification vide de sens */
  if ($msg === '') $msg = (string)(jread(aw_cf($serial))['m'] ?? '');
  $dos = [['key' => 'msg', 'label' => 'Message de ' . $nom, 'value' => $msg !== '' ? mb_substr($msg, 0, 500) : 'Aucun message pour le moment.', 'changeMessage' => '%@'],
          ['key' => 'cadeaux', 'label' => 'Vos cadeaux', 'value' => $rw ? implode("\n", array_map(fn($r) => (int)$r['pts'] . ' points : ' . $r['t'], $rw)) : 'Demandez à votre commerçant.'],
          ['key' => 'lien', 'label' => 'Votre carte en ligne', 'value' => $lien, 'attributedValue' => '<a href="' . $lien . '">Ouvrir ma carte</a>']];
  if (trim((string)($shop['address'] ?? '')) !== '') $dos[] = ['key' => 'adr', 'label' => 'Adresse', 'value' => (string)$shop['address']];
  $dos[] = ['key' => 'num', 'label' => 'Numéro de carte', 'value' => $serial];
  $dos[] = ['key' => 'conf', 'label' => 'Vos données', 'value' => 'Carte gérée par Fidelo pour ' . $nom . '. ' . aw_base() . '/confidentialite.php'];
  $qr = ['format' => 'PKBarcodeFormatQR', 'message' => 'FIDELO:' . $serial, 'messageEncoding' => 'iso-8859-1', 'altText' => 'À présenter en caisse'];
  $j = [
    'formatVersion' => 1, 'passTypeIdentifier' => $c['pass'], 'teamIdentifier' => $c['team'],
    'serialNumber' => $serial, 'organizationName' => $nom, 'description' => 'Carte de fidélité ' . $nom,
    'webServiceURL' => aw_base() . '/applewallet.php', 'authenticationToken' => aw_auth($db, $serial),
    'sharingProhibited' => true,
    'backgroundColor' => 'rgb(' . implode(',', aw_tons($shop)['fond']) . ')', 'foregroundColor' => 'rgb(255,255,255)', 'labelColor' => 'rgb(' . implode(',', aw_tons($shop)['or']) . ')',
    'barcode' => $qr, 'barcodes' => [$qr],
    'storeCard' => [
      'headerFields' => [['key' => 'pts', 'label' => 'POINTS', 'value' => $pts, 'changeMessage' => 'Vous avez maintenant %@ point(s).', 'textAlignment' => 'PKTextAlignmentRight']],
      'primaryFields' => [], 'secondaryFields' => $sec, 'auxiliaryFields' => $aux, 'backFields' => $dos],
  ];
  if ($sansLogo) $j['logoText'] = $nom;
  if (gw_has_loc($shop)) {
    $m = gw_prox_msg($shop);
    $j['locations'] = [['latitude' => (float)$shop['lat'], 'longitude' => (float)$shop['lng'], 'relevantText' => $m !== '' ? $m : 'Votre carte ' . $nom . ' est prête.']];
  }
  return $j;
}

/* Archive ZIP sans compression : évite de dépendre de l'extension zip. */
function aw_zip(array $files): string {
  $out = ''; $dir = ''; [$h, $d] = [((int)date('H') << 11) | ((int)date('i') << 5), (((int)date('Y') - 1980) << 9) | ((int)date('n') << 5) | (int)date('j')];
  foreach ($files as $nom => $bin) {
    $base = pack('vvvvvVVVvv', 20, 0x0800, 0, $h, $d, crc32($bin), strlen($bin), strlen($bin), strlen($nom), 0);
    $dir .= "PK\x01\x02" . pack('v', 20) . $base . pack('vvvVV', 0, 0, 0, 0, strlen($out)) . $nom;
    $out .= "PK\x03\x04" . $base . $nom . $bin;
  }
  return $out . $dir . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($files), count($files), strlen($dir), strlen($out), 0);
}
/* Signature PKCS#7 détachée (binaire) du manifeste. */
function aw_sign(array $db, string $manifest): ?string {
  $c = aw_conf($db);
  if (!is_dir(AW_DIR)) @mkdir(AW_DIR, 0700, true);
  $in = tempnam(AW_DIR, 'm'); $out = tempnam(AW_DIR, 's'); $ca = tempnam(AW_DIR, 'w');
  file_put_contents($in, $manifest); file_put_contents($ca, AW_WWDR);
  $ok = openssl_pkcs7_sign($in, $out, $c['cert'], $c['key'], [], PKCS7_BINARY | PKCS7_DETACHED, $ca);
  $smime = $ok ? (string)file_get_contents($out) : '';
  @unlink($in); @unlink($out); @unlink($ca);
  if (!preg_match('/filename="smime\.p7s"\s*\R\R(.+?)\R\R?--/s', $smime, $m)) return null;
  $der = base64_decode(preg_replace('/\s+/', '', $m[1]), true);
  return $der !== false && $der !== '' ? $der : null;
}
function aw_build(array $db, array $shop, array $client, string $serial): ?string {
  $rw = $shop['rewards'] ?? []; $pts = (int)($client['points'] ?? 0);
  $but = (int)((next_reward($rw, $pts) ?? claimable($rw, $pts) ?? ['pts' => 10])['pts']);
  $tete = aw_entete($shop, 1);
  $f = ['pass.json' => json_encode(aw_pass_json($db, $shop, $client, $serial, $tete === null), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)];
  foreach ([1 => '', 2 => '@2x', 3 => '@3x'] as $k => $suf) {
    $ic = aw_logo($shop, 29 * $k) ?? (string)@file_get_contents(__DIR__ . '/icon-192.png');
    $f["icon$suf.png"] = $ic;
    $f["logo$suf.png"] = ($tete !== null ? ($k === 1 ? $tete : aw_entete($shop, $k)) : aw_logo($shop, 50 * $k)) ?? $ic;
    if ($k > 1 && ($st = aw_strip($shop, $pts, $but, $k))) $f["strip$suf.png"] = $st;
  }
  $man = json_encode(array_map('sha1', $f), JSON_UNESCAPED_SLASHES);
  $sig = aw_sign($db, $man);
  if ($sig === null) { error_log('Fidelo Apple Wallet : signature impossible ' . (openssl_error_string() ?: '')); return null; }
  return aw_zip($f + ['manifest.json' => $man, 'signature' => $sig]);
}

/* ---------------- iPhone inscrits ----------------
   c-<sha1(carte)>.json : {s:carte, at:dernier changement (ms), d:{iPhone:jeton}}
   d-<sha1(iPhone)>.json : {cards:[cartes]}
   Hors de db.json : un scan ne doit jamais attendre ni bloquer un iPhone. */
function aw_cf(string $serial): string { return AW_DIR . '/c-' . sha1($serial) . '.json'; }
function aw_df(string $dev): string { return AW_DIR . '/d-' . sha1($dev) . '.json'; }
function aw_ms(): int { return (int)(microtime(true) * 1000); }
function aw_register(string $dev, string $serial, string $tok): int {
  $L = db_lock('aw');
  $c = jread(aw_cf($serial)) ?? ['s' => $serial, 'at' => aw_ms(), 'd' => []];
  $neuf = !isset($c['d'][$dev]);
  $c['d'][$dev] = $tok;
  if (count($c['d']) > 6) $c['d'] = array_slice($c['d'], -6, null, true);
  $d = jread(aw_df($dev)) ?? ['cards' => []];
  if (!in_array($serial, $d['cards'], true)) $d['cards'][] = $serial;
  $ok = jwrite(aw_cf($serial), $c) && jwrite(aw_df($dev), $d);
  if ($L) flock($L, LOCK_UN);
  return $ok ? ($neuf ? 201 : 200) : 500;
}
function aw_unregister(string $dev, string $serial): void {
  $L = db_lock('aw');
  if ($c = jread(aw_cf($serial))) { unset($c['d'][$dev]); $c['d'] ? jwrite(aw_cf($serial), $c) : @unlink(aw_cf($serial)); }
  if ($d = jread(aw_df($dev))) {
    $d['cards'] = array_values(array_diff($d['cards'], [$serial]));
    $d['cards'] ? jwrite(aw_df($dev), $d) : @unlink(aw_df($dev));
  }
  if ($L) flock($L, LOCK_UN);
}
/* Cartes disparues : on oublie aussi les iPhone (RGPD). $cartes = tout de suite ;
   sinon (cron) celles absentes de l'index depuis plus de 30 jours. */
function aw_purge(?array $cartes = null): int {
  $n = 0; $idx = $cartes === null ? cards_load() : [];
  $l = $cartes !== null ? array_map('aw_cf', $cartes) : (glob(AW_DIR . '/c-*.json') ?: []);
  foreach ($l as $f) {
    $c = jread($f); if (!$c) continue;
    if ($cartes === null && (isset($idx[$c['s']]) || $c['at'] > aw_ms() - 30 * 86400000)) continue;
    foreach (array_keys($c['d']) as $dev) aw_unregister((string)$dev, $c['s']);
    @unlink($f); $n++;
  }
  return $n;
}

/* ---------------- prévenir les iPhone ----------------
   Après la réponse HTTP : le commerçant n'attend jamais Apple.
   $card = '*' : toutes les cartes du commerce (nom, couleur, cadeaux…). */
function aw_sync_later(string $shopId, string $card): void {
  if ($card === '' || !is_dir(AW_DIR)) return;
  if (!isset($GLOBALS['AW_Q'])) {
    $GLOBALS['AW_Q'] = [];
    register_shutdown_function(function () {
      if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
      elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
      try { aw_sync_run($GLOBALS['AW_Q']); } catch (Throwable $e) { error_log('Fidelo Apple Wallet : ' . $e->getMessage()); }
    });
  }
  $GLOBALS['AW_Q'][$shopId][$card] = true;
}
function aw_sync_run(array $q): int {
  $envois = [];
  foreach ($q as $sid => $cartes) {
    $db = db_load((string)$sid);
    if (!aw_on($db)) return 0;
    foreach ($db['shops'] as $s) {
      if ($s['id'] !== (string)$sid) continue;
      foreach ($s['clients'] ?? [] as $c) {
        $l = array_filter(array_merge([$c['card'] ?? ''], $c['alias'] ?? []));
        if (!isset($cartes['*']) && !array_filter($l, fn($x) => isset($cartes[$x]))) continue;
        foreach ($l as $serial) {
          if (!is_file(aw_cf($serial))) continue;
          $L = db_lock('aw');
          if ($f = jread(aw_cf($serial))) { $f['at'] = aw_ms();
            if (trim((string)($c['msg']['body'] ?? '')) !== '') $f['m'] = mb_substr(trim((string)$c['msg']['body']), 0, 500);
            jwrite(aw_cf($serial), $f);
            foreach ($f['d'] as $dev => $tok) $envois[] = [(string)$dev, $serial, $tok]; }
          if ($L) flock($L, LOCK_UN);
        }
      }
    }
  }
  return $envois ? aw_push($db, $envois) : 0;
}
/* Notification vide : l'iPhone vient ensuite chercher la carte à jour. */
function aw_push(array $db, array $envois): int {
  $c = aw_conf($db); $pem = tempnam(AW_DIR, 'k'); @chmod($pem, 0600);
  file_put_contents($pem, $c['cert'] . "\n" . $c['key']);
  $ok = 0;
  foreach (array_chunk($envois, 50) as $lot) {
    $mh = curl_multi_init(); $hs = [];
    curl_multi_setopt($mh, CURLMOPT_PIPELINING, CURLPIPE_MULTIPLEX);
    foreach ($lot as $e) {
      $ch = curl_init(AW_APNS . rawurlencode($e[2]));
      curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{}', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0, CURLOPT_SSLCERT => $pem, CURLOPT_PIPEWAIT => true,
        CURLOPT_HTTPHEADER => ['apns-topic: ' . $c['pass'], 'Content-Type: application/json']]);
      curl_multi_add_handle($mh, $ch); $hs[] = [$ch, $e];
    }
    do { $st = curl_multi_exec($mh, $act); if ($act) curl_multi_select($mh, 1); } while ($act && $st === CURLM_OK);
    foreach ($hs as [$ch, $e]) {
      $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $rep = (string)curl_multi_getcontent($ch);
      if ($code === 200) $ok++;
      elseif ($code === 410 || ($code === 400 && str_contains($rep, 'BadDeviceToken'))) aw_unregister($e[0], $e[1]);
      else error_log('Fidelo Apple Wallet : notification refusée ' . $code . ' ' . substr($rep, 0, 120) . curl_error($ch));
      curl_multi_remove_handle($mh, $ch); curl_close($ch);
    }
    curl_multi_close($mh);
  }
  @unlink($pem);
  return $ok;
}

/* ---------------- point d'entrée public ---------------- */
function aw_header_auth(): string {
  $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
  if ($h === '' && function_exists('getallheaders')) foreach (getallheaders() as $k => $v) if (strcasecmp($k, 'Authorization') === 0) $h = $v;
  return preg_match('/^ApplePass\s+(\S+)$/', trim((string)$h), $m) ? $m[1] : '';
}
function aw_envoyer(array $db, array $f, string $serial): void {
  $bin = aw_build($db, $f['shop'], $f['client'], $serial);
  if ($bin === null) { http_response_code(500); exit; }
  header('Content-Type: application/vnd.apple.pkpass');
  header('Content-Disposition: inline; filename="carte-fidelite.pkpass"');
  header('Content-Length: ' . strlen($bin));
  header('Cache-Control: no-store, private');
  header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
  echo $bin; exit;
}
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  $m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
  $p = (string)($_SERVER['PATH_INFO'] ?? '');
  $db = db_load();

  /* Bouton « Ajouter à Apple Wallet » de la carte du client. */
  if ($p === '' || $p === '/') {
    $card = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_GET['c'] ?? ''));
    if (!aw_live($db)) { http_response_code(404); exit; }
    $okr = rate_hit($db, 'aw:' . client_ip(), 60, 3600); db_save($db);
    if (!$okr) { http_response_code(429); exit; }
    $f = client_by_card($db, $card);
    if (!$f || !empty($f['client']['blank'])) { http_response_code(404); exit; }
    aw_envoyer($db, $f, $card);
  }

  /* Contrôle de la console : le serveur reçoit-il bien l'adresse et l'en-tête ? */
  if ($p === '/v1/ping') { header('Content-Type: text/plain'); exit(aw_header_auth() !== '' ? 'ok' : 'entete'); }
  if (!aw_on($db)) { http_response_code(503); exit; }
  $type = aw_conf($db)['pass'];
  $auth = fn(string $s): bool => hash_equals(aw_auth($db, $s), aw_header_auth());

  if ($p === '/v1/log' && $m === 'POST') {
    $l = json_decode((string)file_get_contents('php://input', false, null, 0, 4000), true)['logs'] ?? [];
    foreach (array_slice(is_array($l) ? $l : [], 0, 5) as $x) error_log('Fidelo Apple Wallet (iPhone) : ' . mb_substr(preg_replace('/[^\P{C}]+/u', ' ', (string)$x) ?? '', 0, 300));
    exit;
  }
  if (preg_match('#^/v1/passes/([^/]+)/([A-Za-z0-9_-]+)$#', $p, $x) && $m === 'GET') {
    if ($x[1] !== $type || !$auth($x[2])) { http_response_code(401); exit; }
    $f = client_by_card($db, $x[2]);
    if (!$f) { http_response_code(404); exit; }
    aw_envoyer($db, $f, $x[2]);
  }
  if (preg_match('#^/v1/devices/([A-Za-z0-9_-]{8,100})/registrations/([^/]+)(?:/([A-Za-z0-9_-]+))?$#', $p, $x) && $x[2] === $type) {
    [$dev, $serial] = [$x[1], $x[3] ?? ''];
    if ($serial === '' && $m === 'GET') {
      $since = (int)($_GET['passesUpdatedSince'] ?? 0); $l = []; $max = $since;
      foreach (jread(aw_df($dev))['cards'] ?? [] as $s) {
        $c = jread(aw_cf($s)); if (!$c || $c['at'] <= $since) continue;
        $l[] = $s; $max = max($max, (int)$c['at']);
      }
      if (!$l) { http_response_code(204); exit; }
      header('Content-Type: application/json'); header('Cache-Control: no-store');
      exit(json_encode(['serialNumbers' => $l, 'lastUpdated' => (string)$max]));
    }
    if ($serial !== '' && in_array($m, ['POST', 'DELETE'], true)) {
      if (!$auth($serial)) { http_response_code(401); exit; }
      if ($m === 'DELETE') { aw_unregister($dev, $serial); exit; }
      $tok = (string)(json_decode((string)file_get_contents('php://input', false, null, 0, 2000), true)['pushToken'] ?? '');
      if (!preg_match('/^[A-Fa-f0-9]{32,200}$/', $tok)) { http_response_code(400); exit; }
      if (!isset(cards_load()[$serial])) { http_response_code(404); exit; }
      http_response_code(aw_register($dev, $serial, $tok)); exit;
    }
  }
  http_response_code(404);
}
