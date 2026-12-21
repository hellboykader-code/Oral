<?php
/* ==================================================================
   Fidelo — fonctions Web Push (VAPID) partagées.
   Utilisées par push.php (routes) ET relance.php / cron.php (relance
   automatique des clients endormis). Aucun point d'entrée ici.
   ================================================================== */
require_once __DIR__ . '/lib.php';

function b64u_enc(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

/* Génère la paire VAPID (une fois), stockée dans settings. */
function vapid_keygen(array &$db): array {
  $res = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
  if (!$res) return ['ok' => false, 'error' => 'openssl'];
  openssl_pkey_export($res, $pem);
  $d = openssl_pkey_get_details($res);
  $pub = "\x04" . $d['ec']['x'] . $d['ec']['y'];
  $db['settings']['vapidPub']  = b64u_enc($pub);
  $db['settings']['vapidPriv'] = b64u_enc($d['ec']['d']);
  $db['settings']['vapidPem']  = $pem;
  db_save($db);
  return ['ok' => true, 'pub' => $db['settings']['vapidPub']];
}

/* Signature ES256 (DER -> r||s de 64 octets). */
function es256(string $data, string $pem): ?string {
  $key = openssl_pkey_get_private($pem);
  if (!$key) return null;
  if (!openssl_sign($data, $der, $key, OPENSSL_ALGO_SHA256)) return null;
  // DER SEQUENCE { INTEGER r, INTEGER s } -> r||s
  $off = 0;
  if (ord($der[$off++]) !== 0x30) return null;
  if (ord($der[$off]) & 0x80) $off += (ord($der[$off]) & 0x7f); $off++;
  $rs = '';
  for ($i = 0; $i < 2; $i++) {
    if (ord($der[$off++]) !== 0x02) return null;
    $len = ord($der[$off++]);
    $val = substr($der, $off, $len); $off += $len;
    $val = ltrim($val, "\x00");
    $val = str_pad($val, 32, "\x00", STR_PAD_LEFT);
    $rs .= $val;
  }
  return $rs;
}

/* Construit le JWT VAPID pour un endpoint donné. */
function vapid_jwt(array $db, string $endpoint): ?string {
  $p = parse_url($endpoint);
  $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
  $sub = 'mailto:' . ($db['settings']['adminEmail'] ?: 'contact@fidelo.fr');
  $head = b64u_enc(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
  $body = b64u_enc(json_encode(['aud' => $aud, 'exp' => now() + 12 * 3600, 'sub' => $sub]));
  $sig = es256($head . '.' . $body, $db['settings']['vapidPem'] ?? '');
  if ($sig === null) return null;
  return $head . '.' . $body . '.' . b64u_enc($sig);
}

/* Envoie une notification VIDE à un abonnement (réveille le SW). */
function push_one(array $db, array $sub): int {
  $jwt = vapid_jwt($db, $sub['endpoint']);
  if (!$jwt) return 0;
  $ch = curl_init($sub['endpoint']);
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
      'Authorization: vapid t=' . $jwt . ', k=' . $db['settings']['vapidPub'],
      'TTL: 3600',
      'Content-Length: 0',
    ],
    CURLOPT_TIMEOUT => 10,
  ]);
  curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  return $code;
}

/* Envoie à un client (par carte) : stocke le message + push toutes ses souscriptions. */
function push_to_card(array &$db, string $card, string $title, string $body, string $url): array {
  foreach ($db['shops'] as $si => $s) foreach ($s['clients'] as $ci => $c) {
    if (($c['card'] ?? '') === $card) {
      $db['shops'][$si]['clients'][$ci]['notif'] = ['title' => $title, 'body' => $body, 'url' => $url, 'at' => now()];
      $sent = 0; $bad = [];
      foreach (($c['push'] ?? []) as $k => $sub) {
        $code = push_one($db, $sub);
        if ($code === 404 || $code === 410) $bad[] = $k; elseif ($code >= 200 && $code < 300) $sent++;
      }
      foreach (array_reverse($bad) as $k) array_splice($db['shops'][$si]['clients'][$ci]['push'], $k, 1);
      db_save($db);
      return ['ok' => true, 'sent' => $sent];
    }
  }
  return ['ok' => false, 'error' => 'notfound'];
}
