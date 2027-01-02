<?php
/* ==================================================================
   Fidelo — Push Web (VAPID, PHP pur, sans payload chiffré).
   La notification part VIDE ; le service worker lit le texte via
   ?a=peek (identifié par le cookie fidelo_card du client). Gratuit.
   Actions : keygen (admin), send (admin), peek (SW du client).
   ================================================================== */
require __DIR__ . '/lib.php'; fidelo_session();
require __DIR__ . '/pushlib.php';
require __DIR__ . '/gwallet.php';   // cartes iPhone : le message y est affiché aussi

/* ---------------- routage ---------------- */
$a = $_GET['a'] ?? ($_POST['a'] ?? '');
/* on ne charge que ce dont l'action a besoin */
$cible = null;
$peekCard = '';
if ($a === 'peek') {
  /* le téléphone peut porter plusieurs cartes : on prend celle qui a un message en attente */
  $m = cards_load(); $mine = cookie_cards(); $peekCard = $mine[0] ?? ''; $dbp = $mine ? db_load() : [];
  foreach ($mine as $k) { $f = client_by_card($dbp, $k); if ($f && !empty($f['client']['notif'])) { $peekCard = $k; break; } }
  $cible = $m[$peekCard] ?? null;
}
elseif ($a === 'send') { $m = cards_load(); $cible = $m[preg_replace('/[^A-Za-z0-9_-]/','',$_POST['card'] ?? '')] ?? null; }
else { $cible = current_shop_id(); }   // simple ciblage ; le droit est vérifié plus bas (session_shop)
$LOCK = db_lock($cible);
$db = db_load($cible);

if ($a === 'peek') {
  // appelé par le SW du client — identifié par le cookie fidelo_card
  $card = $peekCard;
  foreach ($db['shops'] as $si => $s) foreach ($s['clients'] ?? [] as $ci => $c) {   // seul le commerce de la carte est chargé
    if (client_has_card($c, $card) && !empty($c['notif'])) {
      $n = $c['notif'];
      unset($db['shops'][$si]['clients'][$ci]['notif']);
      db_save($db);
      json_out($n);
    }
  }
  json_out(['title' => 'Fidelo', 'body' => 'Vous avez une nouveauté.']);
}

/* Jeton anti-CSRF : celui de la console (admin) ou celui de l'espace commerçant. */
function push_csrf_ok(bool $admin): bool {
  $sent = (string)($_SERVER['HTTP_X_CSRF'] ?? ($_POST['_csrf'] ?? ''));
  $tok = $admin ? (string)($_SESSION['acsrf'] ?? '') : (string)($_SESSION['csrf'] ?? '');
  return $tok !== '' && hash_equals($tok, $sent);
}

if ($a === 'keygen') {
  if (!admin_ok($db)) json_out(['ok' => false, 'error' => 'auth'], 401);
  if (!push_csrf_ok(true)) json_out(['ok' => false, 'error' => 'csrf'], 403);
  $pub = vapid_ensure($db);
  json_out($pub ? ['ok' => true, 'pub' => $pub] : ['ok' => false, 'error' => 'openssl']);
}

if ($a === 'send') {
  // réservé : admin OU commerçant connecté relançant SON client
  $card = preg_replace('/[^A-Za-z0-9_-]/', '', $_POST['card'] ?? '');
  $title = mb_substr(trim($_POST['title'] ?? 'Fidelo'), 0, 60);
  $body  = mb_substr(trim($_POST['body'] ?? ''), 0, 160);
  $ok = admin_ok($db) && push_csrf_ok(true);
  if (!$ok && ($sid = session_shop($db)['id'] ?? null) && push_csrf_ok(false)) {
    // le commerçant ne peut viser qu'un client de SON commerce
    $s = shop_ref($db, $sid);
    foreach (($s['clients'] ?? []) as $c) if (client_has_card($c, $card)) { $ok = true; break; }
  }
  if (!$ok) json_out(['ok' => false, 'error' => 'auth'], 401);
  if (empty($db['settings']['vapidPem'])) json_out(['ok' => false, 'error' => 'novapid'], 400);
  /* le lien de la notification mène TOUJOURS à la carte du client (jamais une
     adresse fournie par la requête : pas de redirection vers un site tiers) */
  json_out(push_to_card($db, $card, $title, $body ?: 'Un cadeau vous attend, revenez !', './carte.php?c=' . $card));
}

/* Message groupé : le commerçant envoie une notification à TOUS ses clients
   qui ont activé les notifications (canal gratuit). Session marchand + CSRF. */
if ($a === 'broadcast') {
  fidelo_session();
  $sid = session_shop($db)['id'] ?? null;
  if (!$sid) json_out(['ok' => false, 'error' => 'auth'], 401);
  $sent = $_SERVER['HTTP_X_CSRF'] ?? ($_POST['_csrf'] ?? '');
  if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)$sent)) json_out(['ok' => false, 'error' => 'csrf', 'csrf' => csrf_token()], 403);
  vapid_ensure($db);                         // clés créées automatiquement si absentes
  $title = mb_substr(trim($_POST['title'] ?? ''), 0, 60) ?: 'Fidelo';
  $body  = mb_substr(trim($_POST['body'] ?? ''), 0, 160);
  if ($body === '') json_out(['ok' => false, 'error' => 'empty'], 400);
  $segment = $_POST['segment'] ?? 'all';
  if (!in_array($segment, ['all', 'champions', 'fideles', 'nouveaux', 'endormis'], true)) $segment = 'all';
  $ref = &shop_ref($db, $sid);
  if (!$ref) json_out(['ok' => false, 'error' => 'auth'], 401);
  if (shop_readonly($db, $ref)) json_out(['ok' => false, 'error' => 'expired', 'message' => 'Compte suspendu : abonnez-vous pour envoyer des messages.'], 402);
  $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
  $t = now();
  /* Ciblage optionnel par segment (mêmes règles que l'onglet Statistiques). */
  $targetIds = null;
  if ($segment !== 'all') {
    $targetIds = [];
    foreach (real_clients($ref['clients']) as $c) if (client_segment($c, $t) === $segment) $targetIds[] = $c['id'];
  }
  /* 1) le message est déposé sur la carte des clients ciblés : même sans
        notification activée, il s'affiche dès qu'ils ouvrent leur carte. */
  $clients = shop_broadcast_set($ref, $title, $body, $targetIds);
  /* 2) notification push immédiate pour ceux qui l'ont activée. */
  $targets = 0; $sentN = 0;
  foreach ($ref['clients'] as $i => $c) {
    if ($targetIds !== null && !in_array($c['id'], $targetIds, true)) continue;
    if (empty($c['push'])) continue;
    $targets++;
    $ref['clients'][$i]['notif'] = ['title' => $title, 'body' => $body,
      'url' => ($base ?: '') . '/carte.php?c=' . $c['card'], 'at' => now()];
    $bad = [];
    foreach ($ref['clients'][$i]['push'] as $pk => $sub) {
      $code = push_one($db, $sub);
      if ($code === 404 || $code === 410) $bad[] = $pk; elseif ($code >= 200 && $code < 300) $sentN++;
    }
    foreach (array_reverse($bad) as $pk) array_splice($ref['clients'][$i]['push'], $pk, 1);
  }
  shop_broadcast_log($ref, $title, $body, $segment, $clients, $sentN);
  db_save($db);
  json_out(['ok' => true, 'clients' => $clients, 'targets' => $targets, 'sent' => $sentN, 'segment' => $segment]);
}

json_out(['ok' => false, 'error' => 'unknown'], 400);
