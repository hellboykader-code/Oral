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
/* Logo carré du commerce : le sien, sinon son écusson déjà dessiné par
   brand.php, sinon ses initiales. */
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
  $c = rgb($light); imagefill($im, 0, 0, imagecolorallocate($im, $c[0], $c[1], $c[2]));
  $f = __DIR__ . '/fonts/brand-bold.ttf';
  if (is_file($f) && function_exists('imagettftext')) {
    $m = monogram($shop['name']); $s = $n * 0.4; $b = imagettfbbox($s, 0, $f, $m);
    while ($b[2] - $b[0] > $n * 0.76 && $s > 6) { $s *= 0.93; $b = imagettfbbox($s, 0, $f, $m); }
    imagettftext($im, $s, 0, (int)(($n - ($b[2] - $b[0])) / 2 - $b[0]), (int)($n / 2 - ($b[1] + $b[7]) / 2), imagecolorallocate($im, 255, 255, 255), $f, $m);
  }
  return aw_png($im);
}
/* Bandeau : une pastille par point jusqu'au prochain cadeau (barre au-delà de 20). */
function aw_strip(array $shop, int $pts, int $but, int $k): ?string {
  if (!function_exists('imagecreatetruecolor')) return null;
  $W = 375 * $k; $H = 123 * $k; $im = imagecreatetruecolor($W, $H);
  [$d, $l] = brand_colors($shop); $a = rgb($d); $b = rgb($l);
  for ($x = 0; $x < $W; $x++) { $p = $x / $W;
    imageline($im, $x, 0, $x, $H, imagecolorallocate($im, (int)($a[0] + ($b[0] - $a[0]) * $p), (int)($a[1] + ($b[1] - $a[1]) * $p), (int)($a[2] + ($b[2] - $a[2]) * $p))); }
  $on = imagecolorallocate($im, 255, 255, 255); $off = imagecolorallocatealpha($im, 255, 255, 255, 92);
  $but = max(1, $but); $ok = min($pts, $but);
  if ($but <= 20) {
    $lig = $but > 10 ? 2 : 1; $col = (int)ceil($but / $lig);
    $pas = min(34 * $k, (int)(($W - 40 * $k) / $col)); $r = (int)($pas * 0.74); $dy = $r + 12 * $k;
    /* dessinées en double taille puis réduites : bords lisses */
    $G = imagecreatetruecolor($r * 2, $r * 2);
    for ($i = 0; $i < $but; $i++) {
      $L = intdiv($i, $col); $n = $L === 0 ? $col : $but - $col;
      $cx = (int)($W / 2 + (($i % $col) - ($n - 1) / 2) * $pas); $cy = (int)($H / 2 + ($L - ($lig - 1) / 2) * $dy);
      imagecopyresampled($G, $im, 0, 0, $cx - intdiv($r, 2), $cy - intdiv($r, 2), $r * 2, $r * 2, $r, $r);
      imagefilledellipse($G, $r, $r, $r * 2 - 2, $r * 2 - 2, $i < $ok ? $on : $off);
      imagecopyresampled($im, $G, $cx - intdiv($r, 2), $cy - intdiv($r, 2), 0, 0, $r, $r, $r * 2, $r * 2);
    }
  } else {
    $x0 = 28 * $k; $x1 = $W - 28 * $k; $h = 16 * $k; $y = intdiv($H, 2);
    $barre = function (int $fin, int $c) use ($im, $x0, $h, $y) {
      imagesetthickness($im, 1); imagealphablending($im, false);
      imagefilledrectangle($im, $x0, $y - intdiv($h, 2), $fin, $y + intdiv($h, 2), $c); imagealphablending($im, true);
    };
    $m = fn($v) => (int)($v + (255 - $v) * 0.28);
    $barre($x1, imagecolorallocate($im, $m($b[0]), $m($b[1]), $m($b[2])));
    if ($ok > 0) $barre((int)($x0 + ($x1 - $x0) * $ok / $but), $on);
  }
  return aw_png($im);
}

/* ---------------- la carte ---------------- */
function aw_rgb(string $hex): string { return 'rgb(' . implode(',', rgb($hex)) . ')'; }
function aw_pass_json(array $db, array $shop, array $client, string $serial): array {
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
  $dos[] = ['key' => 'conf', 'label' => 'Vos données', 'value' => 'Carte gérée par Fidelo pour ' . $nom . '. ' . aw_base() . '/confidentialite.php'];
  $qr = ['format' => 'PKBarcodeFormatQR', 'message' => 'FIDELO:' . $serial, 'messageEncoding' => 'iso-8859-1', 'altText' => $serial];
  $j = [
    'formatVersion' => 1, 'passTypeIdentifier' => $c['pass'], 'teamIdentifier' => $c['team'],
    'serialNumber' => $serial, 'organizationName' => $nom, 'description' => 'Carte de fidélité ' . $nom, 'logoText' => $nom,
    'webServiceURL' => aw_base() . '/applewallet.php', 'authenticationToken' => aw_auth($db, $serial),
    'sharingProhibited' => true,
    'backgroundColor' => aw_rgb(brand_colors($shop)[0]), 'foregroundColor' => 'rgb(255,255,255)', 'labelColor' => 'rgb(222,226,224)',
    'barcode' => $qr, 'barcodes' => [$qr],
    'storeCard' => [
      'headerFields' => [['key' => 'pts', 'label' => 'POINTS', 'value' => $pts, 'changeMessage' => 'Vous avez maintenant %@ point(s).', 'textAlignment' => 'PKTextAlignmentRight']],
      'primaryFields' => [], 'secondaryFields' => $sec, 'auxiliaryFields' => $aux, 'backFields' => $dos],
  ];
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
  $f = ['pass.json' => json_encode(aw_pass_json($db, $shop, $client, $serial), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)];
  foreach ([1 => '', 2 => '@2x', 3 => '@3x'] as $k => $suf) {
    $ic = aw_logo($shop, 29 * $k) ?? (string)@file_get_contents(__DIR__ . '/icon-192.png');
    $f["icon$suf.png"] = $ic;
    $f["logo$suf.png"] = aw_logo($shop, 50 * $k) ?? $ic;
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
