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

/* Un abonnement est une adresse fournie par le TÉLÉPHONE du client, et c'est
   notre serveur qui l'appelle : sans contrôle, on pouvait lui faire visiter
   n'importe quelle adresse interne (SSRF). Seuls les vrais services de
   notification des navigateurs sont acceptés. */
function push_endpoint_ok($u): bool {
  if (!is_string($u) || strlen($u) > 1000) return false;
  $p = parse_url($u);
  if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['pass'])
      || (isset($p['port']) && $p['port'] !== 443)) return false;
  return preg_match('/^(fcm\.googleapis\.com|jmt17\.google\.com|([a-z0-9\-]+\.)*push\.services\.mozilla\.com|([a-z0-9\-]+\.)+notify\.windows\.com|([a-z0-9\-]+\.)*push\.apple\.com)$/i', (string)($p['host'] ?? '')) === 1;
}
/* Ne garde que l'utile (adresse + 2 clés), jamais ce que le client ajoute. */
function push_sub_clean($s): ?array {
  if (!is_array($s) || !push_endpoint_ok($s['endpoint'] ?? null)) return null;
  $k = fn($n) => is_string($s['keys'][$n] ?? null) ? substr(preg_replace('/[^A-Za-z0-9_=+\/-]/', '', $s['keys'][$n]), 0, 200) : '';
  return ['endpoint' => $s['endpoint'], 'keys' => ['p256dh' => $k('p256dh'), 'auth' => $k('auth')]];
}

/* Envoie une notification VIDE à un abonnement (réveille le SW). */
function push_one(array $db, array $sub): int {
  if (!push_endpoint_ok($sub['endpoint'] ?? null)) return 410;   // abonnement douteux : à retirer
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
    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 8,
  ]);
  curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  return $code;
}

/* Envoie à un client (par carte) : stocke le message + push toutes ses souscriptions. */
function push_to_card(array &$db, string $card, string $title, string $body, string $url): array {
  foreach ($db['shops'] as $si => $s) foreach ($s['clients'] as $ci => $c) {
    if (client_has_card($c, $card)) {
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
