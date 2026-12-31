<?php
/* ==================================================================
   Fidelo — Console propriétaire (Part 5). Accès : ?k=<ADMIN_KEY>.
   La clé n'est JAMAIS renvoyée au navigateur ni stockée en clair côté
   client : elle ouvre une session admin, puis on travaille en session.
   ================================================================== */
require __DIR__ . '/lib.php'; require __DIR__ . '/gwallet.php'; require __DIR__ . '/stripe.php'; require __DIR__ . '/lieu.php'; require __DIR__ . '/badge.php'; require __DIR__ . '/playbilling.php'; require __DIR__ . '/appstore.php'; require __DIR__ . '/kit.php'; require __DIR__ . '/compte.php'; require __DIR__ . '/instagram.php'; fidelo_session();
$LOCK = db_lock();   // sérialise les écritures concurrentes (lecture-modification-écriture)
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');

/* ==================================================================
   Accès propriétaire — deux portes :
     1. mot de passe (la porte normale, une fois configuré)
     2. clé de secours ?k=… (dépannage, si le mot de passe est perdu)
   Les deux sont limitées en tentatives, et la session expire.
   ================================================================== */
/* Durée de session (ADMIN_TTL) et validité (admin_ok) : lib.php. */
function admin_open(array $db, string $via = 'key'): void {
  session_regenerate_id(true);
  $_SESSION['admin_v'] = (int)($db['settings']['admin']['at'] ?? 0);   // mot de passe changé → sessions fermées
  $_SESSION['admin'] = true;
  $_SESSION['admin_at'] = now();
  $_SESSION['admin_via'] = $via;              // 'key' (clé de secours) ou 'pass'
  $_SESSION['acsrf'] = tok(24);
}
function admin_close(): void {
  unset($_SESSION['admin'], $_SESSION['admin_at'], $_SESSION['acsrf'], $_SESSION['k_ok']);
}

/* ---------- double authentification (TOTP, RFC 6238) ----------
   Facultative : activée par le propriétaire depuis « Sécurité ». Dépannage si
   le téléphone ET les codes de secours sont perdus : ajouter la ligne
   ADMIN_2FA_OFF = "1" dans config.ini, sur le serveur. */
function admin_2fa_on(array $cfg): bool {
  if (empty($cfg['totp']['sec'])) return false;
  $ini = is_file(__DIR__ . '/config.ini') ? (@parse_ini_file(__DIR__ . '/config.ini') ?: []) : [];
  return empty($ini['ADMIN_2FA_OFF']);
}
const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
function b32_random(int $n = 32): string {
  $o = ''; for ($i = 0; $i < $n; $i++) $o .= B32[random_int(0, 31)];
  return $o;
}
/* Numéro de la tranche de 30 s à laquelle correspond le code, ou 0. */
function totp_step(string $secret, string $code): int {
  if (!preg_match('/^\d{6}$/', $code)) return 0;
  $bits = ''; foreach (str_split($secret) as $c) $bits .= str_pad(decbin((int)strpos(B32, $c)), 5, '0', STR_PAD_LEFT);
  $key = ''; foreach (str_split($bits, 8) as $b) if (strlen($b) === 8) $key .= chr(bindec($b));
  $now = intdiv(time(), 30);
  foreach ([$now - 1, $now, $now + 1] as $t) {
    $h = hash_hmac('sha1', pack('J', $t), $key, true);
    $o = ord($h[19]) & 0xf;
    $v = (unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000;
    if (hash_equals(sprintf('%06d', $v), $code)) return $t;
  }
  return 0;
}
/* Code de l'application OU code de secours. Chacun ne sert qu'une fois ;
   $db est mis à jour (à enregistrer par l'appelant). */
function admin_2fa_check(array &$db, string $code): bool {
  $code = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code));
  $tp = $db['settings']['admin']['totp'] ?? null;
  if (!$tp || $code === '') return false;
  $step = totp_step((string)$tp['sec'], $code);
  if ($step > (int)($tp['last'] ?? 0)) { $db['settings']['admin']['totp']['last'] = $step; return true; }
  $h = hash('sha256', $code);
  foreach ($tp['rec'] ?? [] as $i => $r) if (hash_equals($r, $h)) {
    array_splice($db['settings']['admin']['totp']['rec'], $i, 1);
    return true;
  }
  return false;
}

$dbA = db_load();
$adminCfg = $dbA['settings']['admin'] ?? [];
$hasPass = !empty($adminCfg['passHash']);

/* clé de secours (redirigée aussitôt : elle ne reste pas dans la barre d'adresse) */
if (isset($_GET['k'])) {
  if (rate_hit($dbA, 'adminkey:' . client_ip(), 10, 900)
      && strlen(ADMIN_KEY) >= 16 && hash_equals(ADMIN_KEY, (string)$_GET['k'])) {
    /* 2FA active : la clé seule n'ouvre plus, le code est demandé ensuite. */
    if (admin_2fa_on($adminCfg)) { session_regenerate_id(true); $_SESSION['k_ok'] = now(); }
    else admin_open($dbA, 'key');
  }
  db_save($dbA);
  header('Location: ' . ($base ?: '') . '/console.php'); exit;
}

/* connexion par mot de passe (+ code 2FA s'il est activé) */
if (($_POST['a'] ?? '') === 'admin_login') {
  $db = $dbA;
  $kIp = 'adminlog:' . client_ip();
  if (!rate_hit($db, $kIp, 5, 900)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  /* 60 essais / 15 min toutes adresses IP confondues (la clé de secours reste utilisable) */
  if (!rate_hit($db, 'adminlog:*', 60, 900)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  $u = mb_strtolower(trim($_POST['user'] ?? ''));
  $pw = (string)($_POST['pass'] ?? '');
  $ok = $hasPass && hash_equals(mb_strtolower((string)($adminCfg['user'] ?? '')), $u)
      && password_verify($pw, $adminCfg['passHash']);
  if ($ok && admin_2fa_on($adminCfg)) $ok = admin_2fa_check($db, (string)($_POST['code'] ?? ''));
  if ($ok) rate_reset($db, $kIp);
  db_save($db);
  if ($ok) { admin_open($db, 'pass'); json_out(['ok'=>true]); }
  json_out(['ok'=>false,'error'=>'bad'],401);
}

/* clé de secours : second facteur */
if (($_POST['a'] ?? '') === 'admin_key2fa') {
  $db = $dbA;
  if (now() - (int)($_SESSION['k_ok'] ?? 0) > 300) json_out(['ok'=>false,'error'=>'expired'],401);
  if (!rate_hit($db, 'admin2fa:' . client_ip(), 5, 900)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
  $ok = admin_2fa_check($db, (string)($_POST['code'] ?? ''));
  db_save($db);
  if ($ok) { unset($_SESSION['k_ok']); admin_open($db, 'key'); json_out(['ok'=>true]); }
  json_out(['ok'=>false,'error'=>'bad'],401);
}

/* déconnexion */
if (($_POST['a'] ?? '') === 'admin_logout') { admin_close(); json_out(['ok'=>true]); }

/* expiration de session */
if (!empty($_SESSION['admin']) && !admin_ok($dbA)) admin_close();
if (!empty($_SESSION['admin'])) $_SESSION['admin_at'] = now();   // prolonge tant qu'on travaille

$isAdmin = !empty($_SESSION['admin']);

/* ---- API admin (POST) ---- */
$a = $_POST['a'] ?? '';
if ($a !== '') {
  if (!$isAdmin) json_out(['ok'=>false,'error'=>'auth'],401);
  if (!hash_equals($_SESSION['acsrf'] ?? '', $_POST['_csrf'] ?? '')) json_out(['ok'=>false,'error'=>'csrf'],403);
  $db = db_load();
  if ($a === 'add') {
    $tmpPass = bin2hex(random_bytes(4)); do $tmpPin = (string)random_int(1000, 9999); while (pin_weak($tmpPin));
    $r = shop_create($db, ['name'=>$_POST['name']??'','type'=>$_POST['type']??'Commerce',
      'email'=>$_POST['email']??'','pass'=>$tmpPass,'pin'=>$tmpPin]);
    if ($r['ok']) json_out(['ok'=>true,'email'=>mb_strtolower(trim($_POST['email']??'')),'pass'=>$tmpPass,'pin'=>$tmpPin]);
    json_out(['ok'=>false,'error'=>$r['error']]);
  }
  if ($a === 'reset') {
    $s = &shop_ref($db, $_POST['id'] ?? ''); if (!$s) json_out(['ok'=>false,'error'=>'notfound'],404);
    $np = bin2hex(random_bytes(4)); do $npin = (string)random_int(1000, 9999); while (pin_weak($npin));
    $s['passHash'] = password_hash($np, PASSWORD_DEFAULT);
    $s['pinHash']  = password_hash($npin, PASSWORD_DEFAULT);
    $s['devices']  = []; // révoque les appareils de confiance
    shop_sessions_kill($s);  // …et ferme toutes les sessions déjà ouvertes
    db_save($db);
    json_out(['ok'=>true,'email'=>$s['email'],'pass'=>$np,'pin'=>$npin]);
  }
  if ($a === 'status') {
    $id=$_POST['id']??''; $st=$_POST['st']??'';
    if(!in_array($st,['active','trial','impaye','annule'],true)) json_out(['ok'=>false],400);
    $s=&shop_ref($db,$id); if(!$s) json_out(['ok'=>false,'error'=>'notfound'],404);
    /* on date le passage en impayé : c'est le point de départ du délai de grâce */
    if ($st === 'impaye' && ($s['status'] ?? '') !== 'impaye') $s['impayeDepuis'] = now();
    if ($st === 'active') unset($s['impayeDepuis']);
    $s['status']=$st; db_save($db); json_out(['ok'=>true]);
  }
  /* Formule (quota) : Découverte reste plafonnée à PLAN_FREE_MAX ; les
     3 autres formules débloquent le quota illimité (voir plan_of() dans lib.php).
     Séparé du statut de paiement ci-dessus : un commerce peut être "actif"
     sur n'importe quelle formule. */
  if ($a === 'plan') {
    $id=$_POST['id']??''; $pl=$_POST['pl']??'';
    if(!in_array($pl,['decouverte','mensuel','annuel','avie'],true)) json_out(['ok'=>false],400);
    $s=&shop_ref($db,$id); if(!$s) json_out(['ok'=>false,'error'=>'notfound'],404);
    $s['plan']=$pl; db_save($db); json_out(['ok'=>true]);
  }
  /* Codes promo : lister, créer, modifier, supprimer. */
  if ($a === 'promos') {
    $out = [];
    foreach (($db['settings']['promos'] ?? []) as $code => $p) $out[] = [
      'code'=>$code,'type'=>$p['type'],'valeur'=>(int)($p['valeur'] ?? 0),
      'label'=>$p['label'] ?? '','max'=>(int)($p['max'] ?? 0),
      'utilise'=>(int)($p['utilise'] ?? 0),'actif'=>!empty($p['actif']),
      'jusqu'=>(int)($p['jusqu'] ?? 0)];
    usort($out, fn($x,$y)=>$y['utilise'] <=> $x['utilise']);
    json_out(['ok'=>true,'promos'=>$out]);
  }
  if ($a === 'promo_set') {
    $code = promo_norm($_POST['code'] ?? '');
    if (strlen($code) < 3) json_out(['ok'=>false,'error'=>'code'],400);
    $type = in_array($_POST['type'] ?? '', ['jours','remise','avie'], true) ? $_POST['type'] : 'jours';
    $anc = $db['settings']['promos'][$code] ?? [];
    $db['settings']['promos'][$code] = [
      'type'=>$type,
      'valeur'=>max(0, (int)($_POST['valeur'] ?? 0)),
      'label'=>mb_substr(trim($_POST['label'] ?? ''), 0, 90),
      'max'=>max(0, (int)($_POST['max'] ?? 0)),                 // 0 = illimité
      'utilise'=>(int)($anc['utilise'] ?? 0),
      'actif'=>!empty($_POST['actif']),
      'jusqu'=>!empty($_POST['jusqu']) ? strtotime($_POST['jusqu'] . ' 23:59:59') : 0,
    ];
    db_save($db);
    json_out(['ok'=>true,'code'=>$code]);
  }
  if ($a === 'promo_del') {
    $code = promo_norm($_POST['code'] ?? '');
    unset($db['settings']['promos'][$code]);
    db_save($db);
    json_out(['ok'=>true]);
  }

  /* Annonce à TOUS les commerçants (visible dans leur boîte de réception). */
  if ($a === 'announce') {
    $title = mb_substr(trim($_POST['title'] ?? ''), 0, 60) ?: 'Fidelo';
    $body  = mb_substr(trim($_POST['body'] ?? ''), 0, 200);
    if ($body === '') json_out(['ok'=>false,'error'=>'empty'],400);
    admin_announce($db, $title, $body);
    db_save($db);
    json_out(['ok'=>true,'shops'=>count($db['shops'])]);
  }

  /* Vue du parrainage : qui a amené qui. */
  if ($a === 'parrainages') {
    $noms = []; foreach ($db['shops'] as $s) $noms[$s['id']] = $s['name'];
    $out = [];
    foreach ($db['shops'] as $s) {
      if (empty($s['parrain']) && empty($s['filleuls'])) continue;
      $out[] = ['nom'=>$s['name'],'code'=>parrain_code($s),
        'filleuls'=>(int)($s['filleuls'] ?? 0),'credit'=>(int)($s['creditMois'] ?? 0),
        'parrain'=>$noms[$s['parrain'] ?? ''] ?? ''];
    }
    usort($out, fn($x,$y)=>$y['filleuls'] <=> $x['filleuls']);
    json_out(['ok'=>true,'lignes'=>$out]);
  }

  /* Sauvegardes : lister et restaurer. Sans cela, une sauvegarde ne sert à rien. */
  if ($a === 'backups') {
    $out = [];
    foreach (glob(DATA_DIR . '/backups/db-*.json.gz') ?: [] as $f) $out[] = [
      'f' => basename($f), 'ko' => (int)round(filesize($f)/1024), 'at' => filemtime($f)];
    usort($out, fn($x,$y)=>$y['at'] <=> $x['at']);
    json_out(['ok'=>true,'backups'=>$out]);
  }
  /* Sauvegarde immédiate, avant une manipulation risquée par exemple. */
  if ($a === 'backup_now') {
    $f = DATA_DIR . '/backups/db-' . date('Y-m-d') . '.json.gz';
    if (!backup_write($f)) json_out(['ok'=>false,'error'=>'ecriture'],500);
    json_out(['ok'=>true,'ko'=>(int)round((filesize($f) ?: 0)/1024)]);
  }

  if ($a === 'restore') {
    $f = basename((string)($_POST['f'] ?? ''));
    if (!preg_match('/^db-\d{4}-\d{2}-\d{2}\.json\.gz$/', $f)) json_out(['ok'=>false,'error'=>'nom'],400);
    $path = DATA_DIR . '/backups/' . $f;
    if (!is_file($path)) json_out(['ok'=>false,'error'=>'introuvable'],404);
    $raw = gzdecode((string)file_get_contents($path));
    $arc = json_decode((string)$raw, true);
    if (!is_array($arc) || empty($arc['index']['shops'])) json_out(['ok'=>false,'error'=>'illisible'],400);
    /* on met l'état actuel de côté avant d'écraser : une restauration par
       erreur ne doit pas être définitive non plus */
    $avant = DATA_DIR . '/backups/avant-restauration-' . date('Ymd-His') . '.json.gz';
    backup_write($avant);
    jwrite(DB_FILE, $arc['index']);
    foreach (glob(SHOPS_DIR . '/*.json') ?: [] as $sf) @unlink($sf);
    foreach (($arc['shops'] ?? []) as $id => $d) jwrite(shard_file((string)$id), $d ?: ['clients'=>[],'events'=>[]]);
    cards_save($arc['cards'] ?? []);
    /* Badges NFC : on remet ceux qui manquent, sans toucher à ceux qui existent (reculer
       un compteur rendrait leur valeur à des liens déjà utilisés). */
    $BL = db_lock('badges');
    badges_save(badges_load() + (is_array($arc['badges'] ?? null) ? $arc['badges'] : []));
    if ($BL) flock($BL, LOCK_UN);
    json_out(['ok'=>true,'commerces'=>count($arc['index']['shops']),
      'clients'=>array_sum(array_map(fn($d)=>count($d['clients'] ?? []), $arc['shops'] ?? []))]);
  }

  /* Diagnostic de sécurité : ce que le propriétaire doit vérifier. */
  if ($a === 'audit') {
    $out = [];
    $scheme = is_https() ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $root = $scheme . '://' . $host . ($base ?: '');

    // 1. le dossier des données est-il atteignable depuis le web ?
    $exposed = null;
    if (function_exists('curl_init')) {
      $ch = curl_init($root . '/data/db.json');
      /* on ne lit que les premiers octets : le test doit rester léger et rapide */
      curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>4,
        CURLOPT_CONNECTTIMEOUT=>2, CURLOPT_SSL_VERIFYPEER=>false,
        CURLOPT_RANGE=>'0-300', CURLOPT_USERAGENT=>'Fidelo-selftest']);
      $body = (string)curl_exec($ch);
      $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
      curl_close($ch);
      $exposed = ($code === 200 && str_contains($body, '"shops"'));
    }
    $out[] = ['k'=>'data','ok'=>$exposed === false,'na'=>$exposed === null,
      'label'=>"Base de données inaccessible depuis le web",
      'fix'=>"Le fichier data/db.json répond en HTTP : votre hébergeur n'applique pas .htaccess. Contactez-le (AllowOverride) ou déplacez data/ hors de public_html."];

    // 2. HTTPS
    $out[] = ['k'=>'https','ok'=>is_https(),'label'=>"Site servi en HTTPS",
      'fix'=>"Activez le certificat SSL (AutoSSL dans cPanel) : sans HTTPS, ni la caméra ni les notifications ne fonctionnent."];
    $j = ssl_jours((string)parse_url(EDITEUR['site'], PHP_URL_HOST));
    $out[] = ['k'=>'cert','ok'=>$j !== null && $j > SSL_ALERTE,'na'=>$j === null,'n'=>$j,'label'=>"Certificat HTTPS valable",
      'fix'=>"Il expire bientôt : les badges NFC et les QR codes afficheraient une alerte de sécurité. cPanel → « Namecheap SSL » → relancez l'installation."];

    // 3. mot de passe propriétaire
    $out[] = ['k'=>'pass','ok'=>!empty($db['settings']['admin']['passHash']),
      'label'=>"Console protégée par mot de passe",
      'fix'=>"Cliquez sur « 🔐 Sécurité » et définissez un mot de passe : la clé dans l'URL ne suffit pas."];
    $out[] = ['k'=>'2fa','ok'=>admin_2fa_on($db['settings']['admin'] ?? []),
      'label'=>"Double authentification de la console",
      'fix'=>"« 🛡️ Sécurité » → « Changer mon e-mail / mot de passe » → « Activer la double authentification »."];

    // 4. clé de secours configurée (vide par défaut depuis le correctif de sécurité :
    //    aucune chaîne de contournement n'est plus codée en dur dans lib.php)
    $out[] = ['k'=>'key','ok'=>strlen(ADMIN_KEY) >= 20,
      'label'=>"Clé de secours configurée et longue",
      'fix'=>"Réglez FIDELO_ADMIN_KEY (variable d'environnement) ou éditez ADMIN_KEY UNIQUEMENT sur le serveur en ligne (jamais dans Git), avec au moins 20 caractères aléatoires."];

    // 5. comptes de démonstration livrés avec un mot de passe connu
    /* Tout compte d'exemple est à supprimer : soit il garde un mot de passe
       public, soit il pollue simplement la base en production. */
    $demo = []; $faible = 0;
    foreach ($db['shops'] as $sh) {
      if (!preg_match('/@(exemple|example|demo|test)\\.(fr|com|org)$/i', $sh['email'] ?? '')) continue;
      $demo[] = $sh['name'];
      foreach (['demo1234','test1234','password','12345678','motdepasse'] as $mdp)
        if (password_verify($mdp, $sh['passHash'] ?? '')) { $faible++; break; }
    }
    $out[] = ['k'=>'demo','ok'=>!$demo,'label'=>"Aucun commerce de démonstration en base",
      'n'=>count($demo), 'noms'=>$demo, 'faible'=>$faible,
      'fix'=>($faible ? $faible . " de ces comptes ont un mot de passe deviné en une seconde : n'importe qui entre dans l'espace et voit les clients. "
                      : "Ces comptes d'exemple n'ont rien à faire en production. ")
             . "Supprimez-les d'un clic ci-dessous."];

    // 6. sauvegardes
    $bk = glob(DATA_DIR . '/backups/db-*.json*') ?: [];
    $out[] = ['k'=>'backup','ok'=>count($bk) > 0,'n'=>count($bk),
      'label'=>"Sauvegardes quotidiennes en place",
      'fix'=>"Aucune sauvegarde trouvée : vérifiez que data/backups est accessible en écriture."];

    // 7. notifications
    $out[] = ['k'=>'push','ok'=>!empty($db['settings']['vapidPem']),
      'label'=>"Notifications push prêtes",'fix'=>"Elles se créent automatiquement au premier envoi."];

    // 8. volume des données — alerte bien avant tout problème
    $idx = @filesize(DB_FILE) ?: 0;
    $shards = glob(SHOPS_DIR . '/*.json') ?: [];
    $total = $idx + array_sum(array_map(fn($f)=>filesize($f) ?: 0, $shards)) + (@filesize(CARDS_FILE) ?: 0);
    $plusGros = 0; foreach ($shards as $f) $plusGros = max($plusGros, filesize($f) ?: 0);
    $out[] = ['k'=>'volume','ok'=>$plusGros < 6*1024*1024,
      'label'=>"Volume des données",
      'n'=>(int)round($total/1024), 'gros'=>(int)round($plusGros/1024), 'shops'=>count($shards),
      'fix'=>"Un commerce dépasse 6 Mo de clients. Tout fonctionne encore, mais prévenez-moi pour passer au stockage par tranches."];

    // 9. espace disque
    $free = @disk_free_space(DATA_DIR);
    $out[] = ['k'=>'disk','ok'=>$free === false || $free > 20*1024*1024,
      'label'=>"Espace disque suffisant",
      'n'=>$free ? round($free/1048576) : 0,
      'fix'=>"Moins de 20 Mo libres : libérez de la place, sinon les écritures échoueront."];

    json_out(['ok'=>true,'checks'=>$out]);
  }

  /* Suppression en un clic des comptes de démonstration. */
  if ($a === 'demo_clean') {
    $del = [];
    foreach ($db['shops'] as $sh)
      if (preg_match('/@(exemple|example|demo|test)\.(fr|com|org)$/i', $sh['email'] ?? '')) $del[] = $sh['id'];
    if (!$del) json_out(['ok'=>true,'n'=>0]);
    foreach ($del as $did) shop_delete_account($db, $did);
    json_out(['ok'=>true,'n'=>count($del)]);
  }

  /* Inscription publique ouverte ou fermée. */
  if ($a === 'signup_set') {
    $db['settings']['signupOpen'] = !empty($_POST['open']);
    if (isset($_POST['grace'])) $db['settings']['grace'] = max(0, min(365, (int)$_POST['grace']));
    db_save($db);
    json_out(['ok'=>true,'open'=>$db['settings']['signupOpen'],'grace'=>$db['settings']['grace'] ?? 14]);
  }

  /* Identifiants du propriétaire. Si un mot de passe existe déjà,
     l'ancien est exigé — même connecté. */
  if ($a === 'admin_set') {
    $cur = $db['settings']['admin'] ?? [];
    $u = mb_strtolower(trim($_POST['user'] ?? ''));
    $new = (string)($_POST['new'] ?? '');
    if (!email_ok($u)) json_out(['ok'=>false,'error'=>'user'],400);
    if (strlen($new) < 10) json_out(['ok'=>false,'error'=>'short'],400);
    $viaKey = (($_SESSION['admin_via'] ?? '') === 'key');   // entré par clé de secours = réinitialisation autorisée
    if (!$viaKey && !empty($cur['passHash']) && !password_verify((string)($_POST['old'] ?? ''), $cur['passHash']))
      json_out(['ok'=>false,'error'=>'old'],403);
    $db['settings']['admin'] = ['user'=>$u, 'passHash'=>password_hash($new, PASSWORD_DEFAULT), 'at'=>max(now(), (int)($cur['at'] ?? 0) + 1)]
      + (isset($cur['totp']) ? ['totp'=>$cur['totp']] : []);   // changer le mot de passe ne désactive pas la 2FA
    db_save($db);
    $_SESSION['admin_v'] = $db['settings']['admin']['at'];   // je reste connecté, les autres non
    json_out(['ok'=>true]);
  }

  /* ---- Double authentification ---- */
  if ($a === 'totp_new' || $a === 'totp_on' || $a === 'totp_off') {
    $cur = $db['settings']['admin'] ?? [];
    if (empty($cur['passHash'])) json_out(['ok'=>false,'error'=>'nopass'],400);
    if (!rate_hit($db, 'totpset:' . client_ip(), 20, 900)) { db_save($db); json_out(['ok'=>false,'error'=>'ratelimit'],429); }
    if ($a === 'totp_new') {
      $_SESSION['totp_new'] = b32_random();
      db_save($db);
      json_out(['ok'=>true,'secret'=>$_SESSION['totp_new'],
        'uri'=>'otpauth://totp/Fidelo:console?secret=' . $_SESSION['totp_new'] . '&issuer=Fidelo']);
    }
    $code = preg_replace('/\s+/', '', (string)($_POST['code'] ?? ''));
    $rec = [];
    if ($a === 'totp_on') {
      $sec = (string)($_SESSION['totp_new'] ?? '');
      $step = $sec !== '' ? totp_step($sec, $code) : 0;
      if (!$step) { db_save($db); json_out(['ok'=>false,'error'=>'code'],403); }
      for ($i = 0; $i < 8; $i++) $rec[] = bin2hex(random_bytes(5));
      $db['settings']['admin']['totp'] = ['sec'=>$sec, 'last'=>$step, 'rec'=>array_map(fn($r) => hash('sha256', $r), $rec)];
      unset($_SESSION['totp_new']);
    } else {
      if (!admin_2fa_check($db, $code)) { db_save($db); json_out(['ok'=>false,'error'=>'code'],403); }
      unset($db['settings']['admin']['totp']);
    }
    /* les AUTRES sessions de console sont fermées */
    $db['settings']['admin']['at'] = max(now(), (int)($cur['at'] ?? 0) + 1);
    db_save($db);
    $_SESSION['admin_v'] = $db['settings']['admin']['at'];
    json_out(['ok'=>true,'recovery'=>$rec]);
  }

  /* ---- Kits comptoir (commandes payées par Stripe, cf. kit.php) ---- */
  if ($a === 'kit_list' || $a === 'kit_set') {
    if ($a === 'kit_set') {
      $sh = &shop_ref($db, (string)($_POST['id'] ?? '')); if (!$sh) json_out(['ok'=>false,'error'=>'notfound'],404);
      $st = (string)($_POST['st'] ?? '');
      if (!isset(KIT_ST[$st])) json_out(['ok'=>false,'error'=>'st'],400);
      $found = false; $avant = ''; $kk = [];
      foreach ($sh['kits'] ?? [] as $i => $k) if (($k['id'] ?? '') === ($_POST['k'] ?? '')) {
        $found = true; $avant = $k['st'] ?? '';
        $sh['kits'][$i]['st'] = $st; $sh['kits'][$i]['stAt'] = now();
        if (isset($_POST['track'])) $sh['kits'][$i]['track'] = mb_substr(trim((string)$_POST['track']), 0, 60);
        $kk = $sh['kits'][$i];
      }
      if (!$found) json_out(['ok'=>false,'error'=>'kit'],404);
      db_save($db);
      /* Le commerçant est prévenu quand son kit part (ou l'attend). */
      if ($st !== $avant && in_array($st, ['expedie','pret'], true)) {
        $txt = $st === 'expedie'
          ? "Bonjour,\n\nVotre kit comptoir Fidelo est en route 📦" . (($kk['track'] ?? '') !== '' ? "\nSuivi La Poste : " . $kk['track'] . "\nhttps://www.laposte.fr/outils/suivre-vos-envois?code=" . rawurlencode($kk['track']) : '')
          : "Bonjour,\n\nVotre kit comptoir Fidelo est prêt ✅\nRetrait : " . kit_retrait_txt();
        kit_mail((string)$sh['email'], $st === 'expedie' ? 'Votre kit Fidelo est en route 📦' : 'Votre kit Fidelo est prêt ✅',
          $txt . "\n\nPosez la carte de comptoir près de la caisse et suivez le guide dans votre espace Fidelo.\n\nL'équipe Fidelo");
      }
    }
    $out = [];
    foreach ($db['shops'] as $o) foreach ($o['kits'] ?? [] as $k)
      $out[] = ['shop'=>$o['id'], 'shopName'=>$o['name'], 'email'=>$o['email'], 'id'=>$k['id'] ?? '', 'at'=>(int)($k['at'] ?? 0),
        'st'=>$k['st'] ?? 'paye', 'dl'=>$k['dl'] ?? 'livraison', 'amt'=>(int)($k['amt'] ?? 0), 'name'=>$k['name'] ?? '',
        'tel'=>$k['tel'] ?? '', 'adr'=>$k['adr'] ?? '', 'track'=>$k['track'] ?? ''];
    usort($out, fn($x, $y) => (($y['st'] === 'paye') <=> ($x['st'] === 'paye')) ?: $y['at'] - $x['at']);
    json_out(['ok'=>true, 'kits'=>$out]);
  }

  /* Fiche commerce : le propriétaire corrige nom, type, e-mail. */
  if ($a === 'shop_edit') {
    $sh = &shop_ref($db, $_POST['id'] ?? ''); if (!$sh) json_out(['ok'=>false,'error'=>'notfound'],404);
    $name = mb_substr(trim($_POST['name'] ?? ''), 0, 60);
    $email = mb_strtolower(trim($_POST['email'] ?? ''));
    if ($name === '') json_out(['ok'=>false,'error'=>'name'],400);
    if (!email_ok($email)) json_out(['ok'=>false,'error'=>'email'],400);
    foreach ($db['shops'] as $o)                       // e-mail unique
      if ($o['id'] !== $sh['id'] && mb_strtolower($o['email']) === $email)
        json_out(['ok'=>false,'error'=>'exists'],400);
    $sh['name'] = $name; $sh['email'] = $email;
    $t = trim($_POST['type'] ?? '');
    if (in_array($t, ['Café','Restaurant','Boulangerie','Salon','Commerce'], true)) $sh['type'] = $t;
    $sh['brandAt'] = now();                            // logo/bandeau à régénérer
    foreach (glob(__DIR__ . '/data/brand/' . $sh['id'] . '-*-*.png') ?: [] as $f) @unlink($f);
    db_save($db);
    json_out(['ok'=>true]);
  }

  /* Suppression d'un commerce — le nom exact est exigé en confirmation. */
  if ($a === 'shop_del') {
    $id = (string)($_POST['id'] ?? '');
    $sh = null;
    foreach ($db['shops'] as $o) if ($o['id'] === $id) { $sh = $o; break; }
    if (!$sh) json_out(['ok'=>false,'error'=>'notfound'],404);
    if (trim((string)($_POST['confirm'] ?? '')) !== $sh['name']) json_out(['ok'=>false,'error'=>'confirm'],400);
    $nCli = (int)($sh['nClients'] ?? 0);
    /* jamais un abonnement qui continue à prélever un compte supprimé — sauf si
       le propriétaire force (il résilie alors lui-même chez Stripe / Google Play) */
    if (empty($_POST['force']) && (!st_cancel_shop($db, $sh) || !gp_cancel_shop($db, $sh))) json_out(['ok'=>false,'error'=>'billing'],502);
    shop_delete_account($db, $id);      // fiche, clients, cartes, statistiques, badges, images
    json_out(['ok'=>true,'clients'=>$nCli]);
  }

  /* Les clients d'un commerce, vus depuis la console. */
  if ($a === 'shop_clients') {
    $wanted = (string)($_POST['id'] ?? '');
    shop_hydrate($db, $wanted);
    $sh = null;
    foreach ($db['shops'] as $o) if ($o['id'] === $wanted) { $sh = $o; break; }
    if (!$sh) json_out(['ok'=>false,'error'=>'notfound'],404);
    $list = [];
    foreach ($sh['clients'] ?? [] as $c) $list[] = [
      'id'=>$c['id'],'name'=>$c['name'],'tel'=>$c['tel'] ?? '','points'=>(int)$c['points'],
      'visits'=>(int)$c['visits'],'card'=>$c['card'] ?? '','last'=>(int)($c['last'] ?? 0)];
    usort($list, fn($a2,$b2) => $b2['last'] <=> $a2['last']);
    json_out(['ok'=>true,'shop'=>['id'=>$sh['id'],'name'=>$sh['name']],'clients'=>$list]);
  }

  /* Ouvrir l'espace d'un commerçant pour l'aider (dépannage). */
  if ($a === 'impersonate') {
    $sh = null;
    foreach ($db['shops'] as $o) if ($o['id'] === ($_POST['id'] ?? '')) { $sh = $o; break; }
    if (!$sh) json_out(['ok'=>false,'error'=>'notfound'],404);
    $_SESSION['shop_id'] = $sh['id'];
    $_SESSION['sessV'] = (int)($sh['sessV'] ?? 0); $_SESSION['devT'] = '';
    $_SESSION['csrf'] = tok(24);
    $_SESSION['as_admin'] = true;                      // trace : session ouverte par le propriétaire
    json_out(['ok'=>true,'url'=>($base ?: '') . '/index.php']);
  }

  if ($a === 'gw_set') {
    /* Google Wallet : Issuer ID + JSON du compte de service.
       Le JSON n'est jamais renvoyé au navigateur (comme un mot de passe). */
    $issuer = preg_replace('/[^0-9]/', '', $_POST['issuer'] ?? '');
    $sa = trim((string)($_POST['sa'] ?? ''));
    $db['settings']['gw'] = $db['settings']['gw'] ?? [];
    if ($issuer !== '') $db['settings']['gw']['issuer'] = $issuer;
    $db['settings']['gw']['live'] = !empty($_POST['live']);
    if ($sa !== '' && $sa !== '••••••••') {
      $j = json_decode($sa, true);
      if (!$j || empty($j['client_email']) || empty($j['private_key']))
        json_out(['ok'=>false,'error'=>'json'],400);
      $db['settings']['gw']['sa'] = $sa;
      unset($db['settings']['gw']['tok']);           // nouveau compte → nouveau jeton
    }
    db_save($db);
    $c = gw_conf($db);
    json_out(['ok'=>true,'ready'=>$c['ok'],'email'=>$c['email']]);
  }

  if ($a === 'gw_test') {
    /* Vérifie la chaîne complète : jeton OAuth + accès à l'émetteur. */
    $c = gw_conf($db);
    if (!$c['ok']) json_out(['ok'=>false,'error'=>'config']);
    if (!gw_token($db)) json_out(['ok'=>false,'error'=>'token',
      'hint'=>"Clé du compte de service refusée par Google."]);
    $r = gw_api($db, 'GET', '/issuer/' . rawurlencode($c['issuer']));
    if ($r['code'] === 200) json_out(['ok'=>true,'name'=>$r['body']['name'] ?? $c['issuer']]);
    if ($r['code'] === 403) json_out(['ok'=>false,'error'=>'access',
      'hint'=>"Ajoutez " . $c['email'] . " comme utilisateur (rôle Developer) dans pay.google.com/business/console."]);
    if ($r['code'] === 404) json_out(['ok'=>false,'error'=>'issuer','hint'=>"Issuer ID introuvable."]);
    json_out(['ok'=>false,'error'=>'http'.$r['code'],'hint'=>substr(json_encode($r['body']),0,300)]);
  }

  if ($a === 'stripe_set') {
    /* Clé secrète + secret de webhook : jamais renvoyés au navigateur
       (comme le JSON Google Wallet ci-dessus). '••••••••' = inchangé. */
    $sec = trim((string)($_POST['secret'] ?? ''));
    $wh  = trim((string)($_POST['whsec'] ?? ''));
    $db['settings']['stripe'] = $db['settings']['stripe'] ?? [];
    if ($sec !== '' && $sec !== '••••••••') {
      if (!preg_match('/^sk_(live|test)_/', $sec)) json_out(['ok'=>false,'error'=>'secret'],400);
      $db['settings']['stripe']['secret'] = $sec;
    }
    if ($wh !== '' && $wh !== '••••••••') {
      if (!preg_match('/^whsec_/', $wh)) json_out(['ok'=>false,'error'=>'whsec'],400);
      $db['settings']['stripe']['whsec'] = $wh;
    }
    db_save($db);
    json_out(['ok'=>true,'ready'=>st_on($db)]);
  }

  if ($a === 'ig_set') {
    /* Jeton Meta : vérifié auprès de Meta avant d'être gardé, jamais renvoyé. */
    if (!empty($_POST['clear'])) {
      unset($db['settings']['ig']['token'], $db['settings']['ig']['user_id'], $db['settings']['ig']['username']);
      $db['settings']['ig']['actif'] = false;
      db_save($db); json_out(['ok'=>true]);
    }
    $k = trim((string)($_POST['token'] ?? ''));
    if ($k !== '' && $k !== '••••••••') {
      if (!preg_match('/^[A-Za-z0-9_-]{50,600}$/', $k)) json_out(['ok'=>false,'hint'=>'Jeton mal copié (espaces ou morceau manquant ?).']);
      $c = ig_compte($k);
      if (!$c['ok']) json_out($c);
      $db['settings']['ig'] = array_merge($db['settings']['ig'] ?? [], ['token'=>$k, 'user_id'=>$c['id'], 'username'=>$c['username']]);
    }
    if (empty($db['settings']['ig']['token'])) json_out(['ok'=>false,'hint'=>'Collez d’abord le jeton.']);
    $db['settings']['ig']['actif'] = !empty($_POST['actif']);
    db_save($db);
    json_out(['ok'=>true,'username'=>$db['settings']['ig']['username'] ?? '']);
  }

  if ($a === 'ig_now') {
    @set_time_limit(300);
    session_write_close();
    json_out(ig_publier_suivant(($_POST['type'] ?? '') === 'reel' ? 'reel' : 'image'));
  }

  if ($a === 'places_set') {
    /* Clé Google Places (API New) : jamais renvoyée au navigateur.
       '••••••••' = inchangée ; vide + clear=1 = supprimée. */
    $k = trim((string)($_POST['key'] ?? ''));
    $db['settings']['places'] = $db['settings']['places'] ?? [];
    if (!empty($_POST['clear'])) unset($db['settings']['places']['key']);
    elseif ($k !== '' && $k !== '••••••••') {
      if (!preg_match('/^[A-Za-z0-9_-]{20,80}$/', $k)) json_out(['ok'=>false,'error'=>'key'],400);
      $db['settings']['places']['key'] = $k;
    }
    db_save($db);
    json_out(['ok'=>true,'ready'=>places_on($db)]);
  }

  if ($a === 'places_test') {
    if (!places_on($db)) json_out(['ok'=>false,'error'=>'off','hint'=>'Aucune clé enregistrée.']);
    $l = places_search($db, 'Tour Eiffel', $code, $gerr);
    if ($code === 200) json_out(['ok'=>true,'n'=>count($l)]);
    /* Un 403 Google peut avoir plusieurs causes : on traduit la raison exacte. */
    $g = (string)$gerr;
    if (stripos($g, 'SERVICE_DISABLED') !== false || stripos($g, 'has not been used') !== false)
      $hint = "« Places API (New) » n'est pas activée sur le projet de cette clé : Google Cloud → API et services → Bibliothèque → « Places API (New) » → Activer (puis attendre 2-3 min).";
    elseif (stripos($g, 'API_KEY_SERVICE_BLOCKED') !== false || stripos($g, 'are blocked') !== false)
      $hint = "La clé est restreinte et « Places API (New) » n'est pas dans sa liste : Identifiants → la clé → Restrictions d'API → cocher « Places API (New) » → Enregistrer.";
    elseif (stripos($g, 'BILLING') !== false || stripos($g, 'billing') !== false)
      $hint = "Facturation non activée sur le projet : Google Cloud → Facturation → associer un compte de facturation (Google Maps Platform l'exige, avec 200 $/mois offerts).";
    elseif (stripos($g, 'REFERRER') !== false || stripos($g, 'referer') !== false || stripos($g, 'IP_ADDRESS') !== false || stripos($g, 'ANDROID') !== false || stripos($g, 'IOS') !== false)
      $hint = "Restriction d'application incompatible : Identifiants → la clé → Restrictions d'application → « Aucune » (c'est le serveur qui appelle Google).";
    elseif ($code === 400 || stripos($g, 'API_KEY_INVALID') !== false)
      $hint = 'Clé invalide (mal copiée ?).';
    elseif ($code === 0)
      $hint = 'Google injoignable depuis le serveur.';
    else
      $hint = "Clé refusée (HTTP $code).";
    json_out(['ok'=>false,'error'=>'http'.$code,'hint'=>$hint,'google'=>$g]);
  }

  /* ---- Badges NFC (registre data/badges.json, verrou dédié) ---- */
  if (in_array($a, ['badge_list','badge_add','badge_toggle','badge_del','badge_reset','badge_key'], true)) {
    $sid = (string)($_POST['id'] ?? '');
    $shopOk = false; foreach ($db['shops'] as $s0) if ($s0['id'] === $sid) { $shopOk = true; break; }
    if (!$shopOk) json_out(['ok'=>false,'error'=>'shop'],404);
    $BL = db_lock('badges');
    $all = badges_load();
    $bid = (string)($_POST['b'] ?? '');
    if ($a !== 'badge_list' && $a !== 'badge_add' && (!isset($all[$bid]) || $all[$bid]['shop'] !== $sid)) json_out(['ok'=>false,'error'=>'badge'],404);
    $origin = (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
    if ($a === 'badge_add') {
      $kind = ($_POST['kind'] ?? '') === 'inscription' ? 'inscription' : 'point';
      $c213 = ($_POST['kind'] ?? '') === 'point213';
      if (count(badges_of($sid)) >= 20) json_out(['ok'=>false,'error'=>'max']);
      /* Puce déjà programmée (parfois verrouillée) qu'on donne à un autre commerce : on
         reprend son code. Impossible en 424 DNA, dont la clé est dans la puce. */
      $bid = strtoupper(trim((string)($_POST['code'] ?? '')));
      if (preg_match('/[?&]B=([A-Z0-9]+)/', $bid, $m)) $bid = $m[1];      // lien entier collé
      if ($bid !== '' && (!badge_id_ok($bid) || isset($all[$bid]) || ($kind === 'point' && !$c213))) json_out(['ok'=>false,'error'=>'code']);
      while ($bid === '' || isset($all[$bid])) $bid = strtoupper(bin2hex(random_bytes(4)));
      $all[$bid] = ['shop'=>$sid, 'kind'=>$kind, 'label'=>mb_substr(trim((string)($_POST['label'] ?? '')), 0, 40),
        'on'=>true, 'created'=>now(), 'n'=>0];
      if ($c213) { $all[$bid]['chip'] = '213'; $all[$bid]['ctr'] = -1; }
      elseif ($kind === 'point') {
        $all[$bid]['key'] = !empty($_POST['factory']) ? str_repeat('0', 32) : strtoupper(bin2hex(random_bytes(16)));
        $all[$bid]['ctr'] = -1;
      }
      badges_save($all);
    } elseif ($a === 'badge_toggle') { $all[$bid]['on'] = empty($all[$bid]['on']); badges_save($all); }
    elseif ($a === 'badge_del') { unset($all[$bid]); badges_save($all); }
    elseif ($a === 'badge_reset') {   // puce reprogrammée / remplacée : on oublie UID et compteur
      if (($all[$bid]['kind'] ?? '') === 'point') { badge_oublie($all[$bid]); badges_save($all); }
    } elseif ($a === 'badge_key') {
      json_out(['ok'=>true, 'key'=>(string)($all[$bid]['key'] ?? '')]);
    }
    $out = [];
    foreach ($all as $id => $b) if ($b['shop'] === $sid) $out[] = ['id'=>$id, 'kind'=>$b['kind'], 'label'=>$b['label'] ?? '',
      'on'=>!empty($b['on']), 'n'=>(int)($b['n'] ?? 0), 'last'=>(int)($b['last'] ?? 0), 'uid'=>$b['uid'] ?? '', 'chip'=>$b['chip'] ?? '', 'refus'=>(int)($b['refus'] ?? 0), 'autre'=>$b['autre'] ?? '',
      'factory'=>($b['key'] ?? '') === str_repeat('0', 32), 'url'=>badge_url($origin, $id, $b)];
    $res = ['ok'=>true, 'badges'=>$out];
    if ($a === 'badge_add' && isset($all[$bid]['key'])) $res['key'] = $all[$bid]['key'];
    json_out($res);
  }

  if ($a === 'gp_set') {
    /* Google Play Billing : JSON du compte de service (jamais renvoyé au
       navigateur) + nom du paquet. Le secret du webhook RTDN est créé une fois. */
    $sa = trim((string)($_POST['sa'] ?? ''));
    $pkg = trim((string)($_POST['pkg'] ?? ''));
    $db['settings']['gplay'] = $db['settings']['gplay'] ?? [];
    if ($pkg !== '') {
      if (!preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', $pkg)) json_out(['ok'=>false,'error'=>'pkg'],400);
      $db['settings']['gplay']['pkg'] = $pkg;
    }
    if (!empty($_POST['clear'])) unset($db['settings']['gplay']['sa']);
    elseif ($sa !== '' && $sa !== '••••••••') {
      $j = json_decode($sa, true);
      if (!$j || empty($j['client_email']) || empty($j['private_key'])) json_out(['ok'=>false,'error'=>'json'],400);
      $db['settings']['gplay']['sa'] = ['client_email'=>$j['client_email'], 'private_key'=>$j['private_key']];
      @unlink(DATA_DIR . '/gplay-token.json');
    }
    if (empty($db['settings']['gplay']['hook'])) $db['settings']['gplay']['hook'] = bin2hex(random_bytes(16));
    db_save($db);
    json_out(['ok'=>true,'ready'=>gp_on($db)]);
  }

  if ($a === 'ap_csr') {
    /* Apple Wallet : la clé privée est créée et gardée ici ; seule la
       demande (sans secret) est téléchargée. */
    $csr = aw_csr($db);
    if ($csr === null) json_out(['ok'=>false,'hint'=>'OpenSSL refuse de créer la clé sur ce serveur : ' . (openssl_error_string() ?: 'raison inconnue')]);
    if (!db_save($db)) json_out(['ok'=>false,'hint'=>'Écriture impossible dans data/.']);
    json_out(['ok'=>true,'csr'=>$csr]);
  }
  if ($a === 'ap_cert') {
    $bin = (string)base64_decode((string)($_POST['cer'] ?? ''), true);
    if ($bin === '' || strlen($bin) > 20000) json_out(['ok'=>false,'hint'=>'Fichier illisible.']);
    $err = aw_cert_set($db, $bin);
    if ($err !== '') json_out(['ok'=>false,'hint'=>$err]);
    db_save($db);
    json_out(['ok'=>true]);
  }
  if ($a === 'ap_set') {
    if (isset($db['settings']['aw'])) $db['settings']['aw']['live'] = !empty($_POST['live']);
    $db['settings']['apple'] = $db['settings']['apple'] ?? [];
    $db['settings']['apple']['sansTest'] = empty($_POST['test']);
    db_save($db);
    json_out(['ok'=>true]);
  }
  if ($a === 'ap_test') {
    /* Chaîne complète : signature, service web, liaison avec les serveurs Apple. */
    $c = aw_conf($db); $r = [];
    if (!$c['ok']) json_out(['ok'=>false,'l'=>[[false,'Aucun certificat Apple Wallet enregistré.']]]);
    $r[] = [$c['exp'] > now(), 'Certificat valable jusqu’au ' . date('d/m/Y', $c['exp'])];
    $faux = ['id'=>'test','name'=>'Test','rewards'=>[['pts'=>10,'t'=>'Un café']]];
    $r[] = [aw_build($db, $faux, ['points'=>3,'name'=>'Test'], 'TEST') !== null, 'Création et signature d’une carte'];
    $ch = curl_init(aw_base() . '/applewallet.php/v1/ping');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>10, CURLOPT_HTTPHEADER=>['Authorization: ApplePass essai']]);
    $rep = trim((string)curl_exec($ch)); curl_close($ch);
    $r[] = [$rep === 'ok', 'Mise à jour des cartes' . ($rep === 'entete' ? ' : le serveur efface l’en-tête Authorization' : ($rep === 'ok' ? '' : ' : adresse injoignable'))];
    $h2 = defined('CURL_VERSION_HTTP2') && (curl_version()['features'] & CURL_VERSION_HTTP2);
    if ($h2) {
      /* jeton d'iPhone volontairement faux : « BadDeviceToken » prouve que le certificat est accepté */
      $pem = tempnam(AW_DIR, 'k'); file_put_contents($pem, $c['cert'] . "\n" . $c['key']);
      $ch = curl_init(AW_APNS . str_repeat('0', 64));
      curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>'{}', CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>15,
        CURLOPT_HTTP_VERSION=>CURL_HTTP_VERSION_2_0, CURLOPT_SSLCERT=>$pem, CURLOPT_HTTPHEADER=>['apns-topic: ' . $c['pass']]]);
      $rep = (string)curl_exec($ch); $e = curl_error($ch); curl_close($ch); @unlink($pem);
      $r[] = [str_contains($rep, 'BadDeviceToken'), 'Notifications Apple' . (str_contains($rep, 'BadDeviceToken') ? '' : ' : ' . mb_substr($rep . $e, 0, 120))];
    } else $r[] = [false, 'Notifications Apple : HTTP/2 absent de cet hébergement'];
    json_out(['ok'=>!array_filter($r, fn($x) => !$x[0]), 'l'=>$r]);
  }

  if ($a === 'gp_test') {
    if (!gp_on($db)) json_out(['ok'=>false,'hint'=>'Aucun compte de service enregistré.']);
    if (!gp_token($db)) json_out(['ok'=>false,'hint'=>'Clé du compte de service refusée par Google.']);
    $r = gp_api($db, 'GET', 'subscriptions');
    if ($r['code'] === 200) {
      $ids = array_map(fn($x) => $x['productId'] ?? '', $r['body']['subscriptions'] ?? []);
      json_out(['ok'=>true,'subs'=>$ids]);
    }
    $msg = (string)($r['body']['error']['message'] ?? '');
    $hint = $r['code'] === 403 ? "Accès refusé : invitez l'e-mail du compte de service dans la Play Console (Utilisateurs et autorisations) avec « Afficher les données financières » et « Gérer les commandes et abonnements », et activez « Google Play Android Developer API » sur son projet Google Cloud."
          : ($r['code'] === 404 ? "Application introuvable : vérifiez le nom du paquet (et qu'une version a bien été envoyée sur la Play Console)." : 'Erreur Google HTTP ' . $r['code']);
    json_out(['ok'=>false,'hint'=>$hint,'detail'=>mb_substr($msg, 0, 300)]);
  }

  if ($a === 'stripe_prices') {
    /* Crée (si besoin) les 3 tarifs Fidelo sur Stripe. Idempotent. */
    $r = st_ensure_prices($db);
    json_out($r, $r['ok']?200:500);
  }

  json_out(['ok'=>false,'error'=>'unknown'],400);
}

/* ---- données pour l'affichage ---- */
$acsrf = $_SESSION['acsrf'] ?? '';
$db = $isAdmin ? db_load() : ['shops'=>[]];
$shops = $db['shops'] ?? [];
$actifs = array_filter($shops, fn($s)=>($s['status']??'')==='active');
$essais = count(array_filter($shops, fn($s)=>($s['status']??'')==='trial'));
$impayes = count(array_filter($shops, fn($s)=>($s['status']??'')==='impaye'));

/* Revenus réels par formule. L'à-vie est un paiement ponctuel (pas un
   abonnement) : il alimente le cumulé « à vie », jamais le MRR. */
function shop_mrr(array $s): float {
  if (($s['status'] ?? '') !== 'active') return 0;
  $p = plan_of($s);
  if ($p === 'mensuel') return TARIFS['mensuel'];
  if ($p === 'annuel')  return TARIFS['annuel'] / 12;
  return 0;   // découverte (gratuit) ou à vie (hors MRR)
}
$planActifs = ['mensuel'=>0,'annuel'=>0,'avie'=>0,'decouverte'=>0];
foreach ($actifs as $s) $planActifs[plan_of($s)]++;
$mrr = 0; foreach ($actifs as $s) $mrr += shop_mrr($s);
$avieTotal = $planActifs['avie'] * TARIFS['avie'];
$te = ['Café'=>'☕','Restaurant'=>'🍽️','Boulangerie'=>'🥐','Salon'=>'💈','Commerce'=>'🛍️'];
$stl = ['active'=>'Actif','trial'=>'Essai','impaye'=>'Impayé','annule'=>'Annulé'];
$pll = ['decouverte'=>'Mois offert ('.PLAN_FREE_MAX.' max)','mensuel'=>'Mensuel','annuel'=>'Annuel','avie'=>'À vie'];
function ini2($n){return strtoupper(mb_substr(preg_replace('/\s+/','',$n),0,2));}

/* Dernière activité réelle d'un commerce : connexion mot de passe OU
   déverrouillage par code (qui prolonge l'appareil de confiance) — sinon un
   commerçant qui n'utilise que le code serait signalé "inactif" à tort. */
function shop_last_active(array $s): int {
  $t = (int)($s['lastLogin'] ?? $s['createdAt'] ?? 0);
  foreach (($s['devices'] ?? []) as $d) $t = max($t, (int)($d['at'] ?? 0));
  return $t;
}
/* Alerte churn : commerces non annulés sans activité depuis CHURN_DAYS. */
$churnDays = 14;
$inactifs = [];
foreach ($shops as $s) {
  if (($s['status'] ?? '') === 'annule') continue;
  $la = shop_last_active($s);
  $days = $la ? intdiv(now() - $la, 86400) : null;
  if ($days === null || $days >= $churnDays) $inactifs[] = ['s' => $s, 'days' => $days];
}
usort($inactifs, fn($x, $y) => ($y['days'] ?? PHP_INT_MAX) <=> ($x['days'] ?? PHP_INT_MAX));
?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="<?= e($base) ?>/logo.svg"><link rel="apple-touch-icon" href="<?= e($base) ?>/apple-touch-icon.png">
<title>Console Fidelo</title><meta name="theme-color" content="#000000">
<link rel="preload" href="fonts/outfit-800.woff2" as="font" type="font/woff2" crossorigin>
<style>
:root{--em:#00d64f;--em-d:#00b843;--or:#00d64f;--or-l:#7dffaa;--iv:#000000;--me:#111111;--me-d:#2a2a2a;--card:#fff;--line:#2a2a2a;--text:#1c2a25;--muted:#5a675f;--faint:#8a958e;--deep:#000000;--deep2:#111111;
--good:#00d64f;--good-b:#e2f1ea;--warn:#ffb020;--warn-b:#f7ecd6;--bad:#ff5a4f;--bad-b:#f7e2dc;--off:#8a958e;--off-b:#E2F2F4;
--disp:"Outfit",system-ui,sans-serif;--body:"Outfit",system-ui,sans-serif;--mono:"Outfit",monospace;}
@media(prefers-color-scheme:dark){:root{--em:#3dff7f;--em-d:#00b843;--or:#00d64f;--iv:#000000;--me:#0b0b0b;--me-d:#183B45;--card:#0E323C;--line:#1C4650;--text:#e6efea;--muted:#9fc4cc;--faint:#728178;
--good:#3dff7f;--good-b:#12312a;--warn:#e0b25f;--warn-b:#33280f;--bad:#e07a63;--bad-b:#3a201a;--off:#728178;--off-b:#1c2c25;}}
*{box-sizing:border-box}body{margin:0;background:var(--iv);color:var(--text);font-family:var(--body);-webkit-font-smoothing:antialiased}
h1,h2,h3{font-family:var(--disp);font-weight:600;letter-spacing:-.02em;margin:0}button{font-family:inherit;cursor:pointer;border:0;background:none;color:inherit}input,select{font-family:inherit}
.mono{font-family:var(--mono);font-variant-numeric:tabular-nums}
.wrap{max-width:1080px;margin:0 auto;padding:20px 20px 60px}
.head{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:22px}
.logo{display:flex;align-items:center;gap:10px}.logo .m{width:42px;height:42px;border-radius:12px;background:linear-gradient(150deg,var(--deep),var(--em-d));color:#fff;display:grid;place-items:center;font-family:var(--disp);font-weight:700;font-size:20px}
.logo .t{font-family:var(--disp);font-weight:700;font-size:20px}.logo .t i{color:var(--or);font-style:normal}.logo .s{font-size:11px;color:var(--faint);font-family:var(--mono)}
.btn{display:inline-flex;align-items:center;gap:8px;padding:11px 18px;border-radius:11px;font-weight:600;font-size:14px}.btn-p{background:var(--em);color:#fff}.btn-p svg{width:16px;height:16px}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:18px}@media(max-width:820px){.kpis{grid-template-columns:1fr 1fr}}
.kpi{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:16px}.kpi.hero{background:linear-gradient(160deg,var(--deep),var(--deep2));color:#eef7f2;border-color:transparent}
.kpi .k{font-size:12px;color:var(--muted)}.kpi.hero .k{color:var(--or-l)}.kpi .v{font-family:var(--disp);font-weight:700;font-size:29px;margin-top:8px}.kpi.hero .v{color:#fff}.kpi .sub{font-size:12px;color:var(--faint);margin-top:6px}.kpi.hero .sub{color:rgba(238,247,242,.6)}
.panel{background:var(--card);border:1px solid var(--line);border-radius:18px;padding:18px}
.ph{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px}.ph h3{font-size:16px}.ph .n{font-size:12px;color:var(--faint)}
.tbl{width:100%;border-collapse:collapse}.tbl th{text-align:left;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);font-weight:600;padding:0 10px 10px;font-family:var(--mono)}
.tbl td{padding:12px 10px;border-top:1px solid var(--line);font-size:14px}.tbl td.r{text-align:right}
.mrow{display:flex;align-items:center;gap:11px}.mrow .av{width:38px;height:38px;border-radius:11px;background:var(--me);color:var(--em-d);display:grid;place-items:center;font-weight:600;font-size:13px}
.mrow .nm{font-weight:600}.mrow .tp{font-size:11.5px;color:var(--faint)}
.pill{display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:99px;font-size:12px;font-weight:600}.pill .dot{width:7px;height:7px;border-radius:50%}
.pill.active{background:var(--good-b);color:var(--good)}.pill.active .dot{background:var(--good)}
.pill.trial{background:var(--warn-b);color:var(--warn)}.pill.trial .dot{background:var(--warn)}
.pill.impaye{background:var(--bad-b);color:var(--bad)}.pill.impaye .dot{background:var(--bad)}
.pill.annule{background:var(--off-b);color:var(--off)}.pill.annule .dot{background:var(--off)}
select.st{padding:7px 10px;border-radius:9px;border:1.5px solid var(--line);background:var(--card);color:var(--text);font-size:12.5px;font-weight:600}
.mrr{font-family:var(--mono);font-weight:600}.mrr.z{color:var(--faint)}
.gate{max-width:380px;margin:16vh auto;text-align:center;padding:0 20px}.gate .m{width:56px;height:56px;border-radius:16px;background:var(--deep);color:var(--or);display:grid;place-items:center;font-family:var(--disp);font-weight:700;font-size:26px;margin:0 auto 18px}
.gate input{width:100%;padding:13px;border-radius:12px;border:1.5px solid var(--line);background:var(--card);color:var(--text);font-size:15px;margin:14px 0 10px;text-align:center;font-family:var(--mono)}
.gate .btn{width:100%;justify-content:center}
.mask{position:fixed;inset:0;z-index:100;background:rgba(6,14,11,.5);display:none;place-items:center;padding:20px}.mask.on{display:grid}
@media(max-width:600px){.mask{padding:10px;align-items:start}.mask.on{display:grid}.dlg{max-height:94vh;padding:18px}}
.dlg{background:var(--card);border-radius:20px;padding:22px;max-width:400px;width:100%;max-height:88vh;overflow-y:auto;-webkit-overflow-scrolling:touch}.dlg h3{font-size:19px;margin-bottom:4px}.dlg .sub{font-size:13px;color:var(--muted);margin-bottom:12px}
.dlg label{display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px}.dlg .inp{width:100%;padding:12px;border-radius:11px;border:1.5px solid var(--line);background:var(--iv);color:#fff;font-size:14px}
.chips{display:flex;flex-wrap:wrap;gap:8px}.chip{padding:8px 12px;border-radius:10px;border:1.5px solid var(--line);font-size:13.5px;color:var(--muted)}.chip.on{border-color:var(--em);color:var(--em-d);font-weight:600}
.drow{display:flex;gap:9px;margin-top:16px}.drow .btn{flex:1;justify-content:center}.btn-g{background:var(--card);border:1.5px solid var(--line);color:var(--text)}
.toast{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);background:var(--deep);color:#eef7f2;padding:12px 18px;border-radius:12px;font-size:14px;z-index:200;opacity:0;transition:.3s;pointer-events:none}.toast.on{opacity:1}
@media(max-width:680px){.tbl thead{display:none}.tbl,.tbl tbody,.tbl tr,.tbl td{display:block}.tbl tr{border:1px solid var(--line);border-radius:14px;margin-bottom:10px;padding:6px}.tbl td{border:0;padding:6px 12px}.tbl td.r{text-align:left}}
.flogo{width:1.35em;height:1.35em;display:inline-block;vertical-align:-.32em;margin-right:.32em}
</style><link rel="stylesheet" href="cash-theme.css?v=4">
</head><body>
<?php if(!$isAdmin): ?>
<div class="gate">
  <div class="m">F</div><h2>Console Fidelo</h2>
  <p style="color:var(--muted);font-size:14px;margin-top:8px">Accès réservé au propriétaire.</p>
  <?php if (strlen(ADMIN_KEY) < 16 && !$hasPass): ?>
  <p style="color:#ff5a4f;font-size:13px;margin-top:10px;font-weight:600">⚠️ Aucun accès valide n'est configuré — la console reste fermée.</p>
  <?php endif; ?>
  <?php if (now() - (int)($_SESSION['k_ok'] ?? 0) <= 300): ?>
  <div style="margin-top:16px;text-align:left">
    <input class="inp" id="k2C" inputmode="numeric" autocomplete="one-time-code" placeholder="Code à 6 chiffres (ou code de secours)" autofocus style="width:100%">
    <button class="btn btn-p" id="k2Ok" style="width:100%;margin-top:12px">Valider</button>
    <div id="k2Msg" style="color:#ff5a4f;font-size:13px;margin-top:10px;min-height:18px"></div>
  </div>
  <script>
  document.getElementById('k2Ok').onclick=async()=>{
    const b=new URLSearchParams({a:'admin_key2fa',code:document.getElementById('k2C').value.trim()});
    const r=await fetch(location.pathname,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:b}).then(x=>x.json()).catch(()=>({ok:false}));
    if(r.ok)location.reload();
    else document.getElementById('k2Msg').textContent=r.error==='ratelimit'?'Trop de tentatives. Réessayez dans 15 minutes.'
      :r.error==='expired'?'Délai dépassé : rouvrez le lien avec la clé.':'Code incorrect.';};
  document.getElementById('k2C').addEventListener('keydown',e=>{if(e.key==='Enter')document.getElementById('k2Ok').click();});
  </script>
  <?php elseif ($hasPass): ?>
  <div style="margin-top:16px;text-align:left">
    <input class="inp" id="alU" type="email" placeholder="Votre e-mail" autocomplete="username" autofocus style="width:100%">
    <input class="inp" id="alP" type="password" placeholder="Mot de passe" autocomplete="current-password" style="width:100%;margin-top:8px">
    <?php if (admin_2fa_on($adminCfg)): ?><input class="inp" id="alC" inputmode="numeric" autocomplete="one-time-code" placeholder="Code 2FA (ou code de secours)" style="width:100%;margin-top:8px"><?php endif; ?>
    <button class="btn btn-p" id="alOk" style="width:100%;margin-top:12px">Entrer</button>
    <div id="alMsg" style="color:#ff5a4f;font-size:13px;margin-top:10px;min-height:18px"></div>
    <details style="margin-top:12px"><summary style="font-size:12.5px;color:var(--muted);cursor:pointer">Mot de passe perdu ?</summary>
      <p style="font-size:12.5px;color:var(--muted);margin-top:8px">Ouvrez <code>console.php?k=VOTRE_CLÉ</code> (la clé se trouve dans <code>config.ini</code>, à côté de <code>lib.php</code> sur votre serveur), puis redéfinissez votre mot de passe.</p>
    </details>
  </div>
  <script>
  document.getElementById('alOk').onclick=async()=>{
    const b=new URLSearchParams({a:'admin_login',user:document.getElementById('alU').value.trim(),pass:document.getElementById('alP').value,code:(document.getElementById('alC')||{}).value||''});
    const r=await fetch(location.pathname,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:b}).then(x=>x.json()).catch(()=>({ok:false}));
    if(r.ok)location.reload();
    else document.getElementById('alMsg').textContent=r.error==='ratelimit'
      ? 'Trop de tentatives. Réessayez dans 15 minutes.' : 'E-mail, mot de passe ou code incorrect.';};
  document.getElementById('alP').addEventListener('keydown',e=>{if(e.key==='Enter')document.getElementById('alOk').click();});
  </script>
  <?php else: ?>
  <form method="get" style="margin-top:14px"><input name="k" type="password" placeholder="Clé d'accès" autofocus><button class="btn btn-p" type="submit">Entrer</button></form>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="wrap">
  <?php if (!$hasPass): ?>
  <div style="background:#ff5a4f;color:#fff;padding:14px 16px;border-radius:12px;margin-bottom:16px;font-size:13.5px;font-weight:600;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
    <span style="flex:1">⚠️ Votre console n'est protégée que par la clé dans l'URL. Définissez un mot de passe.</span>
    <button class="btn" id="setPwBtn" style="background:#fff;color:#ff5a4f">Définir un mot de passe</button>
  </div>
  <?php elseif (($_SESSION['admin_via'] ?? '') === 'key'): ?>
  <div style="background:#1b1b1b;border:1.5px solid #00d64f;color:#fff;padding:14px 16px;border-radius:12px;margin-bottom:16px;font-size:13.5px;font-weight:600;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
    <span style="flex:1">🔑 Entré par la clé de secours : vous pouvez redéfinir votre e-mail et votre mot de passe sans l'ancien.</span>
    <button class="btn btn-p" id="setPwBtn">Redéfinir mon accès</button>
  </div>
  <?php endif; ?>
  <?php if (ADMIN_KEY === 'fidelo-admin-CHANGEZ-MOI' || strlen(ADMIN_KEY) < 16): ?>
  <div style="background:#ff5a4f;color:#fff;padding:12px 16px;border-radius:12px;margin-bottom:16px;font-size:13.5px;font-weight:600">⚠️ Sécurité : la clé admin par défaut est encore active. Renseignez ADMIN_KEY dans le fichier config.ini (à côté de lib.php) AVANT la mise en ligne.</div>
  <?php endif; ?>
  <div class="head">
    <div class="logo"><div class="m">F</div><div><div class="t">Console <svg class="flogo" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="15" fill="#00d64f"/><path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000"/><circle cx="22" cy="16.8" r="2.1" fill="#fff"/></svg>Fidelo</div><div class="s">PLATEFORME · PROPRIÉTAIRE</div></div></div>
    <button class="btn btn-g" id="pushBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)"><?= !empty($db['settings']['vapidPub'])?'🔔 Push activé':'🔔 Activer le push' ?></button>
    <button class="btn btn-g" id="secBtn" style="margin-left:auto;background:var(--card);border:1.5px solid var(--line);color:var(--text)">🛡️ Sécurité</button>
    <button class="btn btn-g" id="outBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)" title="Fermer la session">Quitter</button>
    <button class="btn btn-g" id="gwBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)"><?= gw_live($db)?'💳 Wallet actif':(gw_on($db)?'💳 Wallet en attente':'💳 Google Wallet') ?></button>
    <button class="btn btn-g" id="stBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)"><?= st_on($db)?(empty(st_conf($db)['prices'])?'💰 Stripe (tarifs à créer)':'💰 Stripe actif'):'💰 Stripe' ?></button>
    <button class="btn btn-g" id="gpBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)"><?= gp_on($db)?'▶️ Google Play actif':'▶️ Google Play' ?></button>
    <button class="btn btn-g" id="apBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)"><?= aw_live($db)?'🍎 Apple Wallet actif':'🍎 Apple' ?></button>
    <button class="btn btn-g" id="igBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)"><?= !empty(ig_conf($db)['actif'])?'📸 Instagram actif':'📸 Instagram' ?></button>
    <button class="btn btn-g" id="plBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)"><?= places_on($db)?'📍 Google Places actif':'📍 Google Places' ?></button>
    <button class="btn btn-p" id="addBtn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14"/></svg> Ajouter un commerce</button>
    <button class="btn btn-g" id="prBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)">🎟️ Codes promo</button>
    <button class="btn btn-g" id="annBtn" style="background:var(--card);border:1.5px solid var(--line);color:var(--text)">📣 Annonce à tous les commerçants</button>
    <?php $kAtraiter = 0; foreach ($db['shops'] as $o0) foreach ($o0['kits'] ?? [] as $k0) if (($k0['st'] ?? '') === 'paye') $kAtraiter++; ?>
    <button class="btn btn-g" id="kitBtn" style="background:var(--card);border:1.5px solid <?= $kAtraiter ? 'var(--em)' : 'var(--line)' ?>;color:var(--text)">📦 Kits<?= $kAtraiter ? ' · ' . $kAtraiter . ' à traiter' : '' ?></button>
  </div>
  <div class="kpis">
    <div class="kpi hero"><div class="k">MRR · revenu mensuel</div><div class="v"><?= number_format($mrr,0,',',' ') ?> €</div><div class="sub"><?= count($actifs) ?> abonnés actifs</div></div>
    <div class="kpi"><div class="k">Commerces</div><div class="v"><?= count($shops) ?></div><div class="sub"><?= count($actifs) ?> actifs</div></div>
    <div class="kpi"><div class="k">En essai</div><div class="v"><?= $essais ?></div><div class="sub"><?= $impayes ?> impayé<?= $impayes>1?'s':'' ?></div></div>
    <div class="kpi"><div class="k">Revenu annualisé</div><div class="v"><?= number_format($mrr*12,0,',',' ') ?> €</div><div class="sub">ARR (hors à vie)</div></div>
  </div>
  <div class="panel" style="margin-bottom:16px">
    <div class="ph"><h3>Répartition par formule</h3><span class="n"><?= number_format($avieTotal,0,',',' ') ?> € cumulés à vie</span></div>
    <div class="kpis" style="grid-template-columns:repeat(4,1fr);margin-bottom:0">
      <div class="kpi"><div class="k">Mensuel</div><div class="v"><?= $planActifs['mensuel'] ?></div><div class="sub"><?= number_format($planActifs['mensuel']*TARIFS['mensuel'],0,',',' ') ?> €/mois</div></div>
      <div class="kpi"><div class="k">Annuel</div><div class="v"><?= $planActifs['annuel'] ?></div><div class="sub"><?= number_format($planActifs['annuel']*TARIFS['annuel'],0,',',' ') ?> €/an</div></div>
      <div class="kpi"><div class="k">À vie</div><div class="v"><?= $planActifs['avie'] ?></div><div class="sub"><?= number_format($planActifs['avie']*TARIFS['avie'],0,',',' ') ?> € cumulés</div></div>
      <div class="kpi"><div class="k">Mois offert</div><div class="v"><?= $planActifs['decouverte'] ?></div><div class="sub">gratuit</div></div>
    </div>
  </div>
  <?php if ($inactifs): ?>
  <div class="panel" style="margin-bottom:16px;border-color:var(--warn)">
    <div class="ph"><h3>⚠️ Commerces inactifs</h3><span class="n"><?= count($inactifs) ?> à relancer (<?= $churnDays ?> j et +)</span></div>
    <table class="tbl"><thead><tr><th>Commerce</th><th>Statut</th><th>Formule</th><th class="r">Dernière activité</th></tr></thead><tbody>
    <?php foreach (array_slice($inactifs, 0, 20) as $row): $s = $row['s']; $days = $row['days']; ?>
      <tr>
        <td><div class="mrow"><span class="av"><?= e(ini2($s['name'])) ?></span><div><div class="nm"><button class="opn" data-id="<?= e($s['id']) ?>" style="background:none;border:0;padding:0;font:inherit;color:inherit;cursor:pointer;text-align:left"><?= e($s['name']) ?></button></div><div class="tp"><?= e($s['email']) ?></div></div></div></td>
        <td><span class="pill <?= e($s['status'] ?? 'trial') ?>"><span class="dot"></span><?= $stl[$s['status'] ?? 'trial'] ?? 'Essai' ?></span></td>
        <td><?= $pll[plan_of($s)] ?? 'Mois offert' ?></td>
        <td class="r mono"><?= $days === null ? 'jamais connecté' : $days . ' j' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
  <?php endif; ?>
  <div class="panel">
    <div class="ph"><h3>Commerces</h3><span class="n"><?= count($shops) ?> au total</span></div>
    <table class="tbl"><thead><tr><th>Commerce</th><th>Statut</th><th>Formule</th><th>Clients</th><th class="r">MRR</th></tr></thead><tbody>
    <?php foreach($shops as $s): $st=$s['status']??'trial'; $pay=$st==='active'; $pl=$s['plan']??'decouverte'; $rowMrr=shop_mrr($s); ?>
      <tr>
        <td><div class="mrow"><span class="av"><?= e(ini2($s['name'])) ?></span><div><div class="nm"><button class="opn" data-id="<?= e($s['id']) ?>" style="background:none;border:0;padding:0;font:inherit;color:inherit;cursor:pointer;text-align:left"><?= e($s['name']) ?></button></div><div class="tp"><?= ($te[$s['type']??'Commerce']??'🛍️') ?> <?= e($s['type']??'Commerce') ?> · <?= e($s['email']) ?></div></div></div></td>
        <td><select class="st" data-id="<?= e($s['id']) ?>">
          <?php foreach($stl as $k=>$v): ?><option value="<?= $k ?>" <?= $k===$st?'selected':'' ?>><?= $v ?></option><?php endforeach; ?>
        </select> <button class="rst" data-id="<?= e($s['id']) ?>" data-nm="<?= e($s['name']) ?>" title="Réinitialiser l'accès" style="padding:6px 9px;border-radius:8px;border:1.5px solid var(--line);background:var(--card);cursor:pointer">🔑</button>
          <button class="del" data-id="<?= e($s['id']) ?>" title="Supprimer définitivement ce commerce" aria-label="Supprimer définitivement <?= e($s['name']) ?>" style="padding:6px 9px;border-radius:8px;border:1.5px solid #5a2a25;background:var(--card);cursor:pointer">🗑</button>
          <?php if ($qf = quota_fin($s)): $qj = (int)ceil(($qf - now()) / 86400); ?><div style="font-size:12px;margin-top:5px;color:<?= $qj <= 0 ? '#ff5a4f' : '#ffb020' ?>"><?= $qj <= 0 ? '⛔ Suspendu — mois offert terminé' : '⏳ Mois offert : encore '.$qj.' j' ?></div><?php endif; ?></td>
        <td><select class="pl" data-id="<?= e($s['id']) ?>">
          <?php foreach($pll as $k=>$v): ?><option value="<?= $k ?>" <?= $k===$pl?'selected':'' ?>><?= $v ?></option><?php endforeach; ?>
        </select></td>
        <td class="mono"><?= (int)($s['nClients'] ?? count($s['clients'] ?? [])) ?></td>
        <td class="r"><span class="mrr <?= $rowMrr>0?'':'z' ?>"><?= $rowMrr>0 ? number_format($rowMrr,0,',',' ').' €' : ($pay && $pl==='avie' ? 'à vie' : '—') ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
</div>
<div class="mask" id="mask"><div class="dlg" id="dlg"></div></div>
<div class="toast" id="toast"></div>
<script src="qrcode.min.js"></script>
<script>
const BASE=<?= json_encode($base) ?>, ACSRF=<?= json_encode($acsrf) ?>;
const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
let tT;function toast(m){const t=$('#toast');t.textContent=m;t.classList.add('on');clearTimeout(tT);tT=setTimeout(()=>t.classList.remove('on'),2400);}
async function api(a,d={}){const b=new URLSearchParams({a,_csrf:ACSRF,...d});const r=await fetch(BASE+'/console.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:b});return r.json();}
$$('.st').forEach(sel=>sel.onchange=async()=>{const r=await api('status',{id:sel.dataset.id,st:sel.value});toast(r.ok?'✓ Statut mis à jour':'Erreur');if(r.ok)setTimeout(()=>location.reload(),700);});
$$('.pl').forEach(sel=>sel.onchange=async()=>{const r=await api('plan',{id:sel.dataset.id,pl:sel.value});toast(r.ok?'✓ Formule mise à jour':'Erreur');if(r.ok)setTimeout(()=>location.reload(),700);});
$('#pushBtn').onclick=async()=>{const r=await fetch(BASE+'/push.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'a=keygen&_csrf='+encodeURIComponent(ACSRF)}).then(x=>x.json());
  toast(r.ok?'🔔 Notifications push activées (clés VAPID générées)':'Erreur : '+(r.error||''));if(r.ok)setTimeout(()=>location.reload(),900);};
/* ---- Google Wallet : réglages propriétaire ---- */
const GRACE=<?= (int)($db['settings']['grace'] ?? 14) ?>;
const SIGNUP_OPEN=<?= (($db['settings']['signupOpen'] ?? true) !== false)?'true':'false' ?>;
const GW_LIVE=<?= gw_live($db)?'true':'false' ?>;
const GW_READY=<?= gw_on($db)?'true':'false' ?>, GW_ISSUER=<?= json_encode($db['settings']['gw']['issuer'] ?? '') ?>, GW_MAIL=<?= json_encode(gw_conf($db)['email'], JSON_HEX_TAG) ?>;
$('#gwBtn').onclick=()=>{
  $('#dlg').innerHTML=`<h3>💳 Google Wallet</h3>
    <div class="sub">Les clients Android ajoutent leur carte de fidélité dans Google Wallet en un clic. Les points s'y mettent à jour tout seuls. Gratuit.</div>
    <label>Issuer ID <span style="font-weight:400;color:var(--muted)">(pay.google.com/business/console)</span></label>
    <input class="inp" id="gwI" inputmode="numeric" placeholder="3388000000022…" value="${GW_ISSUER}">
    <label>Clé du compte de service <span style="font-weight:400;color:var(--muted)">(contenu du fichier JSON)</span></label>
    <textarea class="inp" id="gwS" style="min-height:110px;font-family:monospace;font-size:12px" placeholder='{"type":"service_account", …}'>${GW_READY?'••••••••':''}</textarea>
    ${GW_MAIL?`<div class="sub" style="margin-top:8px">Compte de service : <b>${escH(GW_MAIL)}</b><br>Il doit être invité en rôle <b>Developer</b> dans la console Google Pay Business.</div>`:''}
    <label style="display:flex;align-items:flex-start;gap:10px;margin-top:14px;cursor:pointer;background:var(--iv);border:1px solid var(--line);border-radius:12px;padding:12px">
      <input type="checkbox" id="gwL" ${GW_LIVE?'checked':''} style="margin-top:3px;width:18px;height:18px">
      <span style="font-size:13px;line-height:1.5"><b>Google a accordé l'accès en publication</b><br>
      <span style="color:var(--muted)">Tant que cette case est décochée, le bouton « Ajouter à Google Wallet » reste masqué chez les clients — ils ne verront jamais le message « carte de test ». Cochez-la le jour où Google valide votre demande.</span></span>
    </label>
    <div id="gwMsg" class="sub" style="margin-top:10px"></div>
    <div class="drow"><button class="btn btn-g" id="gwX">Fermer</button><button class="btn btn-g" id="gwT">Tester</button><button class="btn btn-p" id="gwO">Enregistrer</button></div>`;
  $('#mask').classList.add('on');
  $('#gwX').onclick=()=>$('#mask').classList.remove('on');
  $('#gwO').onclick=async()=>{
    const r=await api('gw_set',{issuer:$('#gwI').value.trim(),sa:$('#gwS').value.trim(),
      live:$('#gwL').checked?'1':''});
    if(r.ok){toast(r.ready?($('#gwL').checked?'✓ Wallet actif chez les clients':'✓ Enregistré — bouton encore masqué'):'Enregistré — il manque une information');setTimeout(()=>location.reload(),900);}
    else toast(r.error==='json'?'Ce JSON n\'est pas une clé de compte de service valide':'Erreur');};
  $('#gwT').onclick=async()=>{
    $('#gwMsg').textContent='Test en cours…';
    const r=await api('gw_test');
    $('#gwMsg').innerHTML=r.ok?'✅ Connexion à Google réussie.':'❌ '+escH(r.hint||r.error||'échec');};
};

/* ---- Paiement Stripe ---- */
const ST_READY=<?= st_on($db)?'true':'false' ?>, ST_NPRICES=<?= count(st_conf($db)['prices']) ?>, ST_WEBHOOK=<?= json_encode($base.'/stripe-webhook.php') ?>;
$('#stBtn').onclick=()=>{
  $('#dlg').innerHTML=`<h3>💰 Paiement Stripe</h3>
    <div class="sub">Le commerçant passe par Stripe Checkout pour payer sa formule (Mensuel/Annuel/À vie). Stripe confirme le paiement par webhook, qui débloque le quota tout seul — rien à faire ici ensuite.</div>
    <label>Clé secrète <span style="font-weight:400;color:var(--muted)">(Stripe → Developers → API keys, "sk_live_…" ou "sk_test_…")</span></label>
    <input class="inp" id="stS" type="password" placeholder="sk_live_… ou sk_test_…" value="${ST_READY?'••••••••':''}">
    <label>Secret de webhook <span style="font-weight:400;color:var(--muted)">(donné par Stripe à la création du webhook ci-dessous, "whsec_…")</span></label>
    <input class="inp" id="stW" type="password" placeholder="whsec_…">
    <div class="sub" style="margin-top:8px">URL à coller dans Stripe → Developers → Webhooks → « Add endpoint », évènements <b>checkout.session.completed</b>, <b>checkout.session.async_payment_succeeded</b>, <b>customer.subscription.updated</b>, <b>customer.subscription.deleted</b> :<br><b style="user-select:all">${ST_WEBHOOK}</b></div>
    <div class="sub" style="margin-top:8px">Tarifs créés sur Stripe : <b>${ST_NPRICES} / 3</b>${ST_NPRICES<3?' — à faire après avoir enregistré la clé ci-dessus.':''}</div>
    <div id="stMsg" class="sub" style="margin-top:6px"></div>
    <div class="drow"><button class="btn btn-g" id="stX">Fermer</button><button class="btn btn-g" id="stP">Créer les tarifs</button><button class="btn btn-p" id="stO">Enregistrer</button></div>`;
  $('#mask').classList.add('on');
  $('#stX').onclick=()=>$('#mask').classList.remove('on');
  $('#stO').onclick=async()=>{
    const r=await api('stripe_set',{secret:$('#stS').value.trim(),whsec:$('#stW').value.trim()});
    if(r.ok){toast(r.ready?'✓ Clé enregistrée':'Enregistré — il manque la clé secrète');setTimeout(()=>location.reload(),900);}
    else toast('Clé/secret invalide — vérifiez le préfixe (sk_… / whsec_…)');};
  $('#stP').onclick=async()=>{
    $('#stMsg').textContent='Création des tarifs sur Stripe…';
    const r=await api('stripe_prices');
    $('#stMsg').innerHTML=r.ok?'✅ 3 tarifs prêts sur Stripe.':'❌ '+escH(r.error||'échec');
    if(r.ok)setTimeout(()=>location.reload(),900);};
};

/* ---- Google Play Billing (achats dans l'app Android) ---- */
const GP_READY=<?= gp_on($db)?'true':'false' ?>, GP_PKG=<?= json_encode(gp_conf($db)['pkg']) ?>,
  GP_HOOK=<?= json_encode(gp_conf($db)['hook'] !== '' ? (is_https()?'https':'http').'://'.($_SERVER['HTTP_HOST']??'').rtrim(dirname($_SERVER['SCRIPT_NAME']),'/').'/playbilling.php?t='.gp_conf($db)['hook'] : '') ?>;
$('#gpBtn').onclick=()=>{
  $('#dlg').innerHTML=`<h3>▶️ Google Play Billing</h3>
    <div class="sub">Abonnements achetés dans l'application Android. Produits à créer dans la Play Console : <span class="mono">fidelo_mensuel</span>, <span class="mono">fidelo_annuel</span> (abonnements) et <span class="mono">fidelo_avie</span> (produit intégré, achat unique).</div>
    <label>Nom du paquet</label><input class="inp" id="gpP" value="${escH(GP_PKG)}">
    <label>JSON du compte de service <span style="font-weight:400;color:var(--muted)">(Google Cloud → IAM → Comptes de service → Clés)</span></label>
    <textarea class="inp" id="gpS" rows="4" placeholder='{"type":"service_account",…}'>${GP_READY?'••••••••':''}</textarea>
    ${GP_HOOK?`<label>URL de notification (RTDN) <span style="font-weight:400;color:var(--muted)">→ abonnement « push » Pub/Sub du sujet déclaré dans Play Console → Monétisation → Notifications</span></label>
      <div class="mono" style="font-size:12px;word-break:break-all;padding:8px 10px;border:1px solid var(--line);border-radius:10px">${escH(GP_HOOK)}</div>`:''}
    <div id="gpMsg" class="sub" style="margin-top:8px"></div>
    <div class="drow"><button class="btn btn-g" id="gpX">Fermer</button>${GP_READY?'<button class="btn btn-g" id="gpD">Retirer</button>':''}<button class="btn btn-g" id="gpT">Tester</button><button class="btn btn-p" id="gpO">Enregistrer</button></div>`;
  $('#mask').classList.add('on');
  $('#gpX').onclick=()=>$('#mask').classList.remove('on');
  $('#gpO').onclick=async()=>{
    const r=await api('gp_set',{sa:$('#gpS').value.trim(),pkg:$('#gpP').value.trim()});
    if(r.ok){toast(r.ready?'✓ Google Play enregistré':'Enregistré');setTimeout(()=>location.reload(),900);}
    else toast(r.error==='pkg'?'Nom de paquet invalide':'JSON invalide');};
  if($('#gpD'))$('#gpD').onclick=async()=>{const r=await api('gp_set',{clear:'1'});if(r.ok){toast('Compte retiré');setTimeout(()=>location.reload(),900);}};
  $('#gpT').onclick=async()=>{
    $('#gpMsg').textContent='Test en cours…';
    const r=await api('gp_test');
    $('#gpMsg').innerHTML=r.ok?'✅ Google Play répond. Abonnements trouvés : '+escH((r.subs||[]).join(', ')||'aucun'):'❌ '+escH(r.hint||'échec')+(r.detail?'<br><span class="mono" style="font-size:11px">'+escH(r.detail)+'</span>':'');};
};

/* ---- Apple : cartes Wallet + achats de l'app iPhone ---- */
<?php $awC = aw_conf($db); $apS = $db['settings']['apple'] ?? []; ?>
const AP=<?= json_encode(['ok'=>$awC['ok'], 'pass'=>$awC['pass'], 'exp'=>$awC['exp'] ? date('d/m/Y', $awC['exp']) : '', 'bientot'=>$awC['ok'] && $awC['exp'] < now() + 30 * 86400,
  'live'=>!empty($db['settings']['aw']['live']), 'attente'=>!empty($db['settings']['aw']['keyNew']), 'test'=>as_test_ok($db),
  'hook'=>aw_base() . '/appstore.php', 'vu'=>!empty($apS['vu']) ? date('d/m/Y H:i', $apS['vu']) : ''], JSON_HEX_TAG) ?>;
$('#apBtn').onclick=()=>{
  $('#dlg').innerHTML=`<h3>🍎 Apple</h3>
    <label>1 · Cartes Apple Wallet</label>
    <div class="sub">${AP.ok?'Certificat <b>'+escH(AP.pass)+'</b>, valable jusqu\'au '+escH(AP.exp)+(AP.bientot?' · <b style="color:#ffb020">à renouveler maintenant</b>':'')
      :'a. Téléchargez la demande. b. Chez Apple : Certificates → + → <b>Pass Type ID Certificate</b>, déposez-la. c. Envoyez ici le fichier <span class="mono">pass.cer</span> reçu.'}${AP.attente?'<br>Une demande attend son certificat.':''}</div>
    <div class="drow" style="justify-content:flex-start;flex-wrap:wrap"><button class="btn btn-g" id="apR">${AP.ok?'Renouveler : demande':'Télécharger la demande'}</button><button class="btn btn-g" id="apC">Envoyer pass.cer</button><input type="file" id="apF" accept=".cer,.pem,.crt" hidden></div>
    <label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" id="apL" ${AP.live?'checked':''} ${AP.ok?'':'disabled'}> Afficher « Ajouter à Apple Wallet » aux clients iPhone</label>
    <label style="margin-top:16px">2 · Achats dans l'app iPhone</label>
    <div class="sub">Produits à créer dans App Store Connect : <span class="mono">fidelo_mensuel</span>, <span class="mono">fidelo_annuel</span> (abonnements, même groupe) et <span class="mono">fidelo_avie</span> (non consommable). Adresse des notifications serveur (version 2), à coller en Production et en Sandbox :</div>
    <div class="mono" style="font-size:12px;word-break:break-all;padding:8px 10px;margin-top:6px;border:1px solid var(--line);border-radius:10px">${escH(AP.hook)}</div>
    ${AP.vu?`<div class="sub">Dernière notification de test reçue : ${escH(AP.vu)}</div>`:''}
    <label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" id="apS" ${AP.test?'checked':''}> Accepter les achats de test (à laisser coché : Apple en fait un à chaque contrôle)</label>
    <div id="apMsg" class="sub" style="margin-top:8px"></div>
    <div class="drow"><button class="btn btn-g" id="apX">Fermer</button><button class="btn btn-g" id="apT">Tester</button><button class="btn btn-p" id="apO">Enregistrer</button></div>`;
  $('#mask').classList.add('on');
  const msg=h=>{$('#apMsg').innerHTML=h;};
  $('#apX').onclick=()=>$('#mask').classList.remove('on');
  $('#apR').onclick=async()=>{
    msg('Création de la clé…');
    const r=await api('ap_csr').catch(()=>({}));
    if(!r.ok){msg('❌ '+escH(r.hint||'échec'));return;}
    const l=document.createElement('a');l.href=URL.createObjectURL(new Blob([r.csr],{type:'application/pkcs10'}));l.download='Fidelo.certSigningRequest';l.click();
    msg('✅ Demande téléchargée. N\'en créez pas une autre avant d\'avoir envoyé le certificat.');};
  $('#apC').onclick=()=>$('#apF').click();
  $('#apF').onchange=async e=>{
    const f=e.target.files[0];if(!f)return;msg('Vérification…');
    const o=new Uint8Array(await f.arrayBuffer());let b='';o.forEach(x=>b+=String.fromCharCode(x));
    const r=await api('ap_cert',{cer:btoa(b)}).catch(()=>({}));
    if(r.ok){toast('✓ Certificat Apple enregistré');setTimeout(()=>location.reload(),900);}else msg('❌ '+escH(r.hint||'échec'));e.target.value='';};
  $('#apO').onclick=async()=>{const r=await api('ap_set',{live:$('#apL').checked?'1':'',test:$('#apS').checked?'1':''});if(r.ok){toast('Enregistré');setTimeout(()=>location.reload(),700);}};
  $('#apT').onclick=async()=>{msg('Test en cours…');const r=await api('ap_test').catch(()=>({}));
    msg((r.l||[[false,'échec']]).map(x=>(x[0]?'✅ ':'❌ ')+escH(x[1])).join('<br>'));};
};

/* ---- Instagram : publication automatique ---- */
<?php $igC = ig_conf($db); $igN = ig_restants($igC); ?>
const IG=<?= json_encode(['ready'=>!empty($igC['token']), 'actif'=>!empty($igC['actif']), 'user'=>(string)($igC['username'] ?? ''), 'img'=>$igN['image'], 'reel'=>$igN['reel'], 'err'=>(string)($igC['erreur'] ?? '')], JSON_HEX_TAG) ?>;
$('#igBtn').onclick=()=>{
  $('#dlg').innerHTML=`<h3>📸 Instagram automatique</h3>
    <div class="sub">1 image par jour et 1 Reel tous les 3 jours, pris dans la file d'attente, publiés par la tâche planifiée.</div>
    <label>Jeton d'accès Meta <span style="font-weight:400;color:var(--muted)">(à coller ici uniquement)</span></label>
    <input class="inp" id="igK" type="password" autocomplete="off" value="${IG.ready?'••••••••':''}">
    <label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" id="igA" ${IG.actif||!IG.ready?'checked':''}> Publication automatique activée</label>
    <div class="sub" style="margin-top:8px">${IG.ready?'Compte : <b>@'+escH(IG.user)+'</b><br>':''}En attente : ${IG.img} image(s), ${IG.reel} Reel(s).${IG.err?'<br>Dernière erreur : '+escH(IG.err):''}</div>
    <div id="igMsg" class="sub" style="margin-top:6px"></div>
    <div class="drow" style="flex-wrap:wrap"><button class="btn btn-g" id="igX">Fermer</button>${IG.ready?'<button class="btn btn-g" id="igD">Retirer</button><button class="btn btn-g" id="igN">Publier 1 image</button>':''}<button class="btn btn-p" id="igO">Enregistrer</button></div>`;
  $('#mask').classList.add('on');
  $('#igX').onclick=()=>$('#mask').classList.remove('on');
  $('#igO').onclick=async()=>{
    $('#igMsg').textContent='Vérification auprès de Meta…';
    const r=await api('ig_set',{token:$('#igK').value.trim(),actif:$('#igA').checked?'1':''});
    if(r.ok){toast('✓ Enregistré'+(r.username?' · @'+r.username:''));setTimeout(()=>location.reload(),1200);}
    else $('#igMsg').textContent='❌ '+(r.hint||r.error||'échec');};
  if($('#igD'))$('#igD').onclick=async()=>{if(!confirm('Retirer le jeton Instagram ?'))return;const r=await api('ig_set',{clear:'1'});if(r.ok){toast('Jeton retiré');setTimeout(()=>location.reload(),900);}};
  if($('#igN'))$('#igN').onclick=async()=>{
    if(!confirm('Publier la prochaine image sur @'+IG.user+' ?'))return;
    $('#igN').disabled=true;$('#igMsg').textContent='Publication en cours…';
    const r=await api('ig_now',{type:'image'});
    $('#igMsg').textContent=r.ok?'✅ Publiée ('+r.id+').':'❌ '+(r.hint||r.error||'échec');};
};

/* ---- Google Places (« Trouver ma boutique sur Google ») ---- */
const PL_READY=<?= places_on($db)?'true':'false' ?>;
$('#plBtn').onclick=()=>{
  $('#dlg').innerHTML=`<h3>📍 Google Places</h3>
    <div class="sub">À l'inscription (et dans Réglages), le commerçant cherche sa boutique sur Google : l'adresse, la position et le lien « Laisser un avis Google » se remplissent tout seuls.</div>
    <label>Clé API <span style="font-weight:400;color:var(--muted)">(Google Cloud → API et services → Identifiants → « Créer une clé API »)</span></label>
    <input class="inp" id="plK" type="password" placeholder="AIza…" value="${PL_READY?'••••••••':''}">
    <div class="sub" style="margin-top:8px">Sur le même projet, activez <b>Places API (New)</b>. Restriction conseillée de la clé : « Restrictions d'API » → Places API (New) uniquement. <b>Pas</b> de restriction « référent HTTP » (c'est le serveur qui appelle Google, pas le navigateur).</div>
    <div id="plMsg" class="sub" style="margin-top:6px"></div>
    <div class="drow"><button class="btn btn-g" id="plX">Fermer</button>${PL_READY?'<button class="btn btn-g" id="plD">Retirer</button>':''}<button class="btn btn-g" id="plT">Tester</button><button class="btn btn-p" id="plO">Enregistrer</button></div>`;
  $('#mask').classList.add('on');
  $('#plX').onclick=()=>$('#mask').classList.remove('on');
  $('#plO').onclick=async()=>{
    const r=await api('places_set',{key:$('#plK').value.trim()});
    if(r.ok){toast(r.ready?'✓ Clé enregistrée':'Enregistré');setTimeout(()=>location.reload(),900);}
    else toast('Clé invalide');};
  if($('#plD'))$('#plD').onclick=async()=>{const r=await api('places_set',{clear:'1'});if(r.ok){toast('Clé retirée');setTimeout(()=>location.reload(),900);}};
  $('#plT').onclick=async()=>{
    $('#plMsg').textContent='Test en cours…';
    const r=await api('places_test');
    $('#plMsg').innerHTML=r.ok?'✅ Google Places répond.':'❌ '+escH(r.hint||r.error||'échec')
      +(r.google?'<div style="margin-top:6px;font-size:12px;color:var(--muted)">Réponse Google : '+escH(r.google)+'</div>':'');};
};

/* ---- Sécurité du compte propriétaire ---- */
const HAS_PASS=<?= $hasPass?'true':'false' ?>, VIA_KEY=<?= (($_SESSION['admin_via'] ?? '')==='key')?'true':'false' ?>, ADMIN_USER=<?= json_encode($adminCfg['user'] ?? '', JSON_HEX_TAG) ?>, TOTP_ON=<?= !empty($adminCfg['totp']['sec'])?'true':'false' ?>;
/* Diagnostic : ce qui protège (ou non) l'installation, avec le correctif. */
async function openAudit(){
  $('#dlg').innerHTML='<h3>🛡️ Diagnostic de sécurité</h3><div class="sub">Analyse en cours…</div>';
  $('#mask').classList.add('on');
  const r=await api('audit');
  if(!r.ok){$('#dlg').innerHTML='<h3>Erreur</h3><div class="drow"><button class="btn btn-g" onclick="document.getElementById(\'mask\').classList.remove(\'on\')">Fermer</button></div>';return;}
  const ko=r.checks.filter(c=>!c.ok&&!c.na).length;
  const rows=r.checks.map(c=>{
    const icon=c.na?'⚪':(c.ok?'✅':'❌');
    const det=c.k==='demo'&&c.n?` <span style="color:#ff5a4f">(${c.n} : ${c.noms.map(escH).join(', ')}${c.faible?` — dont ${c.faible} à mot de passe deviné`:''})</span>`
      :c.k==='cert'&&!c.na?` <span style="color:var(--muted)">(${c.n} jours restants)</span>`
      :c.k==='backup'&&c.ok?` <span style="color:var(--muted)">(${c.n} sauvegarde${c.n>1?'s':''})</span>`
      :c.k==='volume'?` <span style="color:var(--muted)">(${c.n} Ko · ${c.shops} commerce(s) · plus gros : ${c.gros} Ko)</span>`
      :c.k==='disk'&&c.n?` <span style="color:var(--muted)">(${c.n} Mo libres)</span>`:'';
    return `<div style="display:flex;gap:10px;padding:10px 0;border-bottom:1px solid var(--line)">
      <span style="font-size:16px;line-height:1.3">${icon}</span>
      <div style="flex:1"><div style="font-weight:600;font-size:14px">${escH(c.label)}${det}</div>
      ${c.ok||c.na?'':`<div style="font-size:12.5px;color:var(--muted);margin-top:4px">${escH(c.fix)}</div>`}</div></div>`;}).join('');
  const demo=r.checks.find(c=>c.k==='demo');
  $('#dlg').innerHTML=`<h3>🛡️ Diagnostic de sécurité</h3>
    <div class="sub">${ko?`<b style="color:#ff5a4f">${ko} point${ko>1?'s':''} à corriger</b>`:'<b style="color:#2f7d5f">Tout est en ordre.</b>'}</div>
    <button class="btn btn-p" id="auPw" style="width:100%;margin-top:12px">🔑 Changer mon e-mail / mot de passe</button>
    <div style="margin-top:10px;max-height:52vh;overflow:auto">${rows}</div>
    ${demo&&demo.n?`<button class="btn btn-p" id="dcl" style="width:100%;margin-top:14px;background:#ff5a4f">🗑 Supprimer les ${demo.n} comptes de démonstration</button>`:''}
    <div style="margin-top:14px;background:var(--iv);border:1px solid var(--line);border-radius:12px;padding:12px">
      <div style="font-size:13px;font-weight:600">Mois offert</div>
      <div style="font-size:12.5px;color:var(--muted);margin:4px 0 14px"><?= MOIS_OFFERT ?> jours et <?= PLAN_FREE_MAX ?> clients au maximum. Ensuite, sans abonnement, le compte est suspendu (rien n'est effacé). Le commerçant est prévenu par e-mail et dans son espace. Statut « Actif » = jamais suspendu.</div>
      <div style="font-size:13px;font-weight:600">Délai de grâce des comptes « Impayé »</div>
      <div style="font-size:12.5px;color:var(--muted);margin:4px 0 8px">Passé ce délai, le commerçant consulte encore ses clients mais ne peut plus ajouter de points. 0 = jamais bloquer.</div>
      <div style="display:flex;gap:8px;align-items:center">
        <input class="inp" id="auGrace" type="number" min="0" max="365" value="${GRACE}" style="width:90px;margin:0">
        <span style="font-size:13px;color:var(--muted)">jours</span>
        <button class="btn btn-g" id="auGraceOk" style="margin-left:auto">Enregistrer</button>
      </div>
    </div>
    <label style="display:flex;align-items:flex-start;gap:10px;margin-top:14px;cursor:pointer;background:var(--iv);border:1px solid var(--line);border-radius:12px;padding:12px">
      <input type="checkbox" id="auSignup" ${SIGNUP_OPEN?'checked':''} style="margin-top:3px;width:18px;height:18px">
      <span style="font-size:13px;line-height:1.5"><b>Inscription libre depuis le site</b><br>
      <span style="color:var(--muted)">Décochez pour que personne ne puisse créer un compte commerçant sans passer par vous.</span></span>
    </label>
    <div class="drow"><button class="btn btn-g" id="auX">Fermer</button><button class="btn btn-g" id="auB">💾 Sauvegardes</button><button class="btn btn-g" id="auS">🔐 Mot de passe</button></div>`;
  $('#auGraceOk').onclick=async()=>{
    const x=await api('signup_set',{open:$('#auSignup').checked?'1':'',grace:$('#auGrace').value});
    toast(x.ok?'✓ Délai enregistré':'Erreur');};
  $('#auSignup').onchange=async e=>{
    const x=await api('signup_set',{open:e.target.checked?'1':'',grace:$('#auGrace').value});
    toast(x.ok?(e.target.checked?'Inscription ouverte':'Inscription fermée'):'Erreur');};
  $('#auX').onclick=()=>$('#mask').classList.remove('on');
  $('#auS').onclick=openSecurity;
  $('#auB').onclick=openBackups;
  const d=document.getElementById('dcl');
  if(d)d.onclick=async()=>{
    if(!confirm('Supprimer définitivement les comptes de démonstration et leurs clients ?'))return;
    const x=await api('demo_clean');
    if(x.ok){toast(x.n+' compte(s) supprimé(s)');setTimeout(()=>location.reload(),800);}};
}
async function openBackups(){
  const r=await api('backups');
  const fmt=t=>new Date(t*1000).toLocaleString('fr-FR',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'});
  const rows=(r.backups||[]).length?r.backups.map(x=>`
    <div style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--line)">
      <div style="flex:1"><div style="font-weight:600;font-size:13.5px">${escH(x.f.replace('db-','').replace('.json.gz',''))}</div>
        <div style="font-size:11.5px;color:var(--muted)">${fmt(x.at)} · ${x.ko} Ko</div></div>
      <button class="btn btn-g rst" data-f="${escH(x.f)}" style="padding:7px 11px;font-size:12px">Restaurer</button>
    </div>`).join('') : '<div class="sub" style="padding:12px 0">Aucune sauvegarde pour le moment — la première est créée demain.</div>';
  $('#dlg').innerHTML=`<h3>💾 Sauvegardes</h3>
    <div class="sub">Une archive complète par jour, gardée 30 jours. Restaurer remplace les données actuelles — l'état d'avant est archivé lui aussi.</div>
    <div style="max-height:46vh;overflow:auto;margin-top:10px">${rows}</div>
    <button class="btn btn-p" id="bkNow" style="width:100%;margin-top:12px">💾 Sauvegarder maintenant</button>
    <div class="drow"><button class="btn btn-g" id="bkX">Retour</button></div>`;
  $('#bkNow').onclick=async()=>{
    const x=await api('backup_now');
    toast(x.ok?('✓ Sauvegarde créée ('+x.ko+' Ko)'):'Erreur');
    if(x.ok)setTimeout(openBackups,700);};
  $('#bkX').onclick=openAudit;
  $$('.rst').forEach(b=>b.onclick=async()=>{
    if(!confirm('Restaurer la sauvegarde du '+b.dataset.f.replace('db-','').replace('.json.gz','')+' ?\n\nToutes les données actuelles seront remplacées.'))return;
    const x=await api('restore',{f:b.dataset.f});
    if(x.ok){toast('✓ Restauré : '+x.commerces+' commerce(s), '+x.clients+' client(s)');setTimeout(()=>location.reload(),1200);}
    else toast('Erreur : '+(x.error||''));});
}
/* Codes promo : plafond d'utilisations et activation. Un plafond à 0 = illimité. */
async function openPromos(){
  const r=await api('promos');
  if(!r.ok){toast('Erreur');return;}
  const rows=r.promos.map((p,i)=>`
    <div style="padding:12px 0;border-bottom:1px solid var(--line)">
      <div style="font-weight:700;font-size:14px">${escH(p.code)}</div>
      <div style="font-size:12px;color:var(--muted);margin:2px 0 9px">${escH(p.label)}</div>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;font-size:13px">
        <span>Utilisé <b>${p.utilise}</b> fois ${p.max?'sur '+p.max:'· <b style="color:#ff5a4f">illimité</b>'}</span>
        <span style="margin-left:auto">Maximum</span>
        <input class="inp prMax" data-i="${i}" type="number" min="0" max="100000" value="${p.max}" aria-label="Maximum d'utilisations de ${escH(p.code)}" style="width:86px;margin:0;padding:8px 10px">
        <label style="display:flex;align-items:center;gap:6px;margin:0"><input type="checkbox" class="prOn" data-i="${i}" ${p.actif?'checked':''}> Actif</label>
      </div>
    </div>`).join('')||'<div class="sub" style="padding:12px 0">Aucun code promo.</div>';
  $('#dlg').innerHTML=`<h3>🎟️ Codes promo</h3>
    <div class="sub">Limitez le nombre d'utilisations de chaque code (0 = illimité). Décochez « Actif » pour le couper tout de suite. Les commerces qui l'ont déjà utilisé gardent leur avantage.</div>
    <div style="max-height:52vh;overflow:auto;margin-top:10px">${rows}</div>
    <div class="drow"><button class="btn btn-g" id="prX">Fermer</button><button class="btn btn-p" id="prOk">Enregistrer</button></div>`;
  $('#mask').classList.add('on');
  $('#prX').onclick=()=>$('#mask').classList.remove('on');
  $('#prOk').onclick=async()=>{
    const maj=[];
    for(const [i,p] of r.promos.entries()){
      const v=$(`.prMax[data-i="${i}"]`).value.trim(),on=$(`.prOn[data-i="${i}"]`).checked;
      if(!/^\d{1,6}$/.test(v)){toast('Maximum invalide pour '+p.code);return;}
      if(+v!==p.max||on!==p.actif)maj.push({...p,max:+v,actif:on});
    }
    $('#prOk').disabled=true;
    let ok=true;
    for(const p of maj){
      const x=await api('promo_set',{code:p.code,type:p.type,valeur:p.valeur,label:p.label,max:p.max,
        actif:p.actif?'1':'',jusqu:p.jusqu?new Date(p.jusqu*1000).toISOString().slice(0,10):''}).catch(()=>({ok:false}));
      if(!x.ok)ok=false;
    }
    toast(!ok?'Erreur : réessayez':maj.length?'✓ Codes promo enregistrés':'Aucun changement');
    openPromos();};
}
$('#prBtn').onclick=openPromos;
function openSecurity(){
  $('#dlg').innerHTML=`<h3>🔐 Sécurité de la console</h3>
    <div class="sub">${VIA_KEY?'Vous êtes entré par la clé de secours : définissez un nouveau mot de passe (aucun ancien requis).':(HAS_PASS?'Changez votre e-mail ou votre mot de passe.':'Définissez un accès par mot de passe : la clé dans l\'URL ne servira plus que de secours.')}</div>
    <label>Votre e-mail</label><input class="inp" id="asU" type="email" value="${escH(ADMIN_USER)}" placeholder="vous@exemple.fr">
    ${(HAS_PASS&&!VIA_KEY)?'<label>Mot de passe actuel</label><input class="inp" id="asO" type="password" autocomplete="current-password">':''}
    <label>Nouveau mot de passe <span style="font-weight:400;color:var(--muted)">(10 caractères minimum)</span></label>
    <input class="inp" id="asN" type="password" autocomplete="new-password">
    <label>Confirmer</label><input class="inp" id="asN2" type="password" autocomplete="new-password">
    <div id="asMsg" class="sub" style="color:#ff5a4f;margin-top:10px;min-height:18px"></div>
    ${HAS_PASS?`<button class="btn btn-g" id="as2fa" style="width:100%;justify-content:center">${TOTP_ON?'🛡️ Double authentification : activée':'🛡️ Activer la double authentification'}</button>`:''}
    <div class="drow"><button class="btn btn-g" id="asX">Annuler</button><button class="btn btn-p" id="asOk">Enregistrer</button></div>`;
  $('#mask').classList.add('on');
  $('#asX').onclick=()=>$('#mask').classList.remove('on');
  if($('#as2fa'))$('#as2fa').onclick=open2fa;
  $('#asOk').onclick=async()=>{
    const n=$('#asN').value;
    if(n.length<10){$('#asMsg').textContent='10 caractères minimum.';return;}
    if(n!==$('#asN2').value){$('#asMsg').textContent='Les deux mots de passe ne correspondent pas.';return;}
    const oldEl=document.getElementById('asO');
    const r=await api('admin_set',{user:$('#asU').value.trim(),new:n,old:oldEl?oldEl.value:''});
    if(r.ok){toast('✓ Accès sécurisé');setTimeout(()=>location.reload(),900);}
    else $('#asMsg').textContent=r.error==='old'?'Mot de passe actuel incorrect.'
      :r.error==='user'?'E-mail invalide.':r.error==='short'?'10 caractères minimum.':'Erreur.';};
}
/* ---- Double authentification ---- */
async function open2fa(){
  const fermer='<button class="btn btn-g" onclick="document.getElementById(\'mask\').classList.remove(\'on\')">Fermer</button>';
  const champ='<input class="inp" id="tfC" inputmode="numeric" autocomplete="one-time-code" placeholder="Code à 6 chiffres"><div id="tfMsg" class="sub" style="color:#ff5a4f;margin-top:8px;min-height:18px"></div>';
  const erreur=r=>$('#tfMsg').textContent=r.error==='code'?'Code incorrect.':r.error==='ratelimit'?'Trop de tentatives.':'Erreur.';
  if(TOTP_ON){
    $('#dlg').innerHTML=`<h3>🛡️ Double authentification</h3><div class="sub">Activée. Pour la désactiver, saisissez un code de votre application (ou un code de secours).</div>${champ}
      <div class="drow">${fermer}<button class="btn btn-p" id="tfOff">Désactiver</button></div>`;
    $('#tfOff').onclick=async()=>{const r=await api('totp_off',{code:$('#tfC').value.trim()});
      if(r.ok){toast('2FA désactivée');setTimeout(()=>location.reload(),900);}else erreur(r);};
    return;
  }
  const n=await api('totp_new');if(!n.ok){toast('Définissez d\'abord un mot de passe.');return;}
  const q=qrcode(0,'M');q.addData(n.uri);q.make();
  $('#dlg').innerHTML=`<h3>🛡️ Activer la double authentification</h3>
    <div class="sub">1. Ouvrez Google Authenticator (ou Microsoft Authenticator) et scannez ce code.<br>2. Tapez le code à 6 chiffres affiché.</div>
    <div style="text-align:center"><img alt="QR code" src="${q.createDataURL(5,8)}" style="background:#fff;border-radius:12px;max-width:220px;width:100%"></div>
    <div class="sub" style="word-break:break-all;margin-top:8px">Saisie manuelle : <code>${escH(n.secret)}</code></div>${champ}
    <div class="drow">${fermer}<button class="btn btn-p" id="tfOn">Activer</button></div>`;
  $('#mask').classList.add('on');
  $('#tfOn').onclick=async()=>{const r=await api('totp_on',{code:$('#tfC').value.trim()});
    if(!r.ok){erreur(r);return;}
    $('#dlg').innerHTML=`<h3>✅ 2FA activée</h3><div class="sub"><b>Notez ces 8 codes de secours</b> et gardez-les hors de votre téléphone. Chacun sert une seule fois. Ils ne seront plus jamais affichés.</div>
      <pre style="font-size:15px;line-height:1.7;text-align:center">${r.recovery.map(escH).join('\n')}</pre>
      <div class="drow"><button class="btn btn-p" id="tfOk">J'ai noté mes codes</button></div>`;
    $('#tfOk').onclick=()=>location.reload();};
}
$('#secBtn').onclick=openAudit;
document.addEventListener('click',e=>{if(e.target&&e.target.id==='auPw')openSecurity();});
{const b=document.getElementById('setPwBtn'); if(b)b.onclick=openSecurity;}
$('#outBtn').onclick=async()=>{
  await fetch(location.pathname,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'a=admin_logout'});
  location.href=BASE+'/console.php';};

/* ---- Fiche commerce : tout ce que le propriétaire peut faire ---- */
const SHOPS=<?= json_encode(array_map(fn($s)=>['id'=>$s['id'],'name'=>$s['name'],'type'=>$s['type']??'Commerce',
  'email'=>$s['email'],'status'=>$s['status']??'trial','clients'=>(int)($s['nClients'] ?? 0)], $shops), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const TYPES=['Café','Restaurant','Boulangerie','Salon','Commerce'];
/* ---- Badges NFC d'un commerce ----
   « Point » = NTAG 424 DNA en mode SUN (URL signée à chaque lecture, non
   rejouable) ou NTAG213 avec compteur (lien rejoué refusé, mais non signé). « Inscription » = n'importe quelle puce NFC (lien fixe). */
async function openBadges(sh,newKey){
  const r=await api('badge_list',{id:sh.id}); if(!r.ok){toast('Erreur');return;}
  renderBadges(sh,r.badges,newKey);
}
/* NTAG213 programmé à l'iPhone avec NFC Tools : URL à zéros + deux commandes
   (fiche NXP §8.5.7 et §8.7.3). NFC Tools garde le bloc d'usine de 5 octets
   (01 03 A0 0C 34) devant le message : d'où le contrôle « 30 xx » avant
   d'écrire. Vérifié le 31/12/2026 sur une vraie puce. */
function ntag213Prog(url){
  const m=/^(https?):\/\/(.+&m=)$/.exec(url); if(!m)return null;
  const Z='00000000000000x000000', h=n=>n.toString(16).toUpperCase().padStart(2,'0');
  const i=5+7+m[2].length, page=4+(i>>2), oct=i&3;       // 5 usine + 7 en-têtes NDEF
  const txt=m[2]+Z, deb=m[2].length-oct-4;                // page précédente, 16 octets
  return {url:m[1]+'://'+txt, lire:'30 '+h(page-1), attendu:[...txt.substr(deb,16)].map(c=>h(c.charCodeAt(0))).join(' '),
    cpt:'A2 2A 10 05 00 00', mir:`A2 29 ${h(0xC4|oct<<4)} 00 ${h(page)} FF`, fin:`${h(0xC4|oct<<4)} 00 ${h(page)} FF 10 05 00 00`};
}
function renderBadges(sh,list,newKey){
  const cmd=(v)=>`<div style="display:flex;gap:8px;align-items:center;margin:4px 0 8px"><span class="mono" style="font-size:12px;word-break:break-all;color:var(--text)">${escH(v)}</span><button class="btn btn-g bgCp" data-u="${escH(v)}" style="padding:4px 9px;font-size:11.5px;margin-left:auto">Copier</button></div>`;
  const guide=b=>{const g=b.chip==='213'&&ntag213Prog(b.url);return !g?'':`<details style="margin-top:8px"><summary style="cursor:pointer;font-size:12.5px;font-weight:600">📱 Programmer avec un iPhone (NFC Tools)</summary>
      <div class="sub" style="margin-top:6px">1. Écrire › Ajouter un enregistrement › URL / URI, puis Écrire :${cmd(g.url)}
      2. Autres › Commandes NFC avancées. Contrôle (lecture seule) :${cmd(g.lire)}Réponse attendue : <span class="mono">${g.attendu}</span>. Autre réponse : arrêtez-vous là.<br><br>
      3. Allumer le compteur, réponse <span class="mono">0A</span> :${cmd(g.cpt)}
      4. Placer le compteur dans le lien, réponse <span class="mono">0A</span> :${cmd(g.mir)}
      5. Vérifier :${cmd('30 29')}La réponse commence par <span class="mono">${g.fin}</span>.<br><br>
      6. Approchez un téléphone qui a la carte du commerce : +1 point.</div></details>`;};
  const row=b=>`<div style="border:1px solid var(--line);border-radius:12px;padding:10px 12px;margin-top:8px;${b.on?'':'opacity:.55'}">
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><b>${b.kind==='point'?'⭐ Point · '+(b.chip==='213'?'NTAG213':'424 DNA'):'📝 Inscription'}</b>
        <span class="mono" style="font-size:12px;color:var(--muted)">${escH(b.id)}</span>${b.label?`<span style="font-size:12.5px">${escH(b.label)}</span>`:''}
        ${b.factory?'<span style="font-size:11px;color:#ffb020">clé d\'usine (test)</span>':''}
        <span style="margin-left:auto;font-size:12px;color:var(--muted)">${b.n} lecture${b.n>1?'s':''}${b.uid?' · puce '+escH(b.uid):''}${b.refus?` · <b style="color:#ffb020">${b.refus} refusée${b.refus>1?'s':''}</b>`:''}${b.last?' · dernière le '+new Date(b.last*1000).toLocaleString('fr-FR',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'}):''}</span></div>
      ${b.autre?`<div style="font-size:12.5px;color:#ffb020;margin-top:6px">⚠️ Une autre puce (${escH(b.autre)}) porte le même lien et est refusée. Créez-lui son propre badge, ou réinitialisez si elle remplace la première.</div>`:''}
      <div class="mono" style="font-size:11.5px;word-break:break-all;margin-top:6px;color:var(--text)">${escH(b.url)}</div>
      <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap">
        <button class="btn btn-g bgCp" data-u="${escH(b.url)}" style="padding:6px 10px;font-size:12px">Copier l'URL</button>
        ${b.kind==='point'?`${b.chip==='213'?'':`<button class="btn btn-g bgKey" data-b="${b.id}" style="padding:6px 10px;font-size:12px">Voir la clé</button>`}
          <button class="btn btn-g bgRs" data-b="${b.id}" style="padding:6px 10px;font-size:12px" title="Puce reprogrammée ou remplacée">Réinitialiser compteur</button>`:''}
        <button class="btn btn-g bgOn" data-b="${b.id}" style="padding:6px 10px;font-size:12px">${b.on?'Désactiver':'Activer'}</button>
        <button class="btn btn-g bgDel" data-b="${b.id}" style="padding:6px 10px;font-size:12px;color:#ff5a4f">Supprimer</button></div>${guide(b)}</div>`;
  $('#dlg').innerHTML=`<h3>🏷️ Badges NFC — ${escH(sh.name)}</h3>
    <div class="sub">Kit : 1 carte de comptoir NFC, type <b>Inscription</b> (posée sur le comptoir, toute puce NFC) + 1 badge <b>Point</b>, gardé par le commerçant. <b>NTAG213</b> : le lien change à chaque lecture et un lien déjà utilisé est refusé, mais il n'est pas signé ; gardez 1 ou 2 points par jour. <b>NTAG 424 DNA</b> : lien signé, infalsifiable.</div>
    ${newKey?`<div style="margin-top:10px;padding:10px 12px;border-radius:12px;border:1px solid var(--em)"><b>Clé AES du nouveau badge</b> (à écrire dans la puce comme clé « SDM Meta Read » ET « SDM File Read ») :<div class="mono" style="font-size:13px;word-break:break-all;margin-top:4px">${escH(newKey)}</div></div>`:''}
    ${list.length?list.map(row).join(''):'<div class="sub" style="margin-top:10px">Aucun badge pour ce commerce.</div>'}
    <label style="margin-top:14px">Nouveau badge</label>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <select class="inp" id="bgK" style="max-width:190px"><option value="point213">⭐ Point (NTAG213)</option><option value="point">⭐ Point (NTAG 424 DNA)</option><option value="inscription">📝 Inscription</option></select>
      <input class="inp" id="bgL" maxlength="40" placeholder="Étiquette (ex. Comptoir)" style="max-width:220px">
      <input class="inp" id="bgC" maxlength="200" autocapitalize="none" autocorrect="off" spellcheck="false" placeholder="Puce déjà programmée : son lien ou code" style="max-width:420px">
      <label style="display:flex;gap:6px;align-items:center;font-size:12.5px;margin:0"><input type="checkbox" id="bgF"> clé d'usine (tests)</label>
      <button class="btn btn-p" id="bgAdd">Créer</button></div>
    <div class="sub" style="margin-top:10px"><b>Programmer un NTAG213</b> : sur iPhone, suivez « 📱 Programmer avec un iPhone » sous le badge. Sur Android, NXP TagWriter : nouveau lien, collez l'URL ci-dessus, puis cochez <b>Add Tag UID (mirror)</b>, <b>Add Interaction Counter (mirror)</b> et <b>Enable Interaction Counter</b>. Testez avec un téléphone qui a la carte du commerce : 1ʳᵉ lecture ✓, même lien ouvert par un autre client ✗. N'utilisez jamais « Définir un mot de passe » : il écrase le réglage du compteur.</div>
    <div class="sub" style="margin-top:10px"><b>Avant de livrer le kit</b> : une puce non verrouillée peut être réécrite par n'importe quel téléphone. Une fois testée, verrouillez-la (NFC Tools › Autres › Verrouiller, définitif). Badge Point : faites-le d'abord sur UNE puce, puis vérifiez que le point s'ajoute encore. Une puce verrouillée peut changer de commerce : supprimez son badge ici, puis recréez-le là-bas avec « Puce déjà programmée ».</div>
    <div class="sub" style="margin-top:10px"><b>Programmer un NTAG 424 DNA</b> (ex. NXP TagWriter / TagXplorer) : URL ci-dessus, miroir <b>données PICC chiffrées</b> (UID + compteur) à la place des 32 zéros de <span class="mono">p=</span>, <b>SDM MAC</b> à la place des 16 zéros de <span class="mono">m=</span>, entrée MAC = vide (ou depuis le début de p=). Testez ensuite : 1ʳᵉ lecture ✓, même URL rejouée ✗.</div>
    <div class="drow"><button class="btn btn-g" id="bgX">Fermer</button></div>`;
  $('#mask').classList.add('on');
  $('#bgX').onclick=()=>$('#mask').classList.remove('on');
  const act=async(a,b)=>{const r=await api(a,{id:sh.id,b});if(r.ok)renderBadges(sh,r.badges);else toast('Erreur');};
  $$('.bgCp').forEach(x=>x.onclick=()=>{navigator.clipboard.writeText(x.dataset.u).then(()=>toast('Copié'));});
  $$('.bgOn').forEach(x=>x.onclick=()=>act('badge_toggle',x.dataset.b));
  $$('.bgRs').forEach(x=>x.onclick=()=>{if(confirm('Oublier la puce et le compteur de ce badge ? (à faire seulement si la puce a été reprogrammée ou remplacée)'))act('badge_reset',x.dataset.b);});
  $$('.bgDel').forEach(x=>x.onclick=()=>{if(confirm('Supprimer ce badge ? Il ne fonctionnera plus.'))act('badge_del',x.dataset.b);});
  $$('.bgKey').forEach(x=>x.onclick=async()=>{const r=await api('badge_key',{id:sh.id,b:x.dataset.b});if(r.ok)prompt('Clé AES du badge '+x.dataset.b,r.key);});
  $('#bgAdd').onclick=async()=>{
    const r=await api('badge_add',{id:sh.id,kind:$('#bgK').value,label:$('#bgL').value.trim(),code:$('#bgC').value.trim(),factory:$('#bgF').checked?'1':''});
    if(r.ok)renderBadges(sh,r.badges,r.key);else toast(r.error==='max'?'20 badges maximum':r.error==='code'?'Code mal écrit, déjà pris, ou puce 424 DNA':'Erreur');};
}
function openShop(id){
  const sh=SHOPS.find(x=>x.id===id); if(!sh)return;
  $('#dlg').innerHTML=`<h3>${escH(sh.name)}</h3><div class="sub">${sh.clients} client(s) · ${escH(sh.email)}</div>
    <label>Nom du commerce</label><input class="inp" id="seN" maxlength="60" value="${escH(sh.name)}">
    <label>Type</label><div class="chips" id="seT">${TYPES.map(t=>`<button class="chip ${t===sh.type?'on':''}" data-t="${t}">${t}</button>`).join('')}</div>
    <label>E-mail du gérant</label><input class="inp" id="seE" type="email" value="${escH(sh.email)}">
    <div style="display:flex;gap:8px;margin-top:14px;flex-wrap:wrap">
      <button class="btn btn-p" id="seOk">Enregistrer</button>
      <button class="btn btn-g" id="seCli">👥 Ses clients</button>
      <button class="btn btn-g" id="seImp">🔓 Ouvrir son espace</button>
      <button class="btn btn-g" id="seKey">🔑 Réinitialiser l'accès</button>
      <button class="btn btn-g" id="seNfc">🏷️ Badges NFC</button>
    </div>
    <div style="border-top:1px solid var(--line);margin-top:16px;padding-top:14px">
      <button class="btn btn-g" id="seDel" style="color:#ff5a4f;border-color:#5a2a25">🗑 Supprimer ce commerce</button>
    </div>
    <div id="seMsg" class="sub" style="margin-top:10px"></div>
    <div class="drow"><button class="btn btn-g" id="seX">Fermer</button></div>`;
  $('#mask').classList.add('on');
  let ty=sh.type;
  $('#seT').onclick=e=>{const b=e.target.closest('.chip');if(!b)return;
    $$('#seT .chip').forEach(c=>c.classList.remove('on'));b.classList.add('on');ty=b.dataset.t;};
  $('#seX').onclick=()=>$('#mask').classList.remove('on');
  $('#seOk').onclick=async()=>{
    const r=await api('shop_edit',{id:sh.id,name:$('#seN').value.trim(),email:$('#seE').value.trim(),type:ty});
    if(r.ok){toast('✓ Fiche enregistrée');setTimeout(()=>location.reload(),700);}
    else $('#seMsg').textContent=r.error==='exists'?'Cet e-mail est déjà utilisé par un autre commerce.'
      :r.error==='email'?'E-mail invalide.':r.error==='name'?'Le nom est obligatoire.':'Erreur.';};
  $('#seKey').onclick=async()=>{
    if(!confirm('Réinitialiser l\'accès de '+sh.name+' ?\n\nSon mot de passe, son code et ses appareils de confiance seront remplacés.'))return;
    const r=await api('reset',{id:sh.id});
    if(r.ok)showCreds('Nouvel accès — '+sh.name,r);else toast('Erreur');};
  $('#seNfc').onclick=()=>openBadges(sh);
  $('#seImp').onclick=async()=>{
    const r=await api('impersonate',{id:sh.id});
    if(r.ok)window.open(r.url,'_blank');else toast('Erreur');};
  $('#seCli').onclick=async()=>{
    const r=await api('shop_clients',{id:sh.id});
    if(!r.ok){toast('Erreur');return;}
    const rows=r.clients.length?r.clients.map(c=>`<tr>
        <td><div class="nm">${escH(c.name)}</div><div class="tp">${escH(c.tel||'—')}</div></td>
        <td class="mono">${c.points} pts</td><td class="mono">${c.visits} v.</td>
        <td class="r"><a href="${BASE}/carte.php?c=${c.card}" target="_blank" style="color:var(--em)">carte ↗</a></td>
      </tr>`).join('') : '<tr><td colspan="4" class="sub">Aucun client pour le moment.</td></tr>';
    $('#dlg').innerHTML=`<h3>Clients de ${escH(sh.name)}</h3><div class="sub">${r.clients.length} fiche(s)</div>
      <div style="max-height:52vh;overflow:auto;margin-top:12px">
        <table class="tbl"><thead><tr><th>Client</th><th>Points</th><th>Visites</th><th class="r">Carte</th></tr></thead>
        <tbody>${rows}</tbody></table></div>
      <div class="drow"><button class="btn btn-g" id="bk">← Retour</button></div>`;
    $('#bk').onclick=()=>openShop(sh.id);};
  $('#seDel').onclick=()=>delShop(sh);
}
/* Suppression définitive : nom exact à taper (liste + fiche). */
function delShop(sh){
  $('#dlg').innerHTML=`<h3>🗑 Supprimer définitivement</h3>
    <div class="sub"><b>${escH(sh.name)}</b> · ${sh.clients} client(s) · ${escH(sh.email)}</div>
    <p style="font-size:13.5px;line-height:1.55;margin:12px 0;color:#ff5a4f">Le compte, ses clients, leurs points, leurs cartes, son logo et ses badges seront effacés. Impossible à annuler depuis la console.</p>
    <label>Tapez le nom exact du commerce pour confirmer</label><input class="inp" id="dlN" autocomplete="off" placeholder="${escH(sh.name)}">
    <div id="dlMsg" class="sub" style="margin-top:10px"></div>
    <div class="drow"><button class="btn btn-g" id="dlX">Annuler</button><button class="btn btn-p" id="dlOk" style="background:#ff5a4f">Supprimer</button></div>`;
  $('#mask').classList.add('on');
  $('#dlX').onclick=()=>$('#mask').classList.remove('on');
  let force='';
  $('#dlOk').onclick=async()=>{
    $('#dlOk').disabled=true;$('#dlMsg').textContent='Suppression…';
    const r=await api('shop_del',{id:sh.id,confirm:$('#dlN').value.trim(),force}).catch(()=>({}));
    if(r.ok){toast('Commerce supprimé ('+r.clients+' client(s))');setTimeout(()=>location.reload(),800);return;}
    $('#dlOk').disabled=false;
    if(r.error==='billing'){force='1';$('#dlOk').textContent='Supprimer quand même';
      $('#dlMsg').innerHTML='⚠️ Son abonnement n\'a pas pu être résilié automatiquement (Stripe / Google Play). Rien n\'a été supprimé. Si vous continuez, <b>résiliez-le vous-même</b> chez Stripe ou Google Play, sinon il continuera d\'être prélevé.';}
    else $('#dlMsg').textContent=r.error==='confirm'?'Le nom ne correspond pas — rien n\'a été supprimé.':'Erreur — rien n\'a été supprimé.';};
}
$$('.del').forEach(b=>b.onclick=()=>{const sh=SHOPS.find(x=>x.id===b.dataset.id);if(sh)delShop(sh);});
function escH(x){return String(x).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
$$('.opn').forEach(b=>b.onclick=()=>openShop(b.dataset.id));

let nt='Café';const TE={'Café':'☕','Restaurant':'🍽️','Boulangerie':'🥐','Salon':'💈','Commerce':'🛍️'};
$('#addBtn').onclick=()=>{nt='Café';
  $('#dlg').innerHTML=`<h3>Nouveau commerce</h3><div class="sub">Le gérant définira son mot de passe via le lien d'installation. Premier mois offert, <?= PLAN_FREE_MAX ?> clients au maximum.</div>
   <label>Nom</label><input class="inp" id="nn" placeholder="Ex. Le Bon Café">
   <label>Type</label><div class="chips" id="nc">${Object.keys(TE).map(t=>`<button class="chip ${t==='Café'?'on':''}" data-t="${t}">${TE[t]} ${t}</button>`).join('')}</div>
   <label>E-mail du gérant</label><input class="inp" id="ne" type="email" placeholder="gerant@exemple.fr">
   <div class="drow"><button class="btn btn-g" id="nx">Annuler</button><button class="btn btn-p" id="no">Créer</button></div>`;
  $('#mask').classList.add('on');
  $('#nc').onclick=e=>{const b=e.target.closest('.chip');if(!b)return;$$('#nc .chip').forEach(c=>c.classList.remove('on'));b.classList.add('on');nt=b.dataset.t;};
  $('#nx').onclick=()=>$('#mask').classList.remove('on');
  $('#no').onclick=async()=>{const name=$('#nn').value.trim(),email=$('#ne').value.trim();if(!name||!email){toast('Nom et e-mail requis');return;}
    const r=await api('add',{name,type:nt,email});if(r.ok){showCreds('Compte créé — '+name,r);}else toast(r.error==='exists'?'E-mail déjà utilisé':'Erreur');};};
/* affiche les identifiants temporaires à transmettre au gérant */
function showCreds(title,r){
  $('#dlg').innerHTML=`<h3>${escH(title)}</h3><div class="sub">Transmettez ces identifiants au gérant. Il pourra les changer ensuite.</div>
    <div style="background:var(--iv);border:1px solid var(--line);border-radius:12px;padding:14px;font-family:monospace;font-size:14px;line-height:1.9">
      E-mail : <b>${escH(r.email)}</b><br>Mot de passe : <b>${escH(r.pass)}</b><br>Code : <b>${escH(r.pin)}</b></div>
    <div class="drow"><button class="btn btn-g" id="cc">Copier</button><button class="btn btn-p" id="cok">Terminé</button></div>`;
  $('#mask').classList.add('on');
  $('#cc').onclick=()=>{navigator.clipboard?.writeText(`Fidelo\nE-mail: ${r.email}\nMot de passe: ${r.pass}\nCode: ${r.pin}`).then(()=>toast('🔗 Copié'));};
  $('#cok').onclick=()=>location.reload();
}
$('#annBtn').onclick=()=>{
  $('#dlg').innerHTML=`<h3>📣 Annonce à tous les commerçants</h3><div class="sub">Visible dans la boîte de réception de chaque commerce (<?= (int)count($shops) ?> au total). Gardez-la courte.</div>
   <label>Titre</label><input class="inp" id="anT" maxlength="60" placeholder="Ex. Nouvelle fonctionnalité">
   <label>Message</label><textarea class="inp" id="anB" maxlength="200" style="min-height:80px;resize:vertical"></textarea>
   <div class="drow"><button class="btn btn-g" id="anX">Annuler</button><button class="btn btn-p" id="anO">Envoyer</button></div>`;
  $('#mask').classList.add('on');
  $('#anX').onclick=()=>$('#mask').classList.remove('on');
  $('#anO').onclick=async()=>{
    const title=$('#anT').value.trim(),body=$('#anB').value.trim();
    if(!body){$('#anB').focus();return;}
    $('#anO').disabled=true;$('#anO').textContent='Envoi…';
    const r=await api('announce',{title,body});
    if(r.ok){toast('📣 Annonce envoyée à '+r.shops+' commerce'+(r.shops>1?'s':''));$('#mask').classList.remove('on');}
    else {toast('Erreur');$('#anO').disabled=false;$('#anO').textContent='Envoyer';}
  };
};
/* ---- Kits comptoir : commandes payées → préparer, expédier (suivi), remettre ---- */
const KST={paye:'Payé — à préparer',expedie:'Expédié',pret:'Prêt à retirer',remis:'Reçu / remis',annule:'Annulé'};
async function openKits(){const r=await api('kit_list');if(!r.ok){toast('Erreur');return;}renderKits(r.kits);}
function renderKits(list){
  const row=k=>`<div style="border:1px solid ${k.st==='paye'?'var(--em)':'var(--line)'};border-radius:12px;padding:10px 12px;margin-top:8px">
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><b>${escH(k.shopName)}</b>
      <span class="mono" style="font-size:12px;color:var(--muted)">#${escH(k.id)}</span>
      <span style="font-size:12px">${k.dl==='retrait'?'🏬 Retrait':'🚚 Livraison'}</span>
      <span style="margin-left:auto;font-size:12px;color:var(--muted)">${new Date(k.at*1000).toLocaleDateString('fr-FR')} · ${(k.amt/100).toFixed(2).replace('.',',')} €</span></div>
    <div style="font-size:13px;margin-top:6px">${escH(k.name||'—')} · ${escH(k.tel||'—')} · ${escH(k.email)}</div>
    ${k.adr?`<div style="font-size:13px;margin-top:2px">📍 ${escH(k.adr)}</div>`:''}
    <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap;align-items:center">
      <select class="inp kSt" data-k="${k.id}" style="max-width:200px">${Object.entries(KST).map(([v,l])=>`<option value="${v}" ${v===k.st?'selected':''}>${l}</option>`).join('')}</select>
      ${k.dl==='livraison'?`<input class="inp kTr" data-k="${k.id}" maxlength="60" placeholder="N° de suivi La Poste" value="${escH(k.track)}" style="max-width:220px">`:''}
      <button class="btn btn-p kOk" data-s="${k.shop}" data-k="${k.id}" style="padding:6px 12px;font-size:12.5px">Enregistrer</button></div></div>`;
  $('#dlg').innerHTML=`<h3>📦 Kits comptoir</h3>
    <div class="sub">19 € payés par carte (Stripe). Passer en « Expédié » ou « Prêt à retirer » envoie un e-mail au commerçant. Créez ses badges (fiche commerce → 🏷️ Badges NFC) avant l'envoi.</div>
    ${list.length?list.map(row).join(''):'<div class="sub" style="margin-top:10px">Aucune commande pour le moment.</div>'}
    <div class="drow"><button class="btn btn-g" id="kX">Fermer</button></div>`;
  $('#mask').classList.add('on');
  $('#kX').onclick=()=>location.reload();
  $$('.kOk').forEach(b=>b.onclick=async()=>{
    const st=$(`.kSt[data-k="${b.dataset.k}"]`).value, tr=$(`.kTr[data-k="${b.dataset.k}"]`);
    const r=await api('kit_set',{id:b.dataset.s,k:b.dataset.k,st,...(tr?{track:tr.value.trim()}:{})});
    if(r.ok){toast('✓ Kit mis à jour');renderKits(r.kits);}else toast('Erreur');});
}
$('#kitBtn').onclick=openKits;
$$('.rst').forEach(b=>b.onclick=async()=>{
  if(!confirm('Réinitialiser l\'accès de '+b.dataset.nm+' ? Un nouveau mot de passe sera généré (l\'ancien cessera de marcher).'))return;
  const r=await api('reset',{id:b.dataset.id});if(r.ok)showCreds('Nouvel accès — '+b.dataset.nm,r);else toast('Erreur');});
$('#mask')&&($('#mask').onclick=e=>{if(e.target.id==='mask')$('#mask').classList.remove('on');});
</script>
<?php endif; ?>
</body></html>
