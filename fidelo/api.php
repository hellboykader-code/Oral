<?php
/* ==================================================================
   Fidelo — API du commerçant (JSON, session, CSRF, multi-tenant).
   Toute action portant sur des clients est cloisonnée au commerce
   en SESSION : jamais un id de commerce venu de la requête.
   ================================================================== */
require __DIR__ . '/lib.php'; require __DIR__ . '/gwallet.php'; require __DIR__ . '/stripe.php'; require __DIR__ . '/compte.php'; require __DIR__ . '/lieu.php'; require __DIR__ . '/menu.php'; require __DIR__ . '/playbilling.php'; require __DIR__ . '/appstore.php'; require __DIR__ . '/relance.php'; require __DIR__ . '/kit.php';
fidelo_session();
/* Verrou et chargement limités AU commerce connecté : deux commerces
   différents ne s'attendent plus, et on ne lit pas les clients des autres. */
$SID_SESSION = current_shop_id();
$LOCK = db_lock($SID_SESSION);

$a = $_POST['a'] ?? ($_GET['a'] ?? '');

/* Actions publiques (pas encore connecté) : login / pin / me / WebAuthn. */
$public = ['login', 'pin', 'me', 'logout', 'wa_aopts', 'wa_auth', 'signup'];
if (!in_array($a, $public, true)) csrf_check();
elseif (in_array($a, ['login', 'pin', 'logout', 'wa_aopts', 'wa_auth', 'signup'], true)) csrf_check();

$db = db_load($SID_SESSION);

/* ---- helpers de réponse ---- */
function client_view(array $c, array $rewards): array {
  $nx = next_reward($rewards, (int)$c['points']);
  $cl = claimable($rewards, (int)$c['points']);
  return [
    'id'=>$c['id'],'name'=>$c['name'],'tel'=>$c['tel'] ?? '','card'=>$c['card'] ?? '',
    'points'=>(int)$c['points'],'visits'=>(int)$c['visits'],'last'=>(int)$c['last'],
    'bday'=>$c['bday'] ?? '',
    'next'=>$nx,'claim'=>$cl,
  ];
}

switch ($a) {

case 'me': {
  $s = session_shop($db);
  $dev = $_COOKIE['fidelo_dev'] ?? ''; $waReady = false;
  foreach ($db['shops'] as $sh) if (!empty($sh['devices'][$dev]['creds']) && device_valid($sh, $dev)) { $waReady = true; break; }
  json_out([
    'ok'=>true,
    'auth'=> (bool)$s,
    'deviceKnown'=> device_known($db),
    'waReady'=> $waReady,
    'csrf'=> csrf_token(),
    'shop'=> $s ? shop_public($s) : null,
  ]);
}

/* WebAuthn — options d'authentification (visage/empreinte) sur un appareil connu. */
case 'wa_aopts': {
  $dev = $_COOKIE['fidelo_dev'] ?? '';
  $shop = null; foreach ($db['shops'] as $sh) if (!empty($sh['devices'][$dev]['creds']) && device_valid($sh, $dev)) { $shop = $sh; break; }
  if (!$shop) json_out(['ok'=>false,'error'=>'nocred'],400);
  $chal = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
  $_SESSION['wa_chal'] = $chal;
  $allow = array_map(fn($cid)=>['id'=>$cid,'type'=>'public-key'], array_keys($shop['devices'][$dev]['creds']));
  json_out(['ok'=>true,'challenge'=>$chal,'rpId'=>wa_rpid(),'allow'=>$allow]);
}

/* WebAuthn — vérification de l'assertion → ouvre la session. */
case 'wa_auth': {
  $dev = $_COOKIE['fidelo_dev'] ?? '';
  $shop = null; foreach ($db['shops'] as $sh) if (!empty($sh['devices'][$dev]['creds']) && device_valid($sh, $dev)) { $shop = $sh; break; }
  if (!$shop) json_out(['ok'=>false,'error'=>'nocred'],400);
  if (!rate_hit($db, 'wa:' . $dev, 8, 900)) { db_save($db); json_out(['ok'=>false,'error'=>'locked'],429); }
  $cid  = (string)($_POST['id'] ?? '');
  $creds = $shop['devices'][$dev]['creds'];
  if (!isset($creds[$cid])) { db_save($db); json_out(['ok'=>false,'error'=>'badcred'],400); }
  $ok = wa_verify_assertion(
    (string)($_POST['authData'] ?? ''), (string)($_POST['clientData'] ?? ''),
    (string)($_POST['sig'] ?? ''), $creds[$cid]['pub'], (string)($_SESSION['wa_chal'] ?? '')
  );
  unset($_SESSION['wa_chal']);
  if (!$ok) { db_save($db); json_out(['ok'=>false,'error'=>'verify'],401); }
  rate_reset($db, 'wa:' . $dev);
  $vu = &shop_ref($db, $shop['id']);
  if ($vu) $vu['devices'][$dev]['at'] = now();      // appareil encore utilisé → prolongé, comme avec le code
  shop_session_open($shop, $dev);
  db_save($db);
  json_out(['ok'=>true,'shop'=>shop_public($shop),'csrf'=>csrf_token()]);
}

case 'login': {
  $r = auth_login($db, (string)($_POST['email'] ?? ''), (string)($_POST['pass'] ?? ''));
  if (!$r['ok']) json_out($r, $r['error']==='ratelimit'?429:401);
  $r['csrf'] = csrf_token();
  json_out($r);
}

case 'pin': {
  $r = auth_pin($db, (string)($_POST['pin'] ?? ''));
  if (!$r['ok']) json_out($r, $r['error']==='locked'?429:401);
  $r['csrf'] = csrf_token();
  json_out($r);
}

/* Création de compte commerçant depuis l'app (même logique qu'inscription.php,
   mais réponse JSON propre — ouvre la session directement, comme login). */
case 'signup': {
  if (!rate_hit($db, 'signup:' . client_ip(), 8, 3600)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  if (($db['settings']['signupOpen'] ?? true) === false) { db_save($db); json_out(['ok'=>false,'error'=>'closed'],403); }
  $codePromo = promo_norm((string)($_POST['promo'] ?? ''));
  $codeParr  = promo_norm((string)($_POST['p'] ?? ''));
  /* owner/placeId facultatifs ici (les anciennes versions de l'app ne les
     envoient pas) ; placeId = uniquement un lieu cherché dans CETTE session. */
  $r = shop_create($db, [
    'owner' => $_POST['owner'] ?? '', 'place' => places_pick((string)($_POST['placeId'] ?? '')),
    'name' => $_POST['name'] ?? '', 'type' => $_POST['type'] ?? 'Commerce',
    'city' => $_POST['city'] ?? '', 'email' => $_POST['email'] ?? '',
    'pass' => $_POST['pass'] ?? '', 'pin' => $_POST['pin'] ?? '',
  ]);
  if (!$r['ok']) { db_save($db); json_out(['ok'=>false,'error'=>$r['error']],400); }
  if ($codePromo !== '') promo_apply($db, $r['id'], $codePromo);
  if ($codeParr !== '')  parrain_link($db, $r['id'], $codeParr);
  db_save($db);
  $login = auth_login($db, mb_strtolower(trim((string)$_POST['email'])), (string)$_POST['pass']);
  $login['csrf'] = csrf_token();
  json_out($login);
}

case 'logout': {
  auth_logout();
  json_out(['ok'=>true, 'csrf'=>csrf_token()]);   // jeton de la nouvelle session : on peut se reconnecter ou s'inscrire aussitôt
}

/* ------------- à partir d'ici : connexion obligatoire ------------- */
}

$shop = require_shop($db);      // 401 si non connecté / 403 si suspendu
$sid  = $shop['id'];
$ref  = &shop_ref($db, $sid);   // référence modifiable, cloisonnée

/* Abonnement terminé depuis plus que le délai de grâce : l'espace reste
   consultable (le commerçant voit ses clients) mais plus rien ne s'ajoute.
   Il ne perd RIEN, il ne peut simplement plus travailler avec l'outil. */
if (shop_readonly($db, $ref)
    && in_array($a, ['add_point','adjust','redeem','client_add','client_edit','client_del',
                     'dedup','rewards_set','trash_restore','relance','blank_batch','blank_activate'], true)) {
  json_out(['ok'=>false,'error'=>'expired',
    'message'=>quota_suspendu($ref)
      ? "Compte suspendu : votre mois offert est terminé. Vos clients et leurs points sont conservés — abonnez-vous pour reprendre."
      : "Votre abonnement Fidelo est arrêté. Vos clients et leurs points sont conservés — réactivez pour reprendre."], 402);
}

switch ($a) {

/* WebAuthn — options d'ENREGISTREMENT (activer le visage après connexion). */
case 'wa_ropts': {
  $dev = $_COOKIE['fidelo_dev'] ?? '';
  if (!device_valid($ref, $dev)) json_out(['ok'=>false,'error'=>'nodevice'],400);
  $chal = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
  $_SESSION['wa_chal'] = $chal;
  /* Identifiant propre à CET appareil : avec le même pour tous, activer le Mac
     remplaçait la clé de l'iPhone dans le trousseau iCloud (et l'inverse). */
  json_out(['ok'=>true,'challenge'=>$chal,'rpId'=>wa_rpid(),
    'deja'=>!empty($ref['devices'][$dev]['creds']),
    'userId'=>rtrim(strtr(base64_encode(hash('sha256', $sid . '|' . $dev, true)), '+/', '-_'), '='),
    'userName'=>$ref['email']]);
}
/* Retire le visage / l'empreinte de cet appareil (le code continue de marcher). */
case 'wa_off': {
  $dev = $_COOKIE['fidelo_dev'] ?? '';
  if (!empty($ref['devices'][$dev])) { unset($ref['devices'][$dev]['creds']); db_save($db); }
  json_out(['ok'=>true]);
}
/* WebAuthn — enregistre la clé (visage/empreinte) sur l'appareil de confiance courant. */
case 'wa_reg': {
  $dev = $_COOKIE['fidelo_dev'] ?? '';
  if (empty($ref['devices'][$dev])) json_out(['ok'=>false,'error'=>'nodevice'],400);
  // vérifier le clientDataJSON de création (type, challenge, origin)
  $cd = json_decode(base64_decode((string)($_POST['clientData'] ?? '')), true);
  if (!is_array($cd) || ($cd['type'] ?? '') !== 'webauthn.create'
      || !hash_equals((string)($_SESSION['wa_chal'] ?? ''), (string)($cd['challenge'] ?? ''))
      || ($cd['origin'] ?? '') !== wa_origin()) json_out(['ok'=>false,'error'=>'clientdata'],400);
  unset($_SESSION['wa_chal']);
  $cid = (string)($_POST['id'] ?? '');
  $pub = (string)($_POST['pub'] ?? '');
  if ($cid === '' || $pub === '' || !base64_decode($pub, true)) json_out(['ok'=>false,'error'=>'badkey'],400);
  $ref['devices'][$dev]['creds'] = $ref['devices'][$dev]['creds'] ?? [];
  $ref['devices'][$dev]['creds'][$cid] = ['pub'=>$pub, 'at'=>now()];
  db_save($db);
  json_out(['ok'=>true]);
}

case 'home': {
  jour_reset($ref);
  /* repère propre à « home » : today.day avance aussi avec un scan ou un point NFC,
     et les cadeaux d'anniversaire du jour étaient alors oubliés */
  $dayChanged = ($ref['jourHome'] ?? '') !== $ref['today']['day'];
  if ($dayChanged) $ref['jourHome'] = $ref['today']['day'];
  if ($dayChanged && !empty($ref['corbeille']))      // corbeille : 30 jours, même sans nouvelle suppression
    $ref['corbeille'] = array_values(array_filter($ref['corbeille'], fn($x) => (now() - (int)($x['_supprime'] ?? 0)) < 30 * 86400));
  if ($dayChanged && !shop_readonly($db, $ref)) bday_gifts_process($ref, now());   // cadeaux anniversaire, au plus une fois/jour
  $clients = real_clients($ref['clients']);
  usort($clients, fn($x,$y)=>$y['last']-$x['last']);
  $feed = array_map(fn($c)=>client_view($c,$ref['rewards']), array_slice($clients,0,5));
  if ($dayChanged) db_save($db);   // écrit seulement au changement de jour
  if ($dayChanged) daily_auto($db, $sid, now());   // relance des clients endormis + rapport mensuel (idempotent, cf. cron.php)
  $inboxUnread = count(array_filter($ref['inbox'] ?? [], fn($m)=>empty($m['read'])));
  $annUnread = count(array_filter($db['settings']['announcements'] ?? [],
    fn($a)=>($a['at'] ?? 0) > ($ref['annReadAt'] ?? 0)));
  json_out(['ok'=>true,'today'=>$ref['today'],'goal'=>$ref['goal'],
    'nClients'=>count($clients),'feed'=>$feed,'inboxUnread'=>$inboxUnread,'annUnread'=>$annUnread,
    'quota'=>quota_restant($ref, count($clients)), 'freeMax'=>PLAN_FREE_MAX]);
}

case 'clients': {
  $q = mb_strtolower(trim($_POST['q'] ?? ''));
  $qd = preg_replace('/\D/', '', $q); // recherche par numéro de téléphone
  $list = array_filter(real_clients($ref['clients']), fn($c)=>
    $q==='' || mb_strpos(mb_strtolower($c['name']),$q)!==false || mb_strpos(mb_strtolower($c['id']),$q)!==false
    || ($qd!=='' && strlen($qd)>=3 && mb_strpos(preg_replace('/\D/','',$c['tel']??''),$qd)!==false));
  usort($list, fn($x,$y)=>$y['last']-$x['last']);
  json_out(['ok'=>true,'clients'=>array_map(fn($c)=>client_view($c,$ref['rewards']),array_values($list))]);
}

case 'client_get': {
  $c = &client_ref($ref, (string)($_POST['cid'] ?? ''));
  if (!$c) json_out(['ok'=>false,'error'=>'notfound'],404);
  json_out(['ok'=>true,'client'=>client_view($c,$ref['rewards'])]);
}

case 'client_add': {
  $q = quota_restant($ref, count(real_clients($ref['clients'])));
  if ($q !== null && $q <= 0) json_out(['ok'=>false,'error'=>'quota','max'=>PLAN_FREE_MAX,
    'message'=>"Vous avez déjà ".PLAN_FREE_MAX." clients, le maximum pendant le mois offert. Choisissez une formule pour en ajouter — vos clients actuels restent intacts."], 402);
  $name = mb_substr(trim($_POST['name'] ?? ''), 0, 50);
  if ($name==='') json_out(['ok'=>false,'error'=>'name'],400);
  $tel = mb_substr(trim($_POST['tel'] ?? ''), 0, 30);
  $bday = bday_norm((string)($_POST['bday'] ?? ''));
  if ($bday === null) json_out(['ok'=>false,'error'=>'bday'],400);
  // anti-doublon : si un client identique existe déjà, on le renvoie (pas de 2e carte)
  $dup = client_find_existing($ref, $name, $tel);
  if ($dup) json_out(['ok'=>true,'client'=>client_view($dup,$ref['rewards']),'existing'=>true]);
  $c = ['id'=>'F'.rid(6),'name'=>$name,'tel'=>$tel!==''?$tel:'—','points'=>0,'visits'=>0,
        'last'=>now(),'card'=>unique_card($db),'push'=>[],'created'=>now()];
  if ($bday !== '') $c['bday'] = $bday;
  $ref['clients'][] = $c;
  db_save($db);
  json_out(['ok'=>true,'client'=>client_view($c,$ref['rewards'])]);
}

/* Passer à une formule payante : renvoie l'URL Stripe Checkout du commerce
   en session. Le plan n'est activé qu'à la confirmation du paiement,
   par stripe-webhook.php — jamais côté client. */
case 'stripe_checkout': {
  $plan = $_POST['plan'] ?? '';
  if (!in_array($plan, ['mensuel','annuel','avie'], true)) json_out(['ok'=>false,'error'=>'plan'],400);
  /* Exclusivité : un abonnement pris sur Google Play se gère sur Google Play. */
  if (in_array($ref['billing'] ?? '', ['gplay','apple'], true) && plan_illimite($ref)) json_out(['ok'=>false,'error'=>$ref['billing']]);
  if (!st_on($db)) json_out(['ok'=>false,'error'=>'stripe_off']);
  if (plan_of($ref) === 'avie') json_out(['ok'=>false,'error'=>'deja']);
  /* Déjà abonné (mensuel/annuel) : changer de rythme passe par le portail,
     seul le passage à vie ouvre un nouveau paiement (l'abonnement est alors
     résilié automatiquement par le webhook). */
  if (in_array(plan_of($ref), ['mensuel','annuel'], true) && $plan !== 'avie') json_out(['ok'=>false,'error'=>'portal_needed']);
  $r = st_checkout_url($db, $ref, $plan);
  json_out($r, $r['ok']?200:500);
}

/* Achat Google Play validé côté serveur (jamais sur la seule parole de l'app). */
case 'gplay_verify': {
  $pid = (string)($_POST['productId'] ?? ''); $tok = (string)($_POST['token'] ?? '');
  if (!isset(GP_PRODUCTS[$pid])) json_out(['ok'=>false,'error'=>'product'],400);
  if (!gp_on($db)) json_out(['ok'=>false,'error'=>'gplay_off']);
  if (!rate_hit($db, 'gpv:' . $sid, 30, 3600)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  /* Exclusivité : déjà abonné par carte bancaire (Stripe) sur le site. */
  if (in_array($ref['billing'] ?? '', ['stripe','apple'], true) && plan_illimite($ref)) { db_save($db); json_out(['ok'=>false,'error'=>$ref['billing']]); }
  $chk = gp_check($db, $pid, $tok);
  if (!$chk['ok']) { db_save($db); json_out(['ok'=>false,'error'=>'check','detail'=>$chk['error']],502); }
  if ($chk['acct'] !== gp_account_id($sid)) { db_save($db); json_out(['ok'=>false,'error'=>'account'],403); }
  $k = gp_tok_key($tok);
  $map = $db['settings']['gplay']['tokens'] ?? [];
  if (isset($map[$k]) && $map[$k] !== $sid) { db_save($db); json_out(['ok'=>false,'error'=>'used'],409); }
  if ($chk['pending']) { db_save($db); json_out(['ok'=>false,'error'=>'pending']); }
  if (!$chk['active']) { db_save($db); json_out(['ok'=>false,'error'=>'inactive']); }
  $ancien = $ref;
  $db['settings']['gplay']['tokens'][$k] = $sid;
  gp_apply($ref, $pid, $tok, $chk);
  db_save($db);
  if (!$chk['acked']) gp_ack($db, $pid, $tok);
  /* Passage d'un abonnement Play à l'achat « à vie » : on arrête l'ancien. */
  if ($pid === 'fidelo_avie' && ($ancien['gplayToken'] ?? '') !== '' && ($ancien['gplayToken'] ?? '') !== $tok) gp_cancel_shop($db, $ancien);
  json_out(['ok'=>true, 'shop'=>shop_public($ref)]);
}

/* Achat App Store : transaction signée par Apple, vérifiée ici. */
case 'apple_verify': {
  if (!rate_hit($db, 'apv:' . $sid, 40, 3600)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  if (in_array($ref['billing'] ?? '', ['stripe','gplay'], true) && plan_illimite($ref)) { db_save($db); json_out(['ok'=>false,'error'=>$ref['billing']]); }
  $chk = as_check($db, (string)($_POST['jws'] ?? ''));
  if (!$chk['ok']) { db_save($db); json_out(['ok'=>false,'error'=>'check','detail'=>$chk['error']],400); }
  $m = $db['settings']['appleTx'][$chk['otx']] ?? null;
  if ($m && $m['s'] !== $sid) { db_save($db); json_out(['ok'=>false,'error'=>'used'],409); }
  /* Sans jeton (réabonnement depuis les réglages de l'iPhone) : accepté, la
     preuve d'achat signée suffit et l'achat se rattache à ce commerce. */
  if ($chk['acct'] !== '' && $chk['acct'] !== apple_account_token($sid)) { db_save($db); json_out(['ok'=>false,'error'=>'account'],403); }
  if (!$chk['active'] || in_array($chk['tx'], $m['r'] ?? [], true)) { db_save($db); json_out(['ok'=>false,'error'=>'inactive']); }
  $abo = in_array(plan_of($ref), ['mensuel','annuel'], true) && ($ref['billing'] ?? '') === 'apple';
  $db['settings']['appleTx'][$chk['otx']] = ($m ?? []) + ['s'=>$sid];
  as_apply($ref, $chk);
  db_save($db);
  /* Apple n'autorise pas le serveur à résilier : l'app invite à le faire. */
  json_out(['ok'=>true, 'shop'=>shop_public($ref), 'resilier'=>$abo && $chk['pid'] === 'fidelo_avie']);
}

/* Kit comptoir (bien physique, paiement unique Stripe — aussi depuis l'app :
   hors facturation Google Play/Apple). La commande n'existe qu'après le
   webhook signé ; ici on ne fait qu'ouvrir la page de paiement. */
case 'kit_checkout': {
  $dl = (string)($_POST['dl'] ?? '');
  if (!in_array($dl, ['livraison','retrait'], true)) json_out(['ok'=>false,'error'=>'dl'],400);
  if (!st_on($db)) json_out(['ok'=>false,'error'=>'stripe_off']);
  $k = kit_last($ref);
  if ($k && empty($_POST['encore'])) json_out(['ok'=>false,'error'=>'deja','kit'=>kit_public($ref)]);
  if (!rate_hit($db, 'kit:' . $sid, 10, 3600)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  db_save($db);
  $r = kit_checkout_url($db, $ref, $dl);
  json_out($r, $r['ok']?200:500);
}

case 'stripe_portal': {
  if (!st_on($db)) json_out(['ok'=>false,'error'=>'stripe_off']);
  $r = st_portal_url($db, $ref);
  json_out($r);
}

/* Cartes vierges pré-imprimées : un lot de N cartes QR sans client, à coller
   sur des supports physiques et distribuer au comptoir. Cloisonnées au quota
   comme n'importe quel client (une carte imprimée = une place réservée). */
case 'blank_batch': {
  $n = max(1, min(200, (int)($_POST['n'] ?? 0)));
  $q = quota_restant($ref, count(real_clients($ref['clients'])));
  if ($q !== null) $n = min($n, $q);
  if ($n <= 0) json_out(['ok'=>false,'error'=>'quota','max'=>PLAN_FREE_MAX,
    'message'=>"Vous avez déjà ".PLAN_FREE_MAX." clients, le maximum pendant le mois offert. Choisissez une formule pour imprimer plus de cartes."], 402);
  $made = []; $seen = [];
  for ($i = 0; $i < $n; $i++) {
    do { $token = tok(8); } while (card_taken($token) || isset($seen[$token]));
    $seen[$token] = true;
    $c = ['id'=>'F'.rid(6),'name'=>'','tel'=>'','points'=>0,'visits'=>0,'last'=>0,
          'card'=>$token,'push'=>[],'created'=>0,'blank'=>true];
    $ref['clients'][] = $c;
    $made[] = ['id'=>$c['id'],'card'=>$token];
  }
  db_save($db);
  json_out(['ok'=>true,'cards'=>$made]);
}

/* Active une carte vierge : le commerçant scanne le QR d'une carte déjà
   imprimée et remise à un client, puis saisit son nom. Compte comme sa
   première visite (le geste physique de la remise = premier point). */
case 'blank_activate': {
  $card = trim($_POST['card'] ?? '');
  $c = null;
  foreach ($ref['clients'] as $i=>$cc) if (($cc['card']??'')===$card && !empty($cc['blank'])) { $c=&$ref['clients'][$i]; break; }
  if (!$c) json_out(['ok'=>false,'error'=>'notfound'],404);
  $q = quota_restant($ref, count(real_clients($ref['clients'])));
  if ($q !== null && $q <= 0) json_out(['ok'=>false,'error'=>'quota','max'=>PLAN_FREE_MAX,
    'message'=>"Vous avez déjà ".PLAN_FREE_MAX." clients, le maximum pendant le mois offert. Choisissez une formule pour en ajouter — vos clients actuels restent intacts."], 402);
  $name = mb_substr(trim($_POST['name'] ?? ''), 0, 50);
  if ($name==='') json_out(['ok'=>false,'error'=>'name'],400);
  $tel = mb_substr(trim($_POST['tel'] ?? ''), 0, 30);
  unset($c['blank']);
  $c['name'] = $name; $c['tel'] = $tel !== '' ? $tel : '—';
  $c['points'] = 1; $c['visits'] = 1; $c['last'] = now(); $c['created'] = now();
  jour_reset($ref); $ref['today']['pts']++;
  $ref['events'][] = ['at'=>now(),'type'=>'point','cid'=>$c['id']];
  if (count($ref['events'])>400) $ref['events']=array_slice($ref['events'],-400);
  db_save($db);
  gw_sync_later($sid, (string)($c['card'] ?? ''));
  json_out(['ok'=>true,'client'=>client_view($c,$ref['rewards'])]);
}

/* Fusion des doublons : regroupe par téléphone normalisé, garde la fiche la
   plus ancienne, additionne points/visites, fusionne push. Les cartes vierges
   n'ont pas de téléphone : elles restent à part, jamais fusionnées. */
case 'dedup': {
  $blanks = array_filter($ref['clients'], fn($c)=>!empty($c['blank']));
  $groups = []; $solo = [];
  foreach (real_clients($ref['clients']) as $c) {
    $tn = norm_tel($c['tel'] ?? '');
    if (strlen($tn) >= 9) $groups['T:' . $tn][] = $c;   // fusion SEULEMENT par téléphone fiable
    else $solo[] = $c;                                   // sans téléphone → jamais fusionné (sécurité)
  }
  $merged = 0; $out = $solo;
  foreach ($groups as $g) {
    if (count($g) === 1) { $out[] = $g[0]; continue; }
    usort($g, fn($a,$b)=>($a['created']??0)-($b['created']??0));
    $base = $g[0];
    for ($i=1;$i<count($g);$i++) {
      $base['points'] += (int)$g[$i]['points'];
      $base['visits'] += (int)$g[$i]['visits'];
      $base['last']    = max($base['last'], $g[$i]['last']);
      if (!empty($g[$i]['push'])) $base['push'] = array_slice(array_merge($base['push'] ?? [], $g[$i]['push']), -3);
      // ⭐ on GARDE l'ancienne carte comme alias : le QR déjà imprimé, ajouté
      //    au Wallet ou à l'écran d'accueil du client continue de fonctionner.
      //    Les alias de la fiche absorbée (fusion précédente) suivent aussi.
      $base['alias'] = array_values(array_unique(array_filter(array_merge(
        $base['alias'] ?? [], [$g[$i]['card'] ?? ''], $g[$i]['alias'] ?? []))));
      $merged++;
    }
    $out[] = $base;
  }
  $ref['clients'] = array_merge($out, array_values($blanks));
  db_save($db);
  json_out(['ok'=>true,'merged'=>$merged,'nClients'=>count($out)]);
}

/* ⭐ ANTI-FRAUDE : le point est ajouté côté serveur, par le commerçant
   connecté, uniquement pour un client de SON commerce. */
case 'add_point': {
  if (!rate_hit($db,'scan:'.$sid,120,60)) json_out(['ok'=>false,'error'=>'ratelimit'],429);
  $card = trim($_POST['card'] ?? '');
  $cid  = trim($_POST['cid'] ?? '');
  $c = null;
  foreach ($ref['clients'] as $i=>$cc) {
    if (($cid!=='' && $cc['id']===$cid) || ($card!=='' && client_has_card($cc, $card))) { $c=&$ref['clients'][$i]; break; }
  }
  if (!$c) json_out(['ok'=>false,'error'=>'notfound'],404);
  /* Carte vierge pas encore remise à un client : on ne crédite rien tant
     qu'elle n'a pas de nom (voir blank_activate). */
  if (!empty($c['blank'])) json_out(['ok'=>false,'error'=>'blank','card'=>$c['card']],409);

  /* Anti double-scan : le même client crédité deux fois en quelques secondes,
     c'est presque toujours une erreur (deux employés, ou un double appui).
     On refuse en silence, sauf si le commerçant confirme (force=1). */
  $depuis = now() - (int)($c['last'] ?? 0);
  if ($depuis < 90 && (int)($c['visits'] ?? 0) > 0 && empty($_POST['force'])) {
    json_out(['ok'=>false,'error'=>'recent','seconds'=>$depuis,
      'client'=>client_view($c,$ref['rewards'])], 409);
  }

  $before = claimable($ref['rewards'], (int)$c['points']);
  $c['points']++; $c['visits']++; $c['last']=now();
  jour_reset($ref); $ref['today']['pts']++;
  $ref['events'][] = ['at'=>now(),'type'=>'point','cid'=>$c['id']];
  $parrainCard = client_first_visit_rewards($ref, $i);   // 1er passage d'un filleul
  if (count($ref['events'])>400) $ref['events']=array_slice($ref['events'],-400);
  $after = claimable($ref['rewards'], (int)$c['points']);
  $unlocked = ($after && (!$before || $after['pts']>$before['pts'])) ? $after : null;
  db_save($db);
  gw_sync_later($sid, (string)($c['card'] ?? ''));   // points à jour dans Google Wallet
  if ($parrainCard) gw_sync_later($sid, $parrainCard);
  json_out(['ok'=>true,'client'=>client_view($c,$ref['rewards']),'unlocked'=>$unlocked]);
}

/* Correction manuelle des points (annuler un scan, corriger une erreur). */
case 'adjust': {
  $c = &client_ref($ref, (string)($_POST['cid'] ?? ''));
  if (!$c) json_out(['ok'=>false,'error'=>'notfound'],404);
  $delta = (int)($_POST['delta'] ?? 0);
  if ($delta < -50 || $delta > 50) json_out(['ok'=>false,'error'=>'range'],400);
  $c['points'] = max(0, (int)$c['points'] + $delta);
  jour_reset($ref);
  if ($delta < 0 && $ref['today']['pts'] > 0) $ref['today']['pts'] = max(0, $ref['today']['pts'] + $delta);
  $ref['events'][] = ['at'=>now(),'type'=>'adjust','cid'=>$c['id'],'d'=>$delta];
  db_save($db);
  gw_sync_later($sid, (string)($c['card'] ?? ''));
  json_out(['ok'=>true,'client'=>client_view($c,$ref['rewards'])]);
}

case 'redeem': {
  $c = &client_ref($ref, (string)($_POST['cid'] ?? ''));
  if (!$c) json_out(['ok'=>false,'error'=>'notfound'],404);
  // le client CHOISIT la récompense (par son coût en points) ; sinon, la plus haute atteinte.
  $pts = isset($_POST['rw']) ? (int)$_POST['rw'] : -1;
  $chosen = null;
  if ($pts >= 0) { 
    /* Deux récompenses au même prix : le libellé dit laquelle (facultatif, l'app
       mobile n'envoie que le prix → la première, comme avant). */
    $t = is_string($_POST['t'] ?? null) ? $_POST['t'] : '';
    foreach ($ref['rewards'] as $r) if ((int)$r['pts'] === $pts && (!$chosen || (string)$r['t'] === $t)) $chosen = $r; }
  if (!$chosen) $chosen = claimable($ref['rewards'], (int)$c['points']);
  if (!$chosen) json_out(['ok'=>false,'error'=>'none'],400);
  if ((int)$c['points'] < (int)$chosen['pts']) json_out(['ok'=>false,'error'=>'insufficient'],400);
  // on DÉDUIT le coût de la récompense choisie (jamais de remise à zéro) → le surplus est conservé.
  $c['points'] = (int)$c['points'] - (int)$chosen['pts'];
  jour_reset($ref); $ref['today']['rw']++;
  $ref['events'][] = ['at'=>now(),'type'=>'redeem','cid'=>$c['id'],'r'=>$chosen['t'],'pts'=>(int)$chosen['pts']];
  db_save($db);
  gw_sync_later($sid, (string)($c['card'] ?? ''));
  json_out(['ok'=>true,'client'=>client_view($c,$ref['rewards']),'reward'=>$chosen]);
}

/* Logo du commerce : remplace le monogramme automatique partout
   (carte du client, affichette, Google Wallet). PNG/JPEG, 2 Mo max. */
case 'logo_set': {
  $raw = (string)($_POST['img'] ?? '');
  if ($raw === 'none') {                                  // retour au monogramme
    @unlink(__DIR__ . '/data/brand/' . $sid . '-logo.png');
    $ref['brandAt'] = now(); db_save($db);
    if (function_exists('aw_sync_later')) aw_sync_later($sid, '*');
    json_out(['ok'=>true,'logo'=>false]);
  }
  if (!preg_match('#^data:image/(png|jpe?g|webp);base64,#i', $raw, $m)) json_out(['ok'=>false,'error'=>'format'],400);
  $bin = base64_decode(substr($raw, strpos($raw, ',') + 1) ?: '', true);
  if ($bin === false || strlen($bin) > 2 * 1024 * 1024) json_out(['ok'=>false,'error'=>'size'],400);
  if (!function_exists('imagecreatefromstring')) json_out(['ok'=>false,'error'=>'gd'],500);
  if (!img_dims_ok($bin)) json_out(['ok'=>false,'error'=>'image'],400);
  $src = @imagecreatefromstring($bin);
  if (!$src) json_out(['ok'=>false,'error'=>'image'],400);
  // redimensionne dans 660×660 en gardant la transparence
  $sw = imagesx($src); $sh = imagesy($src);
  $k = min(1, 660 / max($sw, $sh));
  $nw = max(1, (int)($sw * $k)); $nh = max(1, (int)($sh * $k));
  $out = imagecreatetruecolor($nw, $nh);
  imagealphablending($out, false); imagesavealpha($out, true);
  imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
  imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $sw, $sh);
  $dir = __DIR__ . '/data/brand';
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  imagepng($out, $dir . '/' . $sid . '-logo.png', 9);
  imagedestroy($src); imagedestroy($out);
  foreach (glob($dir . '/' . $sid . '-*-*.png') ?: [] as $old) @unlink($old);   // vide le cache
  $ref['brandAt'] = now(); db_save($db);
    if (function_exists('aw_sync_later')) aw_sync_later($sid, '*');
  json_out(['ok'=>true,'logo'=>true]);
}

/* Photo du commerce sur la carte Wallet (facultative). photo_set : img en
   data:URI (« none » = photo automatique), y = cadrage vertical 0 à 100. */
case 'photo_get':
case 'photo_set': {
  if (!function_exists('aw_photo_set')) json_out(['ok'=>false,'error'=>'gd'],500);
  if ($a === 'photo_set') {
    $raw = (string)($_POST['img'] ?? '');
    if ($raw === 'none') @unlink(aw_photo($sid));
    elseif (($er = aw_photo_set($sid, $raw, (int)($_POST['y'] ?? 50))) !== '') json_out(['ok'=>false,'error'=>$er],400);
    $ref['brandAt'] = max(now(), (int)($ref['brandAt'] ?? 0) + 1); db_save($db);
    gw_class_refresh_later($sid);                          // cartes iPhone et bandeau Google
  }
  json_out(['ok'=>true,'photo'=>is_file(aw_photo($sid)),'apercu'=>aw_apercu($ref)]);
}

/* Le commerçant modifie la fiche d'un de SES clients (nom, téléphone). */
case 'client_edit': {
  $c = &client_ref($ref, (string)($_POST['cid'] ?? ''));
  if (!$c) json_out(['ok'=>false,'error'=>'notfound'],404);
  $name = mb_substr(trim($_POST['name'] ?? ''), 0, 50);
  if ($name === '') json_out(['ok'=>false,'error'=>'name'],400);
  $tel = mb_substr(trim($_POST['tel'] ?? ''), 0, 30);
  $bday = bday_norm((string)($_POST['bday'] ?? ''));
  if ($bday === null) json_out(['ok'=>false,'error'=>'bday'],400);
  $c['name'] = $name;
  $c['tel'] = $tel !== '' ? $tel : '—';
  if ($bday === '') unset($c['bday']); else $c['bday'] = $bday;
  db_save($db);
  gw_sync_later($sid, (string)($c['card'] ?? ''));
  json_out(['ok'=>true,'client'=>client_view($c,$ref['rewards'])]);
}

/* Suppression d'un client (sa carte cesse de fonctionner). */
case 'client_del': {
  $cid = (string)($_POST['cid'] ?? '');
  $sup = null;
  foreach ($ref['clients'] as $i => $c) if ($c['id'] === $cid) { $sup = $c; unset($ref['clients'][$i]); break; }
  if (!$sup) json_out(['ok'=>false,'error'=>'notfound'],404);
  $ref['clients'] = array_values($ref['clients']);
  /* Corbeille 30 jours : une suppression par erreur se rattrape. */
  $ref['corbeille'] = $ref['corbeille'] ?? [];
  $sup['_supprime'] = now();
  $ref['corbeille'][] = $sup;
  $ref['corbeille'] = array_values(array_filter($ref['corbeille'],
    fn($x) => (now() - (int)($x['_supprime'] ?? 0)) < 30 * 86400));
  if (count($ref['corbeille']) > 200) $ref['corbeille'] = array_slice($ref['corbeille'], -200);
  $ref['events'][] = ['at'=>now(),'type'=>'client_del','cid'=>$cid];
  db_save($db);
  json_out(['ok'=>true,'restaurable'=>true]);
}

/* Corbeille : consulter et restaurer un client supprimé par erreur. */
case 'trash': {
  $t = array_map(fn($c)=>['id'=>$c['id'],'name'=>$c['name'],'tel'=>$c['tel'] ?? '',
    'points'=>(int)$c['points'],'at'=>(int)($c['_supprime'] ?? 0)], $ref['corbeille'] ?? []);
  usort($t, fn($x,$y)=>$y['at'] <=> $x['at']);
  json_out(['ok'=>true,'trash'=>$t]);
}
case 'trash_restore': {
  $cid = (string)($_POST['cid'] ?? '');
  $rest = null;
  $q = quota_restant($ref, count(real_clients($ref['clients'])));
  if ($q !== null && $q <= 0) json_out(['ok'=>false,'error'=>'quota','max'=>PLAN_FREE_MAX,
    'message'=>"Vous avez déjà ".PLAN_FREE_MAX." clients, le maximum pendant le mois offert. Choisissez une formule pour restaurer ce client."], 402);
  foreach (($ref['corbeille'] ?? []) as $i => $c) if ($c['id'] === $cid) { $rest = $c; unset($ref['corbeille'][$i]); break; }
  if (!$rest) json_out(['ok'=>false,'error'=>'notfound'],404);
  $ref['corbeille'] = array_values($ref['corbeille']);
  unset($rest['_supprime']);
  /* si la carte a été réattribuée entre-temps, on en donne une neuve */
  if (card_taken($rest['card'] ?? '')) $rest['card'] = unique_card($db);
  $ref['clients'][] = $rest;
  db_save($db);
  json_out(['ok'=>true,'client'=>client_view($rest,$ref['rewards'])]);
}

/* Le commerçant change SON mot de passe (l'ancien est exigé). */
/* Suppression DÉFINITIVE du compte commerçant (exigence Google Play) :
   mot de passe exigé, abonnement Stripe résilié d'abord, puis effacement
   du commerce, de ses clients et de ses cartes. */
case 'account_delete': {
  if (!rate_hit($db, 'accdel:' . $sid, 5, 3600)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  if (!password_verify((string)($_POST['pass'] ?? ''), $ref['passHash'] ?? '')) { db_save($db); json_out(['ok'=>false,'error'=>'bad'],403); }
  if (!st_cancel_shop($db, $ref) || !gp_cancel_shop($db, $ref)) { db_save($db); json_out(['ok'=>false,'error'=>'billing',
    'message'=>"Impossible de résilier votre abonnement automatiquement. Contactez le support : rien n'a été supprimé."],502); }
  $n = shop_delete_account($db, $sid);
  auth_logout();
  setcookie('fidelo_dev', '', ['expires'=>1,'path'=>'/','secure'=>is_https(),'httponly'=>true,'samesite'=>'Lax']);
  json_out(['ok'=>true,'clients'=>$n,'csrf'=>csrf_token()]);
}

case 'pass_set': {
  if (!rate_hit($db, 'passset:' . $sid, 10, 900)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  $old = (string)($_POST['old'] ?? '');
  $new = (string)($_POST['new'] ?? '');
  if (!password_verify($old, $ref['passHash'] ?? '')) { db_save($db); json_out(['ok'=>false,'error'=>'old'],403); }
  if ($new === $old) json_out(['ok'=>false,'error'=>'same'],400);
  if (pass_weak($new)) json_out(['ok'=>false,'error'=>'short'],400);
  $ref['passHash'] = password_hash($new, PASSWORD_DEFAULT);
  rate_reset($db, 'passset:' . $sid);
  /* Si le commerçant pense avoir été piraté, il coupe tous les autres accès :
     appareils de confiance révoqués → seul le nouveau mot de passe ouvre. */
  $revoked = 0;
  if (!empty($_POST['revoke'])) { $revoked = count($ref['devices'] ?? []); $ref['devices'] = []; shop_sessions_kill($ref, true); }
  db_save($db);
  session_regenerate_id(true);                      // l'ancien identifiant de session ne vaut plus rien
  json_out(['ok'=>true,'revoked'=>$revoked]);
}

/* Liste et révocation des appareils de confiance (téléphones/tablettes
   qui ouvrent l'espace avec le code à 4 chiffres). */
case 'devices': {
  $out = [];
  $mine = $_COOKIE['fidelo_dev'] ?? '';
  foreach (($ref['devices'] ?? []) as $k => $d) $out[] = [
    'k' => substr(sha1((string)$k), 0, 10),
    'at' => (int)($d['at'] ?? 0),
    'face' => !empty($d['creds']),
    'me' => hash_equals((string)$k, (string)$mine),
    'expire' => (int)($d['at'] ?? 0) + DEVICE_TTL,
  ];
  usort($out, fn($x,$y)=>$y['at'] <=> $x['at']);
  json_out(['ok'=>true,'devices'=>$out]);
}
case 'device_revoke': {
  $k = (string)($_POST['k'] ?? '');
  $mine = $_COOKIE['fidelo_dev'] ?? '';
  $n = 0;
  foreach (array_keys($ref['devices'] ?? []) as $key) {
    // « all » = tous les AUTRES : on ne se déconnecte pas soi-même par surprise
    if ($k === 'all' && hash_equals((string)$key, (string)$mine)) continue;
    if ($k === 'all' || substr(sha1((string)$key), 0, 10) === $k) { shop_device_kill($ref, (string)$key); unset($ref['devices'][$key]); $n++; }
  }
  if ($k === 'all') shop_sessions_kill($ref, true);   // y compris les sessions sans appareil connu
  db_save($db);
  json_out(['ok'=>true,'revoked'=>$n]);
}

/* Le commerçant change SON code à 4 chiffres. */
case 'pin_set': {
  if (!rate_hit($db, 'pinset:' . $sid, 10, 900)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  $pass = (string)($_POST['pass'] ?? '');
  $pin  = preg_replace('/\D/', '', (string)($_POST['pin'] ?? ''));
  if (!password_verify($pass, $ref['passHash'] ?? '')) { db_save($db); json_out(['ok'=>false,'error'=>'pass'],403); }
  if (strlen($pin) !== 4) json_out(['ok'=>false,'error'=>'pin'],400);
  if (pin_weak($pin)) json_out(['ok'=>false,'error'=>'weak'],400);
  $ref['pinHash'] = password_hash($pin, PASSWORD_DEFAULT);
  db_save($db);
  json_out(['ok'=>true]);
}

case 'rewards_set': {
  $rw = json_decode($_POST['rewards'] ?? '[]', true);
  if (!is_array($rw) || !$rw) json_out(['ok'=>false,'error'=>'empty'],400);
  $clean=[];
  foreach (array_slice($rw, 0, 20) as $r) {
    if (!is_array($r)) continue;
    $pts=max(1,min(9999,(int)($r['pts']??1))); $t=is_string($r['t']??null)?trim($r['t']):'';
    if ($t!=='') $clean[]=['pts'=>$pts,'t'=>mb_substr($t,0,60),'d'=>is_string($r['d']??null)?mb_substr(trim($r['d']),0,80):''];
  }
  if (!$clean) json_out(['ok'=>false,'error'=>'empty'],400);
  $ref['rewards']=$clean; db_save($db);
  if (function_exists('aw_sync_later')) aw_sync_later($sid, '*');   // cadeaux affichés sur les cartes iPhone
  json_out(['ok'=>true,'rewards'=>$clean]);
}

case 'settings_set': {
  if (isset($_POST['name'])) { $n=mb_substr(trim($_POST['name']),0,60);
    if ($n !== '' && $n !== $ref['name']) { $ref['name'] = $n; $ref['brandAt'] = max(now(), (int)($ref['brandAt'] ?? 0) + 1); } }   // initiales de l'écusson
  if (isset($_POST['goal'])) $ref['goal']=max(1,min(100000,(int)$_POST['goal']));
  if (isset($_POST['city'])) $ref['city']=mb_substr(trim($_POST['city']),0,60);
  // Couleur de la carte ('' = automatique) : le logo et le bandeau sont redessinés.
  if (isset($_POST['couleur'])) { $c = couleur_ok($_POST['couleur']);
    if ($c !== ($ref['couleur'] ?? '') && ($c !== '' || $_POST['couleur'] === '')) { $ref['couleur'] = $c; $ref['brandAt'] = max(now(), (int)($ref['brandAt'] ?? 0) + 1); } }
  if (isset($_POST['googleReview'])) {
    $gr = trim($_POST['googleReview']);
    if ($gr !== '' && (strlen($gr) > 300 || !web_url_ok($gr))) json_out(['ok'=>false,'error'=>'googleReview'],400);
    $ref['googleReview'] = $gr;
  }
  if (isset($_POST['birthdayGift'])) $ref['birthdayGift'] = $_POST['birthdayGift'] === '1';
  if (isset($_POST['owner'])) $ref['owner'] = mb_substr(trim($_POST['owner']), 0, 60);
  if (isset($_POST['welcomeBonus'])) $ref['welcomeBonus'] = max(0, min(3, (int)$_POST['welcomeBonus']));
  if (isset($_POST['refBonus'])) $ref['refBonus'] = max(0, min(3, (int)$_POST['refBonus']));
  if (isset($_POST['proxMsg'])) $ref['proxMsg'] = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$_POST['proxMsg'])), 0, 120);
  if (isset($_POST['nfcDayMax'])) { $n = (int)$_POST['nfcDayMax']; if ($n >= -1 && $n <= 5) $ref['nfcDayMax'] = $n; }   // -1 = badge coupé (perdu, volé)
  // Relance automatique des clients endormis + rapport mensuel (relance.php)
  if (isset($_POST['wbOn'])) $ref['wbOn'] = $_POST['wbOn'] === '1';
  if (isset($_POST['wbDays'])) { $n = (int)$_POST['wbDays']; if (in_array($n, WB_DAYS, true)) $ref['wbDays'] = $n; }
  if (isset($_POST['wbGift'])) $ref['wbGift'] = max(0, min(3, (int)$_POST['wbGift']));
  if (isset($_POST['wbMsg'])) $ref['wbMsg'] = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$_POST['wbMsg'])), 0, 160);
  if (isset($_POST['repOn'])) $ref['repOn'] = $_POST['repOn'] === '1';
  db_save($db);
  gw_class_refresh_later($sid);   // nom / message de proximité → carte Google Wallet
  json_out(['ok'=>true,'shop'=>shop_public($ref)]);
}

/* Menu (facultatif) : photos du menu papier et/ou carte écrite. */
case 'menu_get': {
  json_out(['ok'=>true,'menu'=>menu_view($ref)]);
}
case 'menu_set': {
  $m = $ref['menu'] ?? [];
  if (isset($_POST['on'])) $m['on'] = $_POST['on'] === '1';
  if (isset($_POST['cats'])) $m['cats'] = menu_clean_cats((string)$_POST['cats']);
  $m['photos'] = array_values($m['photos'] ?? []);
  $m['at'] = now(); $ref['menu'] = $m;
  db_save($db);
  json_out(['ok'=>true,'menu'=>menu_view($ref),'shop'=>shop_public($ref)]);
}
case 'menu_photo_add': {
  $m = $ref['menu'] ?? [];
  if (count($m['photos'] ?? []) >= MENU_MAX_PHOTOS) json_out(['ok'=>false,'error'=>'max'],400);
  $pid = menu_photo_store($sid, (string)($_POST['img'] ?? ''), $err);
  if (!$pid) json_out(['ok'=>false,'error'=>$err ?: 'image'],400);
  $m['photos'] = array_values(array_merge($m['photos'] ?? [], [$pid]));
  if (!isset($m['on'])) $m['on'] = true;          // 1re photo : le menu s'affiche
  $m['at'] = now(); $ref['menu'] = $m;
  db_save($db);
  json_out(['ok'=>true,'menu'=>menu_view($ref),'shop'=>shop_public($ref)]);
}
case 'menu_photo_del': {
  $pid = menu_clean_id((string)($_POST['pid'] ?? ''));
  $m = $ref['menu'] ?? [];
  if ($pid === '' || !in_array($pid, $m['photos'] ?? [], true)) json_out(['ok'=>false,'error'=>'notfound'],404);
  @unlink(menu_photo_path($sid, $pid));
  $m['photos'] = array_values(array_filter($m['photos'], fn($x) => $x !== $pid));
  $m['at'] = now(); $ref['menu'] = $m;
  db_save($db);
  json_out(['ok'=>true,'menu'=>menu_view($ref),'shop'=>shop_public($ref)]);
}
case 'menu_photo_move': {
  $pid = menu_clean_id((string)($_POST['pid'] ?? '')); $dir = (int)($_POST['dir'] ?? 0);
  $m = $ref['menu'] ?? []; $ph = array_values($m['photos'] ?? []);
  $i = array_search($pid, $ph, true); $j = $i === false ? -1 : $i + ($dir < 0 ? -1 : 1);
  if ($i !== false && $j >= 0 && $j < count($ph)) { [$ph[$i], $ph[$j]] = [$ph[$j], $ph[$i]]; }
  $m['photos'] = $ph; $m['at'] = now(); $ref['menu'] = $m;
  db_save($db);
  json_out(['ok'=>true,'menu'=>menu_view($ref)]);
}

/* Boutique sur Google : lieu choisi parmi une recherche lieu.php?a=search
   faite dans CETTE session (jamais d'adresse/coordonnées venues du navigateur).
   Remplit adresse, position et lien d'avis Google. */
case 'place_set': {
  $p = places_pick((string)($_POST['placeId'] ?? ''));
  if (!$p) json_out(['ok'=>false,'error'=>'place'],400);
  foreach (place_fields($p) as $k => $v) $ref[$k] = $v;
  db_save($db);
  gw_class_refresh_later($sid);   // position → notifications de proximité Wallet
  json_out(['ok'=>true,'shop'=>shop_public($ref)]);
}
case 'place_clear': {
  unset($ref['placeId'], $ref['address'], $ref['lat'], $ref['lng']);
  db_save($db);
  gw_class_refresh_later($sid);
  json_out(['ok'=>true,'shop'=>shop_public($ref)]);
}

/* Messages envoyés par les clients depuis leur carte (carte.php, action
   publique client_msg). Les plus récents d'abord ; marqués lus à l'ouverture. */
case 'inbox': {
  $inbox = $ref['inbox'] ?? [];
  usort($inbox, fn($a,$b)=>$b['at']-$a['at']);
  if (!empty($ref['inbox'])) {
    foreach ($ref['inbox'] as &$m) $m['read'] = true; unset($m);
    db_save($db);
  }
  json_out(['ok'=>true,'messages'=>array_slice($inbox,0,100)]);
}

/* Historique des messages groupés envoyés par CE commerce (push.php?a=broadcast). */
case 'broadcast_history': {
  json_out(['ok'=>true,'items'=>array_slice($ref['broadcasts'] ?? [],0,30)]);
}

/* Annonces du propriétaire de la plateforme (globales, console.php?a=announce).
   Marquées lues à l'ouverture (annReadAt sert au badge non-lu de home). */
case 'announcements': {
  $items = array_slice($db['settings']['announcements'] ?? [], 0, 20);
  $ref['annReadAt'] = now();
  db_save($db);
  json_out(['ok'=>true,'items'=>$items]);
}

case 'stats': {
  $cl = real_clients($ref['clients']);
  $seg = ['champions'=>0,'fideles'=>0,'nouveaux'=>0,'endormis'=>0];
  $sleepers = []; $t = now();
  foreach ($cl as $c) {
    $s = client_segment($c, $t);
    $seg[$s]++;
    if ($s === 'endormis') $sleepers[] = $c;
  }
  usort($sleepers, fn($x,$y)=>$x['last']-$y['last']);
  $sleepers = array_map(fn($c)=>[
    'id'=>$c['id'],'name'=>$c['name'],'tel'=>$c['tel']??'','points'=>(int)$c['points'],
    'days'=>intdiv($t-$c['last'],86400)
  ], array_slice($sleepers,0,6));
  $top = $cl; usort($top, fn($x,$y)=>$y['points']-$x['points']);
  $top = array_map(fn($c)=>['name'=>$c['name'],'visits'=>(int)$c['visits'],'points'=>(int)$c['points']], array_slice($top,0,5));
  // série : points par jour sur 8 jours (depuis events)
  $days=[]; for($i=7;$i>=0;$i--){ $days[date('Y-m-d',$t-$i*86400)]=0; }
  foreach ($ref['events'] as $ev) if (($ev['type']??'')==='point') { $d=date('Y-m-d',$ev['at']); if(isset($days[$d]))$days[$d]++; }
  $series = ['pts'=>array_values($days),'xl'=>array_map(fn($d)=>date('d/m',strtotime($d)),array_keys($days))];
  $active = count(array_filter($cl, fn($c)=>($t-$c['last'])<=30*86400));
  json_out(['ok'=>true,'seg'=>$seg,'sleepers'=>$sleepers,'top'=>$top,'series'=>$series,
    'nClients'=>count($cl),'active'=>$active]);
}

/* Export CSV des clients du commerce (portabilité des données, RGPD). */
/* Parrainage : le commerçant partage son lien, les deux gagnent 2 mois. */
case 'parrain': {
  $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
  $scheme = is_https() ? 'https' : 'http';
  $lien = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'fidelo.site') . ($base ?: '') .
          '/inscription.php?p=' . rawurlencode(parrain_code($ref));
  json_out(['ok'=>true,'code'=>parrain_code($ref),'lien'=>$lien,
    'filleuls'=>(int)($ref['filleuls'] ?? 0),
    'creditMois'=>(int)($ref['creditMois'] ?? 0),
    'histo'=>array_slice($ref['creditHisto'] ?? [], -10)]);
}

case 'export': {
  $rows = [['Nom','Telephone','Points','Visites','Derniere visite','Carte','Inscrit le']];
  $cl = real_clients($ref['clients']);
  usort($cl, fn($x,$y)=>$y['last']-$x['last']);
  foreach ($cl as $c) $rows[] = [
    $c['name'], ($c['tel'] ?? '') === '—' ? '' : ($c['tel'] ?? ''),
    (int)$c['points'], (int)$c['visits'],
    $c['last'] ? date('d/m/Y', (int)$c['last']) : '',
    $c['card'] ?? '', !empty($c['created']) ? date('d/m/Y', (int)$c['created']) : '',
  ];
  $out = "\xEF\xBB\xBF";                       // BOM : Excel lit les accents correctement
  foreach ($rows as $r) $out .= implode(';', array_map(fn($v) => csv_cell((string)$v), $r)) . "\r\n";
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="clients-' . preg_replace('/[^A-Za-z0-9]+/','-', $ref['name']) . '-' . date('Y-m-d') . '.csv"');
  echo $out; exit;
}

/* Bilan mensuel : chiffres du mois en cours + du mois précédent, et envoi
   du rapport par e-mail à la demande (« Recevoir mon bilan maintenant »). */
case 'bilan': {
  $t = now(); $cur = date('Y-m', $t); $prev = date('Y-m', strtotime(date('Y-m-01', $t) . ' -1 month'));
  json_out(['ok'=>true,'cur'=>report_stats($ref, $cur),'prev'=>report_stats($ref, $prev),
    'wb'=>winback_cfg($ref),'wbPending'=>count(winback_targets($ref, $t)),'repOn'=>($ref['repOn'] ?? true) !== false]);
}
case 'bilan_mail': {
  if (!rate_hit($db, 'bilan:' . $sid, 3, 3600)) { db_save($db); json_out(['ok'=>false,'error'=>'rate'],429); }
  db_save($db);
  $t = now();
  $ym = ($_POST['m'] ?? '') === 'prev' ? date('Y-m', strtotime(date('Y-m-01', $t) . ' -1 month')) : date('Y-m', $t);
  $ok = report_send($ref, $ym);
  json_out($ok ? ['ok'=>true,'to'=>$ref['email']] : ['ok'=>false,'error'=>'mail'], $ok ? 200 : 502);
}

case 'relance': {
  $c = &client_ref($ref, (string)($_POST['cid'] ?? ''));
  if (!$c) json_out(['ok'=>false,'error'=>'notfound'],404);
  // relance manuelle : vrai message sur la carte + notification (gratuite) si acceptée
  if ((int)($c['relAt'] ?? 0) > now() - 20 * 3600) json_out(['ok'=>false,'error'=>'deja'],429);
  $prenom = explode(' ', trim((string)($c['name'] ?? '')))[0] ?? '';
  $txt = winback_text($ref, ['msg'=>(string)($ref['wbMsg'] ?? ''), 'gift'=>0], $prenom);
  $c['relAt'] = now();
  $c['msg'] = ['title'=>'Vous nous manquez 💚', 'body'=>$txt, 'at'=>now()];
  $c['notif'] = ['title'=>$ref['name'] ?? 'Fidelo', 'body'=>$txt, 'url'=>'/carte.php?c='.($c['card'] ?? ''), 'at'=>now()];
  $ref['events'][] = ['at'=>now(),'type'=>'relance','cid'=>$c['id']];
  $hasPush = !empty($c['push']);
  db_save($db);
  if ($hasPush) winback_push_later($sid, [(string)$c['card']]);
  if (function_exists('aw_sync_later')) aw_sync_later($sid, (string)($c['card'] ?? ''));
  json_out(['ok'=>true,'push'=>$hasPush]);
}

default:
  json_out(['ok'=>false,'error'=>'unknown_action'],400);
}
