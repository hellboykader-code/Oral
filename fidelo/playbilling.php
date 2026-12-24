<?php
/* ==================================================================
   Fidelo — Google Play Billing (abonnements achetés dans l'app Android).

   - L'app achète un produit Play (fidelo_mensuel / fidelo_annuel =
     abonnements, fidelo_avie = achat unique) puis envoie le jeton
     d'achat à api.php?a=gplay_verify. Le serveur ne croit JAMAIS l'app :
     il interroge l'API Google Play Developer (androidpublisher) avec un
     compte de service, vérifie le produit, l'état et l'identifiant de
     compte masqué (sha256 du commerce), puis pose la même formule `plan`
     que Stripe, avec `billing = 'gplay'`.
   - Notifications en temps réel (RTDN, Google Cloud Pub/Sub → push vers
     playbilling.php?t=<secret>) : renouvellement, suspension, expiration,
     remboursement. Le contenu de la notification sert seulement à savoir
     QUEL jeton revérifier : l'état réel est toujours relu chez Google.
   - Exclusivité : un commerce abonné via Stripe ne peut pas acheter sur
     Google Play (et inversement, voir api.php stripe_checkout).
   Réglages (compte de service, nom du paquet) : console.php → « Google Play ».
   ================================================================== */
if (!function_exists('db_load')) require __DIR__ . '/lib.php';

const GP_SCOPE = 'https://www.googleapis.com/auth/androidpublisher';
const GP_TOKEN_URL = 'https://oauth2.googleapis.com/token';
const GP_API = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/';
const GP_PRODUCTS = [
  'fidelo_mensuel' => ['plan' => 'mensuel', 'type' => 'subs'],
  'fidelo_annuel'  => ['plan' => 'annuel',  'type' => 'subs'],
  'fidelo_avie'    => ['plan' => 'avie',    'type' => 'inapp'],
];

function gp_b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function gp_conf(array $db): array {
  $g = $db['settings']['gplay'] ?? [];
  $sa = is_array($g['sa'] ?? null) ? $g['sa'] : [];
  $ok = !empty($sa['client_email']) && !empty($sa['private_key']);
  return ['ok' => $ok, 'sa' => $sa, 'email' => (string)($sa['client_email'] ?? ''),
          'pkg' => (string)($g['pkg'] ?? 'site.fidelo.merchant'), 'hook' => (string)($g['hook'] ?? '')];
}
function gp_on(array $db): bool { return gp_conf($db)['ok']; }
/* Identifiant de compte masqué transmis à Google à l'achat (≤ 64 car.) :
   relie un achat à UN commerce sans exposer son identifiant. */
function gp_account_id(string $shopId): string { return hash('sha256', 'fidelo-gplay:' . $shopId); }
function gp_tok_key(string $purchaseToken): string { return sha1($purchaseToken); }

/* Jeton OAuth (compte de service, JWT RS256), mis en cache dans un fichier. */
function gp_token(array $db): ?string {
  $c = gp_conf($db);
  if (!$c['ok']) return null;
  $f = DATA_DIR . '/gplay-token.json';
  $cache = jread($f);
  if (is_array($cache) && ($cache['exp'] ?? 0) > now() + 60 && ($cache['who'] ?? '') === $c['email']) return $cache['v'];
  $h = gp_b64u(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
  $p = gp_b64u(json_encode(['iss' => $c['email'], 'scope' => GP_SCOPE, 'aud' => GP_TOKEN_URL, 'iat' => now(), 'exp' => now() + 3600]));
  if (!openssl_sign($h . '.' . $p, $sig, (string)$c['sa']['private_key'], OPENSSL_ALGO_SHA256)) return null;
  $ch = curl_init(GP_TOKEN_URL);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
    CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                                            'assertion' => $h . '.' . $p . '.' . gp_b64u($sig)])]);
  $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
  if (empty($r['access_token'])) return null;
  jwrite($f, ['v' => $r['access_token'], 'exp' => now() + (int)($r['expires_in'] ?? 3600), 'who' => $c['email']]);
  return $r['access_token'];
}

/* Appel REST. $path est relatif au paquet (ex. 'purchases/products/…'). */
function gp_api(array $db, string $method, string $path, ?array $payload = null): array {
  $tok = gp_token($db);
  if (!$tok) return ['code' => 0, 'body' => ['error' => 'token']];
  $ch = curl_init(GP_API . rawurlencode(gp_conf($db)['pkg']) . '/' . $path);
  $h = ['Authorization: Bearer ' . $tok];
  $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $method];
  if ($payload !== null || $method === 'POST') {
    $h[] = 'Content-Type: application/json';
    $o[CURLOPT_POSTFIELDS] = json_encode($payload ?? new stdClass());
  }
  $o[CURLOPT_HTTPHEADER] = $h;
  curl_setopt_array($ch, $o);
  $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  return ['code' => $code, 'body' => json_decode((string)$raw, true) ?: []];
}

function gp_time(?string $iso): int { $t = $iso ? strtotime($iso) : false; return $t ? (int)$t : 0; }

/* État réel d'un achat chez Google.
   → ['ok'=>bool, 'active'=>bool, 'hold'=>bool, 'pending'=>bool, 'acct'=>string,
      'acked'=>bool, 'exp'=>int, 'test'=>bool, 'error'=>string] */
function gp_check(array $db, string $productId, string $token): array {
  $def = GP_PRODUCTS[$productId] ?? null;
  if (!$def || !preg_match('/^[A-Za-z0-9._:-]{10,400}$/', $token)) return ['ok' => false, 'error' => 'input'];
  if ($def['type'] === 'subs') {
    $r = gp_api($db, 'GET', 'purchases/subscriptionsv2/tokens/' . rawurlencode($token));
    if ($r['code'] !== 200) return ['ok' => false, 'error' => 'http' . $r['code'], 'detail' => $r['body']['error']['message'] ?? ''];
    $b = $r['body']; $st = (string)($b['subscriptionState'] ?? '');
    $exp = 0; $match = false;
    foreach ($b['lineItems'] ?? [] as $li) if (($li['productId'] ?? '') === $productId) { $match = true; $exp = max($exp, gp_time($li['expiryTime'] ?? null)); }
    if (!$match) return ['ok' => false, 'error' => 'product'];
    $active = in_array($st, ['SUBSCRIPTION_STATE_ACTIVE', 'SUBSCRIPTION_STATE_IN_GRACE_PERIOD'], true)
           || ($st === 'SUBSCRIPTION_STATE_CANCELED' && $exp > now());     // résilié mais payé jusqu'à l'échéance
    return ['ok' => true, 'active' => $active,
      'hold' => in_array($st, ['SUBSCRIPTION_STATE_ON_HOLD', 'SUBSCRIPTION_STATE_PAUSED'], true),
      'pending' => $st === 'SUBSCRIPTION_STATE_PENDING', 'state' => $st,
      'acct' => (string)($b['externalAccountIdentifiers']['obfuscatedExternalAccountId'] ?? ''),
      'acked' => ($b['acknowledgementState'] ?? '') === 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED',
      'exp' => $exp, 'test' => isset($b['testPurchase']), 'linked' => (string)($b['linkedPurchaseToken'] ?? '')];
  }
  $r = gp_api($db, 'GET', 'purchases/products/' . rawurlencode($productId) . '/tokens/' . rawurlencode($token));
  if ($r['code'] !== 200) return ['ok' => false, 'error' => 'http' . $r['code'], 'detail' => $r['body']['error']['message'] ?? ''];
  $b = $r['body']; $ps = (int)($b['purchaseState'] ?? -1);   // 0 acheté, 1 annulé, 2 en attente
  return ['ok' => true, 'active' => $ps === 0, 'hold' => false, 'pending' => $ps === 2, 'state' => 'P' . $ps,
    'acct' => (string)($b['obfuscatedExternalAccountId'] ?? ''), 'acked' => (int)($b['acknowledgementState'] ?? 0) === 1,
    'exp' => 0, 'test' => (int)($b['purchaseType'] ?? -1) === 0, 'linked' => ''];
}

/* Accusé de réception (sinon Google rembourse automatiquement sous 3 jours). */
function gp_ack(array $db, string $productId, string $token): bool {
  $def = GP_PRODUCTS[$productId] ?? null; if (!$def) return false;
  $path = $def['type'] === 'subs'
    ? 'purchases/subscriptions/' . rawurlencode($productId) . '/tokens/' . rawurlencode($token) . ':acknowledge'
    : 'purchases/products/' . rawurlencode($productId) . '/tokens/' . rawurlencode($token) . ':acknowledge';
  $r = gp_api($db, 'POST', $path, []);
  return $r['code'] >= 200 && $r['code'] < 300;
}

/* Applique l'état Google à un commerce (référence modifiable).
   Retourne true si quelque chose a changé. */
function gp_apply(array &$s, string $productId, string $token, array $chk): bool {
  $avant = json_encode([$s['plan'] ?? '', $s['status'] ?? '', $s['billing'] ?? '', $s['gplayToken'] ?? '']);
  $courant = ($s['gplayToken'] ?? '') === $token || ($chk['linked'] ?? '') === ($s['gplayToken'] ?? '-');
  if ($chk['active']) {
    $s['plan'] = GP_PRODUCTS[$productId]['plan']; $s['status'] = 'active'; $s['billing'] = 'gplay';
    $s['gplayToken'] = $token; $s['gplayProduct'] = $productId; $s['gplayExp'] = (int)$chk['exp'];
    unset($s['impayeDepuis']);
  } elseif ($courant && $chk['hold']) {
    if (($s['status'] ?? '') !== 'impaye') $s['impayeDepuis'] = now();
    $s['status'] = 'impaye';
  } elseif ($courant && !$chk['pending']) {
    /* abonnement expiré/révoqué, ou achat (à vie compris) annulé/remboursé :
       retour RÉEL à la formule gratuite Découverte — statut « trial » (et NON
       « annule », qui verrouillerait la console via require_shop). Le commerçant
       garde l'accès à ses clients, peut exporter ses données et se réabonner ;
       au-delà de PLAN_FREE_MAX clients, le quota met en lecture seule après le
       délai de grâce (voir shop_readonly / quota_restant). */
    $s['plan'] = 'decouverte'; $s['status'] = 'trial'; $s['billing'] = '';
    unset($s['impayeDepuis'], $s['gplayToken'], $s['gplayProduct'], $s['gplayExp']);
  }
  return $avant !== json_encode([$s['plan'] ?? '', $s['status'] ?? '', $s['billing'] ?? '', $s['gplayToken'] ?? '']);
}

/* Suppression de compte : arrête le renouvellement de l'abonnement Play.
   (Un achat « à vie » n'a rien à résilier.) false = Google injoignable. */
function gp_cancel_shop(array $db, array $shop): bool {
  if (($shop['billing'] ?? '') !== 'gplay' || empty($shop['gplayToken'])) return true;
  $pid = (string)($shop['gplayProduct'] ?? '');
  if ((GP_PRODUCTS[$pid]['type'] ?? '') !== 'subs') return true;
  if (!gp_on($db)) return false;
  $r = gp_api($db, 'POST', 'purchases/subscriptions/' . rawurlencode($pid) . '/tokens/' . rawurlencode((string)$shop['gplayToken']) . ':cancel', []);
  return ($r['code'] >= 200 && $r['code'] < 300) || $r['code'] === 410;
}

/* ---------------- RTDN : notifications Google Play (Pub/Sub push) ---------------- */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  header('Content-Type: application/json');
  header('Cache-Control: no-store');
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('{}'); }
  $db0 = db_load();
  $c = gp_conf($db0);
  if (!$c['ok'] || $c['hook'] === '' || !hash_equals($c['hook'], (string)($_GET['t'] ?? ''))) { http_response_code(403); exit('{"ok":false}'); }
  $env = json_decode((string)file_get_contents('php://input'), true);
  $n = json_decode((string)base64_decode((string)($env['message']['data'] ?? ''), true), true);
  if (!is_array($n) || ($n['packageName'] ?? '') !== $c['pkg']) exit('{"ok":true,"ignored":1}');
  if (isset($n['testNotification'])) exit('{"ok":true,"test":1}');

  $token = ''; $pid = ''; $voided = false;
  if (isset($n['subscriptionNotification'])) { $token = (string)($n['subscriptionNotification']['purchaseToken'] ?? ''); $pid = (string)($n['subscriptionNotification']['subscriptionId'] ?? ''); }
  elseif (isset($n['oneTimeProductNotification'])) { $token = (string)($n['oneTimeProductNotification']['purchaseToken'] ?? ''); $pid = (string)($n['oneTimeProductNotification']['sku'] ?? ''); }
  elseif (isset($n['voidedPurchaseNotification'])) { $token = (string)($n['voidedPurchaseNotification']['purchaseToken'] ?? ''); $voided = true; }
  if ($token === '') exit('{"ok":true,"ignored":2}');

  $map = $db0['settings']['gplay']['tokens'] ?? [];
  $shopId = (string)($map[gp_tok_key($token)] ?? '');
  /* Achat pas encore validé par l'app : c'est gplay_verify qui le rattachera. */
  if ($shopId === '') exit('{"ok":true,"unknown":1}');
  if ($pid === '') { foreach ($db0['shops'] as $s0) if ($s0['id'] === $shopId) $pid = (string)($s0['gplayProduct'] ?? ''); }
  if (!isset(GP_PRODUCTS[$pid])) exit('{"ok":true,"ignored":3}');

  $chk = $voided ? ['ok' => true, 'active' => false, 'hold' => false, 'pending' => false, 'linked' => ''] : gp_check($db0, $pid, $token);
  if (!$chk['ok']) { http_response_code(500); exit('{"ok":false}'); }   // Pub/Sub retentera

  $LOCK = db_lock($shopId);
  $db = db_load();
  $s = &shop_ref($db, $shopId);
  if ($s && gp_apply($s, $pid, $token, $chk)) db_save($db);
  echo '{"ok":true}';
  exit;
}
