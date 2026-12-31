<?php
/* ==================================================================
   Fidelo — carte client (Part 2). Accès par jeton ?c=<card>.
   Lecture seule côté client : le client ne peut PAS s'ajouter de
   points (anti-fraude). Petite API interne : abonnement Push.
   ================================================================== */
require __DIR__ . '/lib.php'; require __DIR__ . '/gwallet.php'; require __DIR__ . '/badge.php'; require_once __DIR__ . '/pushlib.php';
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$card = preg_replace('/[^A-Za-z0-9_-]/', '', $_GET['c'] ?? ($_POST['c'] ?? ''));

/* ---- Badge NFC du commerce (?nfc=<shopId>) ----
   Puce statique, une seule par commerce : elle ne connaît pas le client.
   On identifie le client par son cookie fidelo_card (posé à chaque visite
   de sa carte, voir plus bas). Choix assumé par le commerçant : pas de
   protection cryptographique (puce simple) — un client pourrait en théorie
   se re-scanner lui-même s'il garde la puce en main, c'est un risque business
   mineur accepté, pas une faille de données. Jamais utilisable pour lire
   les cartes des AUTRES commerces : le shopId doit correspondre au commerce
   du cookie. */
$nfcShop = preg_replace('/[^A-Za-z0-9_-]/', '', $_GET['nfc'] ?? '');
if ($nfcShop !== '') {
  $db0 = db_load();
  $shop0 = shop_ref($db0, $nfcShop);
  $cookieCard = $shop0 ? cookie_card_for($nfcShop) : '';
  if (!$shop0) { header('Location: ' . $base . '/accueil.php'); exit; }   // puce inconnue : rien n'est écrit
  $join = $shop0['joinToken'] ?? '';
  $fallback = $join !== '' ? ($base . '/rejoindre.php?s=' . rawurlencode($join)) : ($base . '/accueil.php');
  if ($cookieCard === '') { header('Location: ' . $fallback); exit; }
  /* Ce lien fixe peut être recopié et rejoué depuis chez soi. Dès que le
     commerce possède un badge « Point » sécurisé, il ne crédite plus rien :
     il ouvre simplement la carte. */
  foreach (badges_of($nfcShop) as $bg) if (($bg['kind'] ?? '') === 'point' && !empty($bg['on'])) {
    header('Location: ' . $base . '/carte.php?c=' . rawurlencode($cookieCard)); exit;
  }
  /* anti-rafale global sur la puce statique (verrou court, relâché avant le crédit) */
  $RL = db_lock();
  $dbr = db_load();
  $okRate = rate_hit($dbr, 'nfc:' . $nfcShop, 120, 60);
  db_save($dbr); flock($RL, LOCK_UN);
  if (!$okRate) { header('Location: ' . $base . '/carte.php?c=' . rawurlencode($cookieCard)); exit; }
  /* même règle que les badges sécurisés (badge.php) : 90 s entre deux
     points + N points max par jour et par client via NFC */
  $r = nfc_credit($nfcShop, $cookieCard, 'nfc');
  if ($r === 'nocard') { header('Location: ' . $fallback); exit; }
  header('Location: ' . $base . '/carte.php?c=' . rawurlencode($cookieCard) . nfc_suite($r));
  exit;
}

/* ---- micro-API (POST a=...) ---- */
$a = $_POST['a'] ?? '';
if ($a !== '') {
  /* verrou limité au commerce de cette carte : les autres commerces
     continuent de travailler pendant ce temps */
  $cardsIdx = cards_load();
  $LOCK = db_lock($cardsIdx[$card] ?? null);
  $db = db_load();
  $found = client_by_card($db, $card);
  if (!$found) json_out(['ok' => false, 'error' => 'notfound'], 404);

  if ($a === 'get') {
    $s = $found['shop']; $c = $found['client'];
    /* Code de parrainage du client (créé une fois, à la demande). */
    $rc = '';
    if (shop_ref_bonus($s) > 0) {
      if (empty($c['rc'])) {
        foreach ($db['shops'] as $si => $sh) {
          if ($sh['id'] !== $s['id']) continue;
          foreach ($sh['clients'] as $ci => $cc) if ($cc['id'] === $c['id']) { $rc = client_ref_code($db['shops'][$si]['clients'][$ci]); db_save($db); break 2; }
        }
      } else $rc = $c['rc'];
    }
    json_out(['ok' => true,
      'shop' => ['id' => $s['id'], 'name' => $s['name'], 'type' => $s['type'] ?? 'Commerce',
                 'brandAt' => (int)($s['brandAt'] ?? 1), 'googleReview' => $s['googleReview'] ?? '',
                 'welcomeBonus' => shop_welcome_bonus($s), 'refBonus' => shop_ref_bonus($s),
                 'hasMenu' => shop_has_menu($s), 'nfcDayMax' => shop_nfc_day_max($s),
                 'join' => $s['joinToken'] ?? '',   // déjà public (QR du comptoir) ; sert à « Créer une autre carte » et au parrainage
                 'c1' => brand_colors($s)[0], 'c2' => brand_colors($s)[1]],
      'rewards' => array_values($s['rewards'] ?? []),
      'client' => ['id' => $c['id'], 'name' => $c['name'], 'points' => (int)$c['points'],
        'visits' => (int)$c['visits'], 'card' => $c['card'], 'created' => (int)($c['created'] ?? now()),
        'welcomeGift' => (int)($c['welcomeGift'] ?? 0), 'rc' => $rc],
      'vapidPub' => vapid_ensure($db),
      'msg' => $found['client']['msg'] ?? null,
      'gw' => gw_live($db),
      'aw' => function_exists('aw_live') && aw_live($db),
    ]);
  }
  if ($a === 'gwsave') {
    if (!gw_live($db)) json_out(['ok' => false, 'error' => 'off'], 400);
    // endpoint public : on borne les appels à l'API Google
    if (!rate_hit($db, 'gwsave:' . client_ip(), 20, 3600)) { db_save($db); json_out(['ok'=>false,'error'=>'rate'],429); }
    $url = gw_save_url($db, $found['shop'], $found['client']);
    if ($url) {
      // on retient que ce client utilise Google Wallet → ses points y seront tenus à jour
      $sid = $found['shop']['id'];
      foreach ($db['shops'] as $si => $sh) {
        if ($sh['id'] !== $sid) continue;
        foreach ($sh['clients'] as $ci => $cc)
          if (($cc['card'] ?? '') === $card || in_array($card, $cc['alias'] ?? [], true))
            $db['shops'][$si]['clients'][$ci]['gw'] = 1;
      }
      db_save($db);
    }
    json_out($url ? ['ok' => true, 'url' => $url] : ['ok' => false, 'error' => 'gw'], $url ? 200 : 502);
  }
  if ($a === 'msgseen') {
    // le client a lu le message du commerce : on le retire de sa carte
    $sid = $found['shop']['id'];
    foreach ($db['shops'] as $si => $sh) {
      if ($sh['id'] !== $sid) continue;
      foreach ($sh['clients'] as $ci => $c)
        if (($c['card'] ?? '') === $card || in_array($card, $c['alias'] ?? [], true)) {
          unset($db['shops'][$si]['clients'][$ci]['msg']);
          db_save($db);
          json_out(['ok' => true]);
        }
    }
    json_out(['ok' => false, 'error' => 'notfound'], 404);
  }
  if ($a === 'subscribe') {
    // enregistre l'abonnement push du client (gratuit)
    $sub = push_sub_clean(json_decode((string)($_POST['sub'] ?? ''), true));
    if (!$sub) json_out(['ok' => false, 'error' => 'sub'], 400);
    $sid = $found['shop']['id'];
    foreach ($db['shops'] as $si => $s) foreach (($s['id'] === $sid ? $s['clients'] : []) as $ci => $c) {
      if (($c['card'] ?? '') === $card || in_array($card, $c['alias'] ?? [], true)) {
        $db['shops'][$si]['clients'][$ci]['push'] = array_slice(
          array_values(array_filter(($c['push'] ?? []), fn($p) => ($p['endpoint'] ?? '') !== $sub['endpoint'])), 0, 2);
        $db['shops'][$si]['clients'][$ci]['push'][] = $sub;
        db_save($db);
        // cookie pour que le service worker s'identifie lors du "peek" (push sans payload)
        cookie_card_set($card);
        json_out(['ok' => true]);
      }
    }
    json_out(['ok' => false, 'error' => 'notfound'], 404);
  }
  if ($a === 'avis') {
    /* le client ouvre la page d'avis Google depuis sa carte : simple compteur
       pour le bilan mensuel du commerçant (au plus 1 par carte et par jour) */
    if (!rate_hit($db, 'avis:' . $card, 1, 86400)) { db_save($db); json_out(['ok' => true]); }
    $sid = $found['shop']['id'];
    foreach ($db['shops'] as $si => $sh) {
      if ($sh['id'] !== $sid) continue;
      $db['shops'][$si]['events'][] = ['at' => now(), 'type' => 'avis', 'cid' => $found['client']['id']];
      db_save($db);
      json_out(['ok' => true]);
    }
    json_out(['ok' => false, 'error' => 'notfound'], 404);
  }
  if ($a === 'client_msg') {
    // message libre du client vers le commerçant (lu dans son espace, onglet Accueil)
    $text = mb_substr(trim($_POST['text'] ?? ''), 0, 500);
    if ($text === '') json_out(['ok' => false, 'error' => 'empty'], 400);
    if (!rate_hit($db, 'clientmsg:' . client_ip(), 5, 3600)) { db_save($db); json_out(['ok' => false, 'error' => 'rate'], 429); }
    $sid = $found['shop']['id']; $c = $found['client'];
    foreach ($db['shops'] as $si => $s) {
      if ($s['id'] !== $sid) continue;
      $db['shops'][$si]['inbox'] = $db['shops'][$si]['inbox'] ?? [];
      $db['shops'][$si]['inbox'][] = ['id' => rid(6), 'cid' => $c['id'], 'name' => $c['name'], 'text' => $text, 'at' => now(), 'read' => false];
      if (count($db['shops'][$si]['inbox']) > 200) $db['shops'][$si]['inbox'] = array_slice($db['shops'][$si]['inbox'], -200);
      db_save($db);
      json_out(['ok' => true]);
    }
    json_out(['ok' => false, 'error' => 'notfound'], 404);
  }
  json_out(['ok' => false, 'error' => 'unknown'], 400);
}

/* ---- page ---- */
$db = db_load();
$found = $card ? client_by_card($db, $card) : [];
$exists = (bool)$found;
$shopName = $exists ? $found['shop']['name'] : 'Fidelo';
/* Cookie posé sur CHAQUE visite valide (pas seulement à l'abonnement push) :
   c'est lui qui identifie le client quand il retape sa carte NFC du bout
   des doigts (l'URL sur la puce n'est pas propre à un client). */
if ($exists) cookie_card_set($card);
?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="<?= e($base) ?>/logo.svg"><link rel="apple-touch-icon" href="<?= e($base) ?>/apple-touch-icon.png">
<title>Ma carte <?= e($shopName) ?></title><meta name="theme-color" content="#000000">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?= e($shopName) ?>">
<link rel="apple-touch-icon" href="<?= e($base) ?>/icon-192.png">
<link rel="manifest" href="<?= e($base) ?>/manifest.php?c=<?= e($card) ?>">
<link rel="preload" href="fonts/outfit-800.woff2" as="font" type="font/woff2" crossorigin>
<script src="qrcode.min.js"></script>
<style>
:root{--em:#00d64f;--em-d:#00b843;--em-l:#3dff7f;--or:#00d64f;--or-l:#7dffaa;--or-d:#00b843;--iv:#000000;--me:#111111;--me-d:#2a2a2a;--card:#fff;--line:#2a2a2a;--text:#1c2a25;--muted:#5a675f;--faint:#6f7c76;--deep:#000000;--deep2:#111111;
--disp:"Outfit",system-ui,sans-serif;--body:"Outfit",system-ui,sans-serif;--mono:"Outfit",monospace;}
@media(prefers-color-scheme:dark){:root{--em:#3dff7f;--em-d:#00b843;--em-l:#7dffaa;--or:#00d64f;--or-l:#f2d78f;--iv:#000000;--me:#0b0b0b;--me-d:#183B45;--card:#0E323C;--line:#1C4650;--text:#e6efea;--muted:#9fc4cc;--faint:#728178;}}
*{box-sizing:border-box}body{margin:0;background:var(--iv);color:var(--text);font-family:var(--body);-webkit-font-smoothing:antialiased}
h1,h2,h3{font-family:var(--disp);font-weight:600;letter-spacing:-.02em;margin:0}button{font-family:inherit;cursor:pointer;border:0;background:none;color:inherit}[hidden]{display:none!important}.mono{font-family:var(--mono)}
.app{max-width:460px;margin:0 auto;padding:16px 16px 40px}
.bar{display:flex;align-items:center;gap:10px;padding:8px 2px 16px}.bar .ic{width:38px;height:38px;border-radius:11px;background:var(--em);color:#fff;display:grid;place-items:center;font-family:var(--disp);font-weight:700;overflow:hidden}
.bar .ic img{width:100%;height:100%;object-fit:cover;display:block;opacity:0;animation:logoIn .6s .1s forwards}
@keyframes logoIn{to{opacity:1}}
.bar .shop{font-family:var(--disp);font-weight:600;font-size:16px}.bar .sub{font-size:11px;color:var(--faint);font-family:var(--mono)}.bar .brand{margin-left:auto;font-family:var(--disp);font-weight:700;color:var(--muted)}.bar .brand i{color:var(--or);font-style:normal}
.card{position:relative;border-radius:24px;overflow:hidden;color:#eef7f2;padding:20px;background:linear-gradient(150deg,#000000,#00b843 76%,#d1fc71 138%);box-shadow:0 20px 44px -18px rgba(0,0,0,.6)}
.card::before{content:"";position:absolute;inset:0;background:radial-gradient(120% 80% at 85% -10%,rgba(0,214,79,.28),transparent 55%)}
.card::after{content:"";position:absolute;top:-60%;left:-30%;width:60%;height:220%;background:linear-gradient(105deg,transparent,rgba(255,255,255,.13),transparent);transform:rotate(8deg);animation:sh 5.5s ease-in-out infinite}
@keyframes sh{0%,100%{left:-40%}55%{left:130%}}.card>*{position:relative;z-index:2}
.ctop{display:flex;justify-content:space-between;align-items:flex-start}
.tier{display:inline-flex;align-items:center;gap:6px;padding:5px 11px;border-radius:99px;background:rgba(0,214,79,.16);border:1px solid rgba(0,214,79,.5);color:var(--or-l);font-size:11px;font-weight:600}.tier svg{width:13px;height:13px}
.chip{width:38px;height:30px;border-radius:7px;background:linear-gradient(135deg,var(--or-l),var(--or-d))}
.cname{font-family:var(--disp);font-size:23px;font-weight:600;margin-top:16px;color:#fff}.csince{font-size:11.5px;color:rgba(238,247,242,.7);font-family:var(--mono);margin-top:2px}
.cbot{display:flex;align-items:flex-end;justify-content:space-between;margin-top:18px;gap:14px}
.pk{font-size:10.5px;letter-spacing:.14em;text-transform:uppercase;color:rgba(238,247,242,.6)}.pv{font-family:var(--disp);font-weight:700;font-size:50px;line-height:.9;color:#fff}.pv small{font-size:14px;color:var(--or-l)}
.card .brandmark{position:absolute!important;z-index:3!important;right:18px;top:18px;width:58px;height:58px;
  border-radius:50%;background-size:cover;background-position:center;pointer-events:none;
  box-shadow:0 0 0 3px rgba(255,255,255,.28), 0 8px 20px -6px rgba(0,0,0,.45);
  animation:markIn .9s .15s cubic-bezier(.2,.9,.3,1) both}
@keyframes markIn{from{opacity:0;transform:scale(.55) rotate(-18deg)}to{opacity:1;transform:none}}
.qm{background:#fff;border-radius:12px;padding:7px;flex-shrink:0}.qm img{width:78px;height:78px;image-rendering:pixelated;display:block}.qm .t{font-size:8px;color:#00b843;text-align:center;margin-top:2px;font-family:var(--mono)}
.prog{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:15px;margin-top:14px}
.prog .r{display:flex;justify-content:space-between;font-size:13.5px}.prog .r .g{color:var(--muted)}.prog .r .c{font-family:var(--mono);color:var(--em);font-weight:600}
.track{height:10px;border-radius:99px;background:var(--me-d);overflow:hidden;margin-top:10px}.track>i{display:block;height:100%;background:linear-gradient(90deg,var(--em),var(--em-l));border-radius:99px;width:0;transition:width 1s}
.prog .h{font-size:12px;color:var(--faint);margin-top:9px}.prog .h b{color:var(--or-d)}
.acts{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin-top:12px}.btn{display:flex;align-items:center;justify-content:center;gap:8px;padding:13px;border-radius:13px;font-weight:600;font-size:14px}.btn svg{width:17px;height:17px}
.btn-gw{width:100%;margin-top:9px;background:#000;color:#fff;border:1px solid #3c4043}
.btn-gw:disabled{opacity:.6}
.btn-menu{width:100%;margin-top:9px;text-decoration:none}.btn-menu[hidden]{display:none}
.btn-install{width:100%;margin-top:9px;background:linear-gradient(118deg,#00d64f,#3dff7f 42%,#d1fc71);color:#fff;box-shadow:0 10px 22px -8px rgba(0,214,79,.5)}
.btn-p{background:var(--em);color:#fff}.btn-o{background:var(--card);border:1.5px solid var(--line);color:var(--text)}
.sect{font-family:var(--disp);font-weight:600;font-size:16px;margin:24px 2px 12px}
.rw{display:flex;align-items:center;gap:13px;padding:13px 14px;background:var(--card);border:1px solid var(--line);border-radius:15px;margin-bottom:10px}
.rw.ok{border-color:var(--or)}.rw.lock .n{opacity:.9}.rw .n{width:50px;height:50px;border-radius:14px;display:grid;place-items:center;font-family:var(--mono);font-weight:600;background:var(--me);color:var(--em-d)}
.rw.ok .n{background:linear-gradient(140deg,var(--or-l),var(--or));color:#000000}.rw .t{font-weight:600;font-size:14px}.rw .d{font-size:12px;color:var(--muted)}.rw .st{margin-left:auto;font-size:11px;font-weight:700}.rw.ok .st{color:var(--or-d)}.rw .st.done{color:var(--em)}.rw.lock .st{color:var(--faint)}
.foot{text-align:center;margin-top:26px;color:var(--faint);font-size:12px;line-height:1.6}.foot b{color:var(--em)}.foot i{color:var(--or);font-style:normal}
/* ---- Tableau de bienvenue (après inscription / point NFC) ---- */
.wl{position:fixed;inset:0;z-index:110;background:rgba(0,0,0,.72);display:none;align-items:flex-end;justify-content:center}
.wl.on{display:flex}
.wl-s{background:#111;color:#fff;width:100%;max-width:440px;border-radius:28px 28px 0 0;border:1px solid #2a2a2a;border-bottom:0;padding:10px 20px calc(20px + env(safe-area-inset-bottom));max-height:92vh;overflow-y:auto;animation:wlUp .35s cubic-bezier(.2,.8,.2,1)}
@keyframes wlUp{from{transform:translateY(40px);opacity:0}to{transform:none;opacity:1}}
@media(min-width:600px){.wl{align-items:center}.wl-s{border-radius:28px;border-bottom:1px solid #2a2a2a}}
.wl-grip{width:40px;height:5px;border-radius:9px;background:#333;margin:0 auto 14px}
.wl-head{display:flex;gap:13px;align-items:center}
.wl-ic{width:52px;height:52px;flex:none;border-radius:50%;background:#00d64f;color:#000;display:grid;place-items:center;font-weight:800;font-size:19px}
.wl-t{font-weight:800;font-size:21px;letter-spacing:-.02em;line-height:1.15}.wl-su{color:#8b8b8b;font-size:13.5px;margin-top:3px}
.wl-gift{display:flex;gap:13px;align-items:center;margin-top:16px;background:#00d64f;color:#000;border-radius:18px;padding:13px 16px}
.wl-gift .n{font-weight:800;font-size:30px;letter-spacing:-.03em}.wl-gift b{font-size:15px}.wl-gift .d{font-size:12.5px;opacity:.75}
.wl-goal{margin-top:14px;background:#1b1b1b;border-radius:16px;padding:13px 15px}
.wl-goal .r{display:flex;justify-content:space-between;gap:10px;font-size:13.5px;color:#c9c9c9}.wl-goal .r b{color:#00d64f}
.wl-goal .track{height:7px;border-radius:9px;background:#2a2a2a;margin-top:9px;overflow:hidden}.wl-goal .track i{display:block;height:100%;width:0;background:#00d64f;border-radius:9px;transition:width .8s}
.wl-btn{display:flex;width:100%;align-items:center;justify-content:center;gap:9px;margin-top:10px;padding:16px;border-radius:999px;font:inherit;font-weight:700;font-size:15.5px;border:0;cursor:pointer}
.wl-btn svg{width:18px;height:18px}.wl-btn:disabled{opacity:.6}
.wl-p{background:#00d64f;color:#000}.wl-o{background:#000;color:#fff;border:1.5px solid #333}.wl-o svg{color:#fbbc04}
.wl-g{background:transparent;color:#8b8b8b;font-weight:600;font-size:14px;padding:12px}
.wl-p:first-of-type{margin-top:16px}
.wl-inv{display:flex;align-items:center;gap:12px;margin-top:12px;background:#1b1b1b;border-radius:16px;padding:12px 12px 12px 15px}
.wl-inv>div{flex:1;font-size:14px}.wl-inv .d{color:#8b8b8b;font-size:12.5px;margin-top:2px}
.wl-share{background:#fff;color:#000;border:0;border-radius:999px;padding:10px 16px;font:inherit;font-weight:700;font-size:13.5px;cursor:pointer}
.wl-link{display:block;margin:14px auto 0;background:none;border:0;color:#8b8b8b;font:inherit;font-size:13px;text-decoration:underline;cursor:pointer}
.wl-msg{display:flex;flex-direction:column;gap:8px;margin-top:10px}
.wl-msg textarea{border-radius:14px;border:1.5px solid #2a2a2a;padding:11px 13px;font:inherit;font-size:14px;resize:vertical;background:#000;color:#fff}
.wl-note{font-size:12px;color:#8b8b8b;text-align:center}
/* Modèle « En 2 étapes » (choisi par le propriétaire) */
.wl-step{margin-top:12px;background:#1b1b1b;border:1.5px solid transparent;border-radius:22px;padding:15px 15px 14px;transition:border-color .3s}
.wl-step.act{border-color:#00d64f}
.wl-sh{display:flex;gap:12px;align-items:center}
.wl-num{width:36px;height:36px;flex:none;border-radius:50%;background:#2a2a2a;color:#fff;display:grid;place-items:center;font-weight:800;font-size:16px;transition:background .3s,color .3s}
.wl-step.act .wl-num,.wl-step.done .wl-num{background:#00d64f;color:#000}
.wl-st{font-weight:700;font-size:16px;letter-spacing:-.01em}.wl-sd{color:#8b8b8b;font-size:13.5px;margin-top:2px}
.wl-stars{color:#fbbc04;letter-spacing:3px;font-size:16px;margin-top:3px}
.wl-step .wl-btn{margin-top:13px}
.wl-w{background:#000;color:#fff;border:1.5px solid #333}
.btn-aw{text-decoration:none}.btn-aw[hidden]{display:none}
.wl-awi{width:28px;height:21px;border-radius:5px;flex:none;border:1px solid rgba(255,255,255,.25);background:linear-gradient(#3aa0e8 0 22%,#f6b93b 22% 42%,#5bbf5a 42% 62%,#e8574a 62% 78%,#d8d5cc 78%)}
.wl-gwi{width:26px;height:18px;border-radius:4px;flex:none;background:linear-gradient(#4285f4 0 25%,#34a853 25% 50%,#fbbc04 50% 75%,#ea4335 75%)}
.wl-step.done .wl-btn{opacity:.55}
.qr-full{position:fixed;inset:0;z-index:100;background:rgba(6,14,11,.72);display:none;place-items:center;padding:24px}.qr-full.on{display:grid}
.qr-full .s{background:#fff;border-radius:24px;padding:26px;text-align:center;max-width:340px;width:100%}.qr-full .w{font-family:var(--disp);font-weight:600;font-size:18px;color:#000000}.qr-full .su{font-size:12.5px;color:#5a675f;margin-top:4px}
.qr-full img{width:230px;height:230px;image-rendering:pixelated;margin-top:14px}.qr-full .cd{font-family:var(--mono);font-size:12px;color:#8a958e;margin-top:8px}.qr-full .cl{margin-top:16px;width:100%;padding:13px;border-radius:13px;background:#000000;color:#fff;font-weight:600}
.msg{display:none;margin-top:14px;padding:15px 16px;border-radius:16px;position:relative;
  background:linear-gradient(126deg,rgba(0,214,79,.18),rgba(209,252,113,.16));border:1px solid rgba(0,214,79,.42)}
.msg.on{display:block;animation:msgIn .5s cubic-bezier(.2,.9,.3,1)}
@keyframes msgIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:none}}
.msg .k{font-size:10.5px;letter-spacing:.14em;color:var(--em-l);font-family:var(--mono);text-transform:uppercase}
.msg .t{font-family:var(--disp);font-weight:600;font-size:16px;margin-top:5px;padding-right:26px}
.msg .b{font-size:13.5px;color:var(--text);opacity:.9;margin-top:5px;line-height:1.5;white-space:pre-wrap}
.msg .x{position:absolute;top:10px;right:10px;width:26px;height:26px;border-radius:9px;color:var(--muted);font-size:15px;line-height:1}
.empty{text-align:center;padding:60px 20px;color:var(--muted)}.toast{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);background:var(--deep);color:#eef7f2;padding:12px 18px;border-radius:12px;font-size:14px;z-index:200;opacity:0;transition:.3s;pointer-events:none}.toast.on{opacity:1}
@media(prefers-reduced-motion:reduce){.card::after{display:none}*{transition:none!important}}
.flogo{width:1.35em;height:1.35em;display:inline-block;vertical-align:-.32em;margin-right:.32em}
</style><link rel="stylesheet" href="cash-theme.css?v=4">
</head><body>
<?php if(!$exists): ?>
<div class="app"><div class="bar"><div class="ic">F</div><div><div class="shop">Fidelo</div><div class="sub">CARTE DE FIDÉLITÉ</div></div></div>
<div class="empty"><h2>Carte introuvable</h2><p style="margin-top:10px">Ce lien n'est pas valide. Demandez à votre commerçant de vous renvoyer votre carte.</p></div></div>
<?php else: ?>
<div class="app" role="main">
  <div class="bar"><div class="ic" id="ic">·</div><div><div class="shop" id="shop" role="heading" aria-level="1">…</div><div class="sub">CARTE DE FIDÉLITÉ</div></div><div class="brand"><svg class="flogo" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="15" fill="#00d64f"/><path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000"/><circle cx="22" cy="16.8" r="2.1" fill="#fff"/></svg>Fidelo</div></div>
  <div class="card"><div class="ctop"><span class="tier"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l2.4 5 5.6.6-4.2 3.8 1.2 5.6L12 19.8 6.9 17l1.2-5.6L4 7.6 9.6 7z"/></svg><span id="tier">Client</span></span></div>
    <div class="cname" id="name">…</div><div class="csince" id="since"></div>
    <div class="brandmark" id="brandMark"></div>
    <div class="cbot"><div><div class="pk">Solde de points</div><div class="pv"><span id="pts">0</span><small>pts</small></div></div>
      <button class="qm" id="qm"><div id="qmImg"></div><div class="t">Agrandir</div></button></div>
  </div>
  <div class="msg" id="msgBox"><button class="x" id="msgX">✕</button>
    <div class="k">Message de votre commerce</div><div class="t" id="msgT"></div><div class="b" id="msgB"></div></div>
  <div class="prog"><div class="r"><span class="g">Prochaine récompense : <b id="nextL">—</b></span><span class="c" id="nextC">0/0</span></div><div class="track"><i id="fill"></i></div><div class="h" id="hint"></div></div>
  <div class="acts"><button class="btn btn-p" id="showBtn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/></svg>Mon code</button>
    <button class="btn btn-o" id="notifBtn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>Notifications</button></div>
  <a class="btn btn-o btn-menu" id="menuBtn" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 21V5M8 7h7M8 11h7"/></svg>Voir le menu</a>
  <button class="btn btn-install" id="installBtn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m0 0 4-4m-4 4-4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>Ajouter la carte à l'écran d'accueil</button>
  <button class="btn btn-gw" id="gwBtn" hidden>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20"/><circle cx="17.5" cy="14.5" r="1.6" fill="currentColor" stroke="none"/></svg>
    Ajouter à Google Wallet</button>
  <a class="btn btn-gw btn-aw" id="awBtn" hidden><span class="wl-awi"></span>Ajouter à Apple Wallet</a>
  <div class="sect">Mes récompenses</div><div id="rwList"></div>
  <div class="foot">Carte propulsée par <b>Fidelo</b><i>.</i><br>Vos points sont crédités par le commerçant.<br>Aucune application à installer.</div>
</div>
<div class="qr-full" id="qrFull"><div class="s"><div class="w" id="fw">…</div><div class="su">Montrez ce code au commerçant.<br>Il le scanne, votre point est ajouté.</div><img id="fq"><div class="cd" id="fc"></div><button class="cl" id="fClose">Fermer</button></div></div>

<div class="wl" id="welcomeFull" role="dialog" aria-modal="true" aria-labelledby="wTitle"><div class="wl-s">
  <div class="wl-grip"></div>
  <div class="wl-t" id="wTitle">Bienvenue !</div><div class="wl-su" id="wSub"></div>
  <div class="wl-gift" id="wGift" hidden><div class="n" id="wGiftN">+1</div><div><b>Cadeau de bienvenue</b><div class="d" id="wGiftD">déjà sur votre carte</div></div></div>
  <div class="wl-goal" id="wGoal" hidden><div class="r"><span id="wGoalT"></span><b id="wGoalC"></b></div><div class="track"><i id="wGoalF"></i></div></div>
  <div class="wl-step" id="wStep1" hidden>
    <div class="wl-sh"><div class="wl-num" id="wN1">1</div><div><div class="wl-st">Gardez votre carte</div><div class="wl-sd" id="wS1d">Toujours dans votre poche</div></div></div>
    <button class="wl-btn wl-w" id="wWallet"></button>
  </div>
  <div class="wl-step" id="wStep2" hidden>
    <div class="wl-sh"><div class="wl-num" id="wN2">2</div><div><div class="wl-st">Dites-nous ce que vous en pensez</div><div class="wl-stars" aria-hidden="true">★★★★★</div></div></div>
    <button class="wl-btn wl-o" id="wReview">Laisser un avis Google</button>
  </div>
  <a class="wl-btn wl-o wl-menu" id="wMenu" hidden style="text-decoration:none"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 21V5M8 7h7M8 11h7"/></svg>Voir le menu</a>
  <div class="wl-inv" id="wInvite" hidden><div><b>👥 Invitez un ami</b><div class="d" id="wInvD"></div></div><button class="wl-share" id="wShare">Inviter</button></div>
  <button class="wl-link" id="wMsgToggle">✉️ Envoyer un message au commerçant</button>
  <div id="wMsgForm" hidden class="wl-msg">
    <textarea id="wMsgText" rows="3" maxlength="500" placeholder="Votre message…"></textarea>
    <button class="wl-btn wl-p" id="wMsgSend">Envoyer</button>
    <div id="wMsgNote" class="wl-note"></div>
  </div>
  <button class="wl-btn wl-g" id="wClose">Passer</button>
  <button class="wl-link" id="wNotMe" hidden>Ce n'est pas vous ? Créer une autre carte</button>
</div></div>
<div class="toast" id="toast"></div>
<script>
const BASE=<?= json_encode($base) ?>, CARD=<?= json_encode($card) ?>;
const $=s=>document.querySelector(s);let M=null,VAPID='';
function esc(s){return String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));}
let tT;function toast(m,ms){const t=$('#toast');t.textContent=m;t.classList.add('on');clearTimeout(tT);tT=setTimeout(()=>t.classList.remove('on'),ms||2600);}
const initials=n=>(n||'?').split(/\s+/).map(w=>w[0]).join('').slice(0,2).toUpperCase();
function qrURL(t,cell){const q=qrcode(0,'M');q.addData(t);q.make();return q.createDataURL(cell,6);}
const PAY=()=>'FIDELO:'+M.client.card;
function tier(p){return p>=20?'Membre VIP Or':p>=10?'Client fidèle':p>=3?'Client habitué':'Nouveau client';}
async function api(a,d={}){const b=new URLSearchParams({a,c:CARD,...d});const r=await fetch(BASE+'/carte.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:b});return r.json();}
let firstLoad=true;
async function load(){let r;try{r=await api('get');}catch(e){if(!M)toast('Pas de connexion — votre carte s\'affichera au retour du réseau.');return;}if(!r.ok)return;M=r;VAPID=r.vapidPub||'';render();firstLoad=false;maybeShowWelcome();}
function showMsg(){const m=M&&M.msg;const box=$('#msgBox');if(!box)return;
  if(m&&m.body){$('#msgT').textContent=m.title||'Fidelo';$('#msgB').textContent=m.body;box.classList.add('on');}
  else box.classList.remove('on');}
function render(){const s=M.shop,c=M.client,rw=M.rewards.slice().sort((a,b)=>a.pts-b.pts);showMsg();gwShow();
  { const mb=$('#menuBtn'); mb.hidden=!s.hasMenu;
    if(s.hasMenu) mb.href=BASE+'/menu.php?s='+encodeURIComponent(s.id)+'&r='+encodeURIComponent('/carte.php?c='+c.card); }
  if(s.c1){const el=document.querySelector('.card');
    el.style.background='linear-gradient(150deg,'+s.c1+' 0%,'+s.c1+' 22%,'+s.c2+' 96%)';
    document.documentElement.style.setProperty('--or',s.c2);
    document.documentElement.style.setProperty('--or-d',s.c2);}
  $('#shop').textContent=s.name;
  $('#ic').innerHTML='<img src="'+BASE+'/brand.php?s='+encodeURIComponent(s.id)+'&t=logo&v='+(s.brandAt||1)+'" alt="">';
  const bm=$('#brandMark');
  if(bm)bm.style.backgroundImage='url("'+BASE+'/brand.php?s='+encodeURIComponent(s.id)+'&t=logo&v='+(s.brandAt||1)+'")';$('#name').textContent=c.name;$('#fw').textContent=c.name;
  $('#tier').textContent=tier(c.points);$('#since').textContent=c.visits+' visites';
  $('#qmImg').innerHTML='<img src="'+qrURL(PAY(),4)+'" alt="QR code de votre carte">';$('#fq').src=qrURL(PAY(),8);$('#fc').textContent=PAY();
  if(firstLoad){let v=0;const iv=setInterval(()=>{v+=Math.max(1,Math.ceil(c.points/20));if(v>=c.points){v=c.points;clearInterval(iv);}$('#pts').textContent=v;},34);}
  else $('#pts').textContent=c.points;
  const nx=rw.find(r=>r.pts>c.points),claim=[...rw].reverse().find(r=>r.pts<=c.points);
  if(nx){const prev=[...rw].reverse().find(r=>r.pts<=c.points)?.pts||0;const done=c.points-prev,span=nx.pts-prev;
    $('#nextL').textContent=nx.t;$('#nextC').textContent=c.points+'/'+nx.pts;setTimeout(()=>$('#fill').style.width=Math.max(6,Math.round(done/span*100))+'%',60);
    $('#hint').innerHTML='Plus que <b>'+(nx.pts-c.points)+' point'+((nx.pts-c.points)>1?'s':'')+'</b> pour « '+esc(nx.t)+' ».';}
  else{$('#nextL').textContent='Palier max 🎉';$('#nextC').textContent=c.points+' pts';setTimeout(()=>$('#fill').style.width='100%',60);$('#hint').innerHTML='Vous êtes au sommet. <b>Merci !</b>';}
  $('#rwList').innerHTML=rw.map(r=>{const u=c.points>=r.pts;
    return '<div class="rw '+(u?'ok':'lock')+'"><div class="n">'+r.pts+'<span style="font-size:8px;margin-left:1px">PTS</span></div><div style="flex:1"><div class="t">'+esc(r.t)+'</div><div class="d">'+esc(r.d||'')+'</div></div><div class="st">'+(u?'DISPONIBLE':(r.pts-c.points)+' pt'+(r.pts-c.points>1?'s':''))+'</div></div>';}).join('');
}
$('#qm').onclick=$('#showBtn').onclick=()=>$('#qrFull').classList.add('on');
$('#fClose').onclick=()=>$('#qrFull').classList.remove('on');
$('#qrFull').onclick=e=>{if(e.target.id==='qrFull')$('#qrFull').classList.remove('on');};

/* ---- Tableau de bienvenue / +1 point (après inscription ou pointage NFC) ----
   Nouveau client : cadeau de bienvenue, objectif, Wallet, avis Google, invitation.
   Point NFC : objectif + avis Google + invitation. Avis TOUJOURS sans contrepartie
   (règles Google : jamais de point contre un avis). */
const WKEY='fidelo_wl_'+CARD;
function inviteUrl(){return location.origin+BASE+'/rejoindre.php?s='+encodeURIComponent(M.shop.join)+'&par='+encodeURIComponent(M.client.rc);}
function maybeShowWelcome(){
  const p=new URLSearchParams(location.search), isNew=p.get('bienvenue')==='1', gotPoint=p.get('pt')==='1', back=p.get('scan')==='1'||p.has('deja');
  if(p.get('nfcmax')==='1'){
    history.replaceState(null,'',location.pathname+'?c='+encodeURIComponent(CARD));
    const n=M.shop.nfcDayMax||1;
    toast(n>1?'Maximum '+n+' points par jour via le badge — à demain !':'Votre point du jour est déjà validé — à demain !',5000);
    return;
  }
  if(p.has('nfcwait')){
    const n=Math.min(90,Math.max(1,parseInt(p.get('nfcwait'),10)||90));
    history.replaceState(null,'',location.pathname+'?c='+encodeURIComponent(CARD));
    toast('✓ Votre dernier point est bien compté. Le prochain sera possible dans '+n+' s.',6000);
    return;
  }
  if(!isNew&&!gotPoint&&!back)return;
  history.replaceState(null,'',location.pathname+'?c='+encodeURIComponent(CARD));
  const s=M.shop,c=M.client,prenom=(c.name||'').split(' ')[0];
  $('#wTitle').textContent=isNew?'Bienvenue chez '+(s.name||'nous')+' 👋':gotPoint?'+1 point'+(prenom?', '+prenom:'')+' ! 🎉':'Re-bonjour'+(prenom?' '+prenom:'')+' 👋';
  $('#wNotMe').hidden=!back||!s.join;
  // cadeau de bienvenue
  const g=isNew?(c.welcomeGift||0):0; $('#wGift').hidden=!g;
  if(g){$('#wGiftN').textContent='+'+g;$('#wGiftD').textContent=(g>1?g+' points offerts, déjà':'1 point offert, déjà')+' sur votre carte';}
  // objectif : prochaine récompense (seulement après un passage, la bienvenue reste légère)
  const rw=(M.rewards||[]).slice().sort((a,b)=>a.pts-b.pts), nx=rw.find(r=>r.pts>c.points);
  $('#wGoal').hidden=!(nx&&!isNew);
  if(nx&&!isNew){const n=nx.pts-c.points;$('#wGoalT').textContent='Plus que '+n+' passage'+(n>1?'s':'')+' pour « '+nx.t+' »';
    $('#wGoalC').textContent=c.points+'/'+nx.pts;$('#wGoalF').style.width='0';setTimeout(()=>$('#wGoalF').style.width=Math.min(100,c.points/nx.pts*100)+'%',120);}
  // Étape 1 — Wallet : Google Wallet sur Android (si actif), sinon écran d'accueil.
  // Masquée si la carte est déjà installée (PWA) ou déjà ajoutée depuis ce téléphone.
  const android=/Android/i.test(navigator.userAgent), gw=!!(M.gw&&android), aw=!!(M.aw&&surIphone());
  let saved=false; try{saved=localStorage.getItem(WKEY)==='1';}catch(e){}
  const show1=!standalone&&!(saved&&gotPoint), show2=!!s.googleReview;
  $('#wStep1').hidden=!show1; $('#wStep2').hidden=!show2;
  $('#wWallet').innerHTML=gw?'<span class="wl-gwi"></span>Ajouter à Google Wallet':aw?'<span class="wl-awi"></span>Ajouter à Apple Wallet'
    :'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 3v12m0 0 4-4m-4 4-4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>Ajouter à l\'écran d\'accueil';
  $('#wS1d').textContent=gw||aw?'Toujours dans votre poche':'Retrouvez-la en un geste';
  $('#wN1').textContent='1'; $('#wN2').textContent=show1?'2':'1';
  $('#wStep1').className='wl-step'+(show1?' act':''); $('#wStep2').className='wl-step'+(!show1&&show2?' act':'');
  const nSteps=(show1?1:0)+(show2?1:0);
  $('#wSub').textContent=nSteps===2?'2 petites choses et c\'est fini :':nSteps===1?'Une petite chose et c\'est fini :':(isNew?'Votre carte de fidélité est prête.':'Merci de votre visite, à très vite.');
  // parrainage client
  // menu du commerce (restaurant) : visible seulement si le commerçant l'a activé
  { const wm=$('#wMenu'); wm.hidden=!s.hasMenu;
    if(s.hasMenu) wm.href=BASE+'/menu.php?s='+encodeURIComponent(s.id)+'&r='+encodeURIComponent('/carte.php?c='+c.card); }
  const rb=s.refBonus||0, canInv=rb>0&&s.join&&c.rc; $('#wInvite').hidden=!canInv;
  if(canInv)$('#wInvD').textContent='+'+rb+' point'+(rb>1?'s':'')+' pour vous deux à sa 1re visite';
  $('#wMsgForm').hidden=true; $('#wMsgToggle').hidden=false; $('#wMsgText').value=''; $('#wMsgNote').textContent='';
  $('#welcomeFull').classList.add('on');
}
$('#wShare').onclick=async()=>{
  const url=inviteUrl(), txt='Je te fais découvrir '+M.shop.name+' : crée ta carte de fidélité ici, on gagne chacun un point à ta première visite 🎁';
  if(navigator.share){try{await navigator.share({title:M.shop.name,text:txt,url});return;}catch(e){if(e&&e.name==='AbortError')return;}}
  try{await navigator.clipboard.writeText(txt+' '+url);toast('🔗 Lien copié — envoyez-le à un ami.');}
  catch(e){location.href='https://wa.me/?text='+encodeURIComponent(txt+' '+url);}
};
function wlDone(n){const st=$('#wStep'+n);st.classList.remove('act');st.classList.add('done');$('#wN'+n).textContent='✓';
  const o=$('#wStep'+(n===1?2:1)); if(n===1&&!o.hidden&&!o.classList.contains('done'))o.classList.add('act');}
$('#wWallet').onclick=()=>{
  const gw=!!(M.gw&&/Android/i.test(navigator.userAgent)), aw=!!(M.aw&&surIphone());
  try{localStorage.setItem(WKEY,'1');}catch(e){}
  wlDone(1);
  if(gw) $('#gwBtn').click(); else if(aw) $('#awBtn').click(); else $('#installBtn').click();
};
$('#wReview').onclick=()=>{ if(/^https?:\/\//i.test(M.shop.googleReview||'')){ wlDone(2); api('avis').catch(()=>{}); window.open(M.shop.googleReview,'_blank','noopener'); } };
$('#wMsgToggle').onclick=()=>{$('#wMsgForm').hidden=false;$('#wMsgToggle').hidden=true;$('#wMsgText').focus();};
$('#wMsgSend').onclick=async()=>{
  const t=$('#wMsgText').value.trim(); if(!t)return;
  $('#wMsgSend').disabled=true;
  try{
    const r=await api('client_msg',{text:t});
    $('#wMsgNote').style.color=r.ok?'var(--em)':'#ff5a4f';
    $('#wMsgNote').textContent=r.ok?'✓ Message envoyé au commerçant.':(r.error==='rate'?'Trop de messages envoyés, réessayez plus tard.':'Erreur, réessayez.');
    if(r.ok){$('#wMsgText').value='';$('#wMsgForm').hidden=true;}
  }catch(e){$('#wMsgNote').style.color='#ff5a4f';$('#wMsgNote').textContent='Pas de connexion.';}
  $('#wMsgSend').disabled=false;
};
$('#wNotMe').onclick=()=>{location.href=BASE+'/rejoindre.php?s='+encodeURIComponent(M.shop.join)+'&nouveau=1';};
$('#wClose').onclick=()=>$('#welcomeFull').classList.remove('on');
$('#welcomeFull').onclick=e=>{if(e.target.id==='welcomeFull')$('#welcomeFull').classList.remove('on');};
addEventListener('keydown',e=>{if(e.key==='Escape')$('#welcomeFull').classList.remove('on');});

/* ---- Push (gratuit) ---- */
function b64u(s){const p='='.repeat((4-s.length%4)%4);const b=atob((s+p).replace(/-/g,'+').replace(/_/g,'/'));return Uint8Array.from([...b].map(c=>c.charCodeAt(0)));}
/* Google Wallet — Android : la carte entre dans le portefeuille et les
   points s'y actualisent tout seuls. Le QR du pass est le même que le
   nôtre, donc le commerçant le scanne directement depuis Wallet. */
function surIphone(){return /iPad|iPhone|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);}
function gwShow(){const b=$('#gwBtn');if(!b)return;
  const android=/Android/i.test(navigator.userAgent);
  b.hidden=!(M&&M.gw&&android);
  const w=$('#awBtn');w.hidden=!(M&&M.aw&&surIphone());
  if(!w.hidden)w.href=BASE+'/applewallet.php?c='+encodeURIComponent(M.client.card);}
$('#gwBtn').onclick=async()=>{
  const b=$('#gwBtn');b.disabled=true;const t=b.textContent;b.textContent='Préparation…';
  try{const r=await api('gwsave');
    if(r.ok&&r.url)location.href=r.url;
    else toast('Indisponible pour le moment, réessayez.');}
  catch(e){toast('Pas de connexion.');}
  b.disabled=false;b.textContent=t;
};
$('#msgX').onclick=()=>{$('#msgBox').classList.remove('on');M.msg=null;api('msgseen').catch(()=>{});};
const isIOS=/iPad|iPhone|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1);
const standalone=matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;
$('#notifBtn').onclick=async()=>{
  // iOS n'autorise les notifications QUE depuis la carte ajoutée à l'écran d'accueil
  if(isIOS&&!standalone){toast('Sur iPhone : ajoutez d\'abord la carte à l\'écran d\'accueil, puis activez les notifications.');return;}
  if(!('serviceWorker'in navigator)||!('PushManager'in window)||typeof Notification==='undefined'){
    toast('Ce navigateur ne gère pas les notifications. Vos messages restent visibles sur la carte.');return;}
  if(!VAPID){toast('Service de notifications indisponible — réessayez dans un instant.');return;}
  try{
    const reg=await navigator.serviceWorker.register(BASE+'/sw.js');
    await navigator.serviceWorker.ready;
    const perm=await Notification.requestPermission();
    if(perm==='denied'){toast('Notifications bloquées : autorisez-les dans les réglages du navigateur.');return;}
    if(perm!=='granted'){toast('Autorisez les notifications pour être prévenu.');return;}
    let sub=await reg.pushManager.getSubscription();
    if(!sub)sub=await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:b64u(VAPID)});
    const r=await api('subscribe',{sub:JSON.stringify(sub)});
    toast(r.ok?'🔔 Notifications activées !':'Erreur, réessayez.');
  }catch(e){toast('Activation impossible : '+(e&&e.message?e.message:'erreur')); }
};
/* ---- Ajouter à l'écran d'accueil (PWA) ---- */
let deferredPrompt=null;
addEventListener('beforeinstallprompt',e=>{e.preventDefault();deferredPrompt=e;});
if('serviceWorker'in navigator){navigator.serviceWorker.register(BASE+'/sw.js').catch(()=>{});}
// masquer le bouton si déjà installée (mode standalone)
if(matchMedia('(display-mode: standalone)').matches||navigator.standalone){const ib=document.getElementById('installBtn');if(ib)ib.style.display='none';}
document.getElementById('installBtn').onclick=async()=>{
  if(deferredPrompt){deferredPrompt.prompt();await deferredPrompt.userChoice;deferredPrompt=null;return;}
  const iOS=/iphone|ipad|ipod/i.test(navigator.userAgent);
  toast(iOS?'Appuyez sur Partager ⬆︎ en bas, puis « Sur l\'écran d\'accueil »'
           :'Menu du navigateur ⋮ → « Ajouter à l\'écran d\'accueil »');
};
load();
{const p=new URLSearchParams(location.search);
 // 'bienvenue' est maintenant géré par le bandeau riche (maybeShowWelcome, appelé après le chargement des données)
 /* 'deja' / 'scan' : tableau « Re-bonjour » (maybeShowWelcome) */}
// tenir la carte à jour (le commerçant vient d'ajouter un point / une récompense)
setInterval(()=>{if(document.visibilityState==='visible')load();},20000);
document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible')load();});
</script>
<?php endif; ?>
</body></html>
