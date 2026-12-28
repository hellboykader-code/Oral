<?php
/* ==================================================================
   Fidelo — achats App Store (abonnements pris dans l'app iPhone).

   - L'app achète fidelo_mensuel / fidelo_annuel (abonnements) ou
     fidelo_avie (achat unique) puis envoie la transaction signée par Apple
     à api.php?a=apple_verify. Le serveur ne croit JAMAIS l'app : il vérifie
     la signature jusqu'à la racine Apple, l'application, le produit et le
     jeton de compte (propre au commerce), puis pose la même formule `plan`
     que Stripe, avec `billing = 'apple'`.
   - Notifications serveur App Store V2 (cette page, en POST) :
     renouvellement, impayé, expiration, remboursement. Même vérification.
   - Exclusivité : une seule source de paiement (Stripe, Google Play, Apple).
   Aucune clé secrète n'est nécessaire : tout repose sur la signature d'Apple.
   ================================================================== */
if (!function_exists('db_load')) require __DIR__ . '/lib.php';

const AS_BUNDLE = 'site.fidelo.merchant';
/* Empreinte SHA-256 de « Apple Root CA - G3 » (apple.com/certificateauthority) */
const AS_ROOT_FP = '63343abfb89a6a03ebb57e9b3f5fa7be7c4f5c756f3017b3a8c488c3653e9179';
const AS_PRODUCTS = [
  'fidelo_mensuel' => ['plan' => 'mensuel', 'type' => 'subs'],
  'fidelo_annuel'  => ['plan' => 'annuel',  'type' => 'subs'],
  'fidelo_avie'    => ['plan' => 'avie',    'type' => 'inapp'],
];

function as_b64d(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/')); }
function as_der2pem(string $b64): string { return "-----BEGIN CERTIFICATE-----\n" . chunk_split($b64, 64, "\n") . "-----END CERTIFICATE-----\n"; }

/* Vérifie un JWS signé par Apple et retourne son contenu (null si douteux). */
function as_jws(string $jws): ?array {
  $p = explode('.', $jws);
  if (count($p) !== 3 || strlen($jws) > 60000) return null;
  $h = json_decode(as_b64d($p[0]), true); $corps = json_decode(as_b64d($p[1]), true); $sig = as_b64d($p[2]);
  $x5 = $h['x5c'] ?? null;
  if (($h['alg'] ?? '') !== 'ES256' || !is_array($x5) || count($x5) !== 3 || !is_array($corps) || strlen($sig) !== 64) return null;
  $c = [];
  foreach (array_values($x5) as $b) { $x = is_string($b) ? @openssl_x509_read(as_der2pem($b)) : false; if (!$x) return null; $c[] = $x; }
  if (!hash_equals(AS_ROOT_FP, (string)openssl_x509_fingerprint($c[2], 'sha256'))) return null;
  if (openssl_x509_verify($c[0], $c[1]) !== 1 || openssl_x509_verify($c[1], $c[2]) !== 1) return null;
  /* marques posées par Apple sur les certificats dédiés à l'App Store */
  $i0 = openssl_x509_parse($c[0]); $i1 = openssl_x509_parse($c[1]);
  if (!isset($i0['extensions']['1.2.840.113635.100.6.11.1'], $i1['extensions']['1.2.840.113635.100.6.2.1'])) return null;
  /* une transaction ancienne reste signée par un certificat depuis expiré :
     la validité se juge à la date de signature */
  $t = (int)(($corps['signedDate'] ?? 0) / 1000);
  if ($t < 1 || $t > now() + 300) return null;
  foreach ([$i0, $i1] as $i) if ($t < (int)$i['validFrom_time_t'] || $t > (int)$i['validTo_time_t']) return null;
  /* signature brute r||s → DER */
  $ent = function (string $n): string { $n = ltrim($n, "\0"); if ($n === '' || ord($n[0]) > 127) $n = "\0" . $n; return "\x02" . chr(strlen($n)) . $n; };
  $rs = $ent(substr($sig, 0, 32)) . $ent(substr($sig, 32));
  if (openssl_verify($p[0] . '.' . $p[1], "\x30" . chr(strlen($rs)) . $rs, openssl_pkey_get_public($c[0]), OPENSSL_ALGO_SHA256) !== 1) return null;
  return $corps;
}

/* Achats de test (TestFlight, contrôleurs d'Apple) : acceptés sauf réglage
   contraire. Sans eux, Apple ne peut pas valider l'app. */
function as_test_ok(array $db): bool { return empty($db['settings']['apple']['sansTest']); }

/* Transaction vérifiée → état. $status = état d'abonnement donné par une
   notification (1 actif, 2 expiré, 3 impayé, 4 délai de grâce, 5 révoqué). */
function as_check(array $db, string $jws, ?int $status = null): array {
  $t = as_jws($jws);
  if (!$t) return ['ok' => false, 'error' => 'signature'];
  $pid = (string)($t['productId'] ?? ''); $def = AS_PRODUCTS[$pid] ?? null;
  $env = (string)($t['environment'] ?? '');
  if (($t['bundleId'] ?? '') !== AS_BUNDLE || !$def) return ['ok' => false, 'error' => 'product'];
  if ($env !== 'Production' && !($env === 'Sandbox' && as_test_ok($db))) return ['ok' => false, 'error' => 'env'];
  if (($t['inAppOwnershipType'] ?? 'PURCHASED') !== 'PURCHASED') return ['ok' => false, 'error' => 'product'];
  $exp = (int)(($t['expiresDate'] ?? 0) / 1000); $revoque = !empty($t['revocationDate']);
  if ($def['type'] === 'subs' && $status !== null) { $actif = in_array($status, [1, 4], true); $hold = $status === 3; }
  else { $actif = !$revoque && ($def['type'] === 'inapp' || $exp > now()); $hold = false; }
  return ['ok' => true, 'pid' => $pid, 'active' => $actif, 'hold' => $hold, 'exp' => $exp, 'revoque' => $revoque,
    'tx' => (string)($t['transactionId'] ?? ''), 'otx' => (string)($t['originalTransactionId'] ?? ''),
    'acct' => strtolower((string)($t['appAccountToken'] ?? '')), 'signe' => (int)$t['signedDate'], 'test' => $env !== 'Production'];
}

/* Applique l'état Apple à un commerce (référence modifiable). */
function as_apply(array &$s, array $c): bool {
  $vu = function () use (&$s) { return json_encode([$s['plan'] ?? '', $s['status'] ?? '', $s['billing'] ?? '', $s['appleTx'] ?? '', $s['appleExp'] ?? 0]); };
  $avant = $vu(); $courant = ($s['appleTx'] ?? '') === $c['otx'];
  if ($c['active']) {
    /* « à vie » n'est jamais rétrogradé par le renouvellement d'un ancien
       abonnement, et un paiement déjà pris ailleurs n'est pas remplacé */
    if (plan_of($s) === 'avie' && !$courant) return false;
    if (plan_illimite($s) && !in_array($s['billing'] ?? '', ['', 'apple'], true)) return false;
    $s['plan'] = AS_PRODUCTS[$c['pid']]['plan']; $s['status'] = 'active'; $s['billing'] = 'apple';
    $s['appleTx'] = $c['otx']; $s['appleProduct'] = $c['pid']; $s['appleTest'] = $c['test'];
    $s['appleExp'] = $courant ? max($c['exp'], (int)($s['appleExp'] ?? 0)) : $c['exp'];
    unset($s['impayeDepuis']);
  } elseif ($courant && $c['hold']) {
    if (($s['status'] ?? '') !== 'impaye') $s['impayeDepuis'] = now();
    $s['status'] = 'impaye';
  } elseif ($courant) {
    /* expiré ou remboursé : retour à Découverte, comme pour Google Play */
    $s['plan'] = 'decouverte'; $s['status'] = 'trial'; $s['billing'] = '';
    unset($s['impayeDepuis'], $s['appleTx'], $s['appleProduct'], $s['appleExp'], $s['appleTest']);
  }
  return $avant !== $vu();
}

/* Filet de sécurité (cron) : notifications perdues. Après l'échéance et le
   délai de grâce le plus long, on arrête ; l'app réactive toute seule un
   abonnement encore valable à la prochaine ouverture de « Nos offres ». */
function as_expire(array &$s): bool {
  if (($s['billing'] ?? '') !== 'apple' || plan_of($s) === 'avie') return false;
  if ((int)($s['appleExp'] ?? 0) > now() - 17 * 86400) return false;
  return as_apply($s, ['active' => false, 'hold' => false, 'otx' => (string)($s['appleTx'] ?? ''), 'pid' => (string)($s['appleProduct'] ?? '')]);
}

/* ---------------- notifications App Store (V2) ---------------- */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  header('Content-Type: application/json'); header('Cache-Control: no-store');
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('{}'); }
  $env = json_decode((string)file_get_contents('php://input', false, null, 0, 200000), true);
  $n = as_jws((string)($env['signedPayload'] ?? ''));
  if (!$n) { http_response_code(403); exit('{"ok":false}'); }
  $type = (string)($n['notificationType'] ?? ''); $jws = (string)($n['data']['signedTransactionInfo'] ?? '');
  $noter = function (string $x) { $L = db_lock(); $d = db_load(); $d['settings']['apple'] = ['vu' => now(), 'vuType' => $x] + ($d['settings']['apple'] ?? []); db_save($d); if ($L) flock($L, LOCK_UN); };
  if ($type === 'TEST') { $noter('TEST'); exit('{"ok":true,"test":1}'); }
  if (($n['data']['bundleId'] ?? '') !== AS_BUNDLE || $jws === '') exit('{"ok":true,"ignored":1}');
  $db0 = db_load();
  $c = as_check($db0, $jws, isset($n['data']['status']) ? (int)$n['data']['status'] : null);
  if (!$c['ok']) { error_log('Fidelo App Store : notification ' . $type . ' ignorée (' . $c['error'] . ')'); exit('{"ok":true,"ignored":2}'); }
  /* À quel commerce ? L'achat déjà rattaché, sinon son jeton de compte. */
  $sid = (string)($db0['settings']['appleTx'][$c['otx']]['s'] ?? '');
  if ($sid === '' && $c['acct'] !== '') foreach ($db0['shops'] as $o) if (apple_account_token((string)$o['id']) === $c['acct']) { $sid = (string)$o['id']; break; }
  if ($sid === '') exit('{"ok":true,"unknown":1}');

  $L = db_lock($sid);
  $db = db_load(); $m = $db['settings']['appleTx'][$c['otx']] ?? ['s' => $sid];
  /* Apple peut livrer dans le désordre : une notification plus ancienne que la
     dernière appliquée ne doit pas défaire l'état actuel. */
  $signe = (int)($n['signedDate'] ?? 0);
  if ($signe < (int)($m['n'] ?? 0)) exit('{"ok":true,"ancien":1}');
  $m['n'] = $signe;
  /* remboursé : l'ancienne preuve d'achat gardée par l'iPhone ne vaut plus rien */
  if ($c['revoque']) $m['r'] = array_slice(array_values(array_unique(array_merge($m['r'] ?? [], [$c['tx']]))), -20);
  elseif ($type === 'REFUND_REVERSED') $m['r'] = array_values(array_diff($m['r'] ?? [], [$c['tx']]));
  $db['settings']['appleTx'][$c['otx']] = $m;
  $s = &shop_ref($db, $sid);
  if ($s) as_apply($s, $c);
  if (!db_save($db)) { http_response_code(500); exit('{"ok":false}'); }
  echo '{"ok":true}';
  exit;
}
