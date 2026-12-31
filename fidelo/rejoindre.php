<?php
/* ==================================================================
   Fidelo — page « Rejoindre » (self-service client).
   Le client scanne le QR du commerce (?s=<joinToken>) avec l'appareil
   photo, saisit prénom + nom, obtient sa carte de fidélité.
   ================================================================== */
require __DIR__ . '/lib.php'; fidelo_session();
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$csrf = csrf_token();
$s = preg_replace('/[^A-Za-z0-9_-]/', '', $_GET['s'] ?? ($_POST['s'] ?? ''));
$j = preg_replace('/[^A-Za-z0-9]/', '', $_GET['j'] ?? ($_POST['j'] ?? ''));
/* Parrainage client : ?par=<code du parrain> (lien partagé depuis sa carte). */
$par = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper($_GET['par'] ?? ($_POST['par'] ?? ''))), 0, 12);
/* Nouveau client arrivé par le badge « Point » du commerçant : la lecture
   (<badge>.<numéro>) est gardée pendant l'inscription, puis rendue à badge.php, qui
   la vérifie et ajoute le premier point. Rien n'est crédité ici. */
$tap = $_GET['tap'] ?? ($_POST['tap'] ?? '');
if (!preg_match('/^([A-Za-z0-9]{6,16})\.(?:([0-9A-Fa-f]{32})\.)?([0-9A-Fa-f]{16}|[0-9A-F]{14}x[0-9A-F]{6})$/D', $tap, $tm)) $tap = '';
$voir = function (string $card, string $quoi) use ($base, $tap, $tm): string {
  if ($tap === '') return $base . '/carte.php?c=' . rawurlencode($card) . '&' . $quoi . '=1';
  cookie_card_set($card);
  return $base . '/badge.php?b=' . $tm[1] . ($tm[2] !== '' ? '&p=' . $tm[2] : '') . '&m=' . $tm[3] . '&nv=' . $quoi;
};
$db = db_load();
$shop = shop_by_join($db, $s);
if (!$shop && $j !== '') { $shop = shop_by_short($db, $j); if ($shop) $s = $shop['joinToken']; }
if ($shop) { $LOCK = db_lock($shop['id']); shop_hydrate($db, $shop['id']); $shop = shop_ref($db, $shop['id']); }
$err = '';
$parrain = null;   // client parrain (même commerce uniquement)
if ($shop && $par !== '' && shop_ref_bonus($shop) > 0) {
  foreach ($shop['clients'] ?? [] as $pc) {
    if (($pc['rc'] ?? '') !== '' && hash_equals($pc['rc'], $par) && empty($pc['corbeille'])) { $parrain = $pc; break; }
  }
}
$bonus = $shop ? shop_welcome_bonus($shop) : 0;

/* Client DÉJÀ inscrit sur ce téléphone (cookie fidelo_card d'une carte de CE
   commerce) : au lieu du formulaire, on l'emmène directement sur sa carte avec
   le tableau « Wallet + avis » (?scan=1). ?nouveau=1 force le formulaire
   (téléphone partagé, « Ce n'est pas moi »). */
if ($shop && $_SERVER['REQUEST_METHOD'] !== 'POST' && empty($_GET['nouveau'])) {
  $ck = cookie_card_for($shop['id']);
  if ($ck !== '') foreach ($shop['clients'] ?? [] as $kc) {
    if (client_has_card($kc, $ck) && empty($kc['corbeille']) && empty($kc['blank'])) {
      header('Location: ' . ($base ?: '') . '/carte.php?c=' . rawurlencode($ck) . '&scan=1'); exit;
    }
  }
}

if ($shop && $_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) { $err = 'Session expirée, réessayez.'; }
  /* Par commerce : ses clients partagent souvent une même adresse (Wi-Fi du magasin,
     opérateur mobile). Avant : 12 par heure tous commerces confondus. */
  elseif (!rate_hit($db, 'join:' . $shop['id'] . ':' . client_ip(), 60, 3600) || !rate_hit($db, 'join:' . client_ip(), 120, 3600)) { $err = 'Trop de demandes, réessayez plus tard.'; db_save($db); }
  else {
    $prenom = trim($_POST['prenom'] ?? '');
    $nom    = trim($_POST['nom'] ?? '');
    if ($prenom === '') { $err = 'Indiquez votre prénom.'; }
    else {
      $name = mb_substr(trim($prenom . ' ' . $nom), 0, 50);
      $tel  = mb_substr(trim($_POST['tel'] ?? ''), 0, 30);
      // ANTI-DOUBLON : si cette personne a déjà une carte ici, on la lui rend (pas de 2e carte)
      $dup = client_find_existing($shop, $name, $tel);
      if ($dup && !same_person($name, (string)($dup['name'] ?? ''))) {
        /* Connaître le numéro de quelqu'un ne suffit pas pour ouvrir SA carte. */
        $err = rate_hit($db, 'joindup:' . client_ip(), 5, 3600)
          ? "Ce numéro a déjà une carte ici. Écrivez le même prénom et le même nom que le jour de l'inscription, ou demandez au commerçant."
          : 'Trop de demandes, réessayez plus tard.';
        db_save($db);
        goto fin_post;
      }
      if ($dup) { header('Location: ' . $voir((string)$dup['card'], 'deja')); exit; }
      if (shop_readonly($db, $shop)) { $err = "Ce commerce n'accepte pas de nouvelle carte pour le moment."; goto fin_post; }
      $q = quota_restant($shop, count(real_clients($shop['clients'] ?? [])));
      if ($q !== null && $q <= 0) {
        $err = "Ce commerce ne peut pas créer de nouvelle carte pour le moment. Parlez-en au commerçant.";
        goto fin_post;
      }
      $card = unique_card($db);
      foreach ($db['shops'] as $i => $sh) if ($sh['id'] === $shop['id']) {
        $nc = [
          'id' => 'F' . rid(6), 'name' => $name, 'tel' => $tel ?: '—',
          'points' => $bonus, 'visits' => 0, 'last' => now(), 'card' => $card, 'push' => [], 'created' => now(),
        ];
        if ($bonus > 0) $nc['welcomeGift'] = $bonus;
        if ($parrain) $nc['refBy'] = $parrain['id'];
        $db['shops'][$i]['clients'][] = $nc;
        if ($bonus > 0) $db['shops'][$i]['events'][] = ['at' => now(), 'type' => 'bienvenue', 'cid' => $nc['id'], 'pts' => $bonus];
        db_save($db);
        header('Location: ' . $voir($card, 'bienvenue'));
        exit;
      }
    }
  }
  fin_post:;
}
?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="<?= e($base) ?>/logo.svg"><link rel="apple-touch-icon" href="<?= e($base) ?>/apple-touch-icon.png">
<title><?= $shop ? 'Rejoindre '.e($shop['name']) : 'Fidelo' ?></title><meta name="theme-color" content="#000000">
<link rel="preload" href="fonts/outfit-800.woff2" as="font" type="font/woff2" crossorigin>
<style>
:root{--em:#00d64f;--em-d:#00b843;--or:#00d64f;--or-l:#7dffaa;--iv:#000000;--card:#fff;--line:#2a2a2a;--text:#1c2a25;--muted:#5a675f;--faint:#6f7c76;--deep:#000000;--bad:#ff5a4f;
--disp:"Outfit",system-ui,sans-serif;--body:"Outfit",system-ui,sans-serif;}
@media(prefers-color-scheme:dark){:root{--em:#3dff7f;--em-d:#00b843;--or:#00d64f;--iv:#000000;--card:#0E323C;--line:#1C4650;--text:#e6efea;--muted:#9fc4cc;--faint:#8fa39a;}}
*{box-sizing:border-box}body{margin:0;min-height:100vh;font-family:var(--body);color:#eef7f2;-webkit-font-smoothing:antialiased;
background:radial-gradient(70% 40% at 80% 5%,rgba(0,214,79,.2),transparent 60%),radial-gradient(60% 40% at 15% 100%,rgba(0,214,79,.16),transparent 62%),linear-gradient(168deg,#000000,#0b0b0b 55%,#000000)}
h1,h2{font-family:var(--disp);font-weight:600;letter-spacing:-.02em;margin:0}
.wrap{max-width:420px;margin:0 auto;padding:34px 22px;min-height:100vh;display:flex;flex-direction:column}
.brand{font-family:var(--disp);font-weight:700;font-size:19px;color:#fff}.brand i{color:var(--or);font-style:normal}
.shopcard{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:18px;padding:18px;margin-top:28px;display:flex;align-items:center;gap:13px}
.shopcard .ic{width:48px;height:48px;border-radius:13px;background:var(--em);color:#000000;display:grid;place-items:center;font-family:var(--disp);font-weight:700;font-size:20px}
.shopcard .nm{font-family:var(--disp);font-weight:600;font-size:19px;color:#fff}.shopcard .sb{font-size:12px;color:rgba(238,247,242,.6)}
.hero{margin-top:30px}.hero h1{font-size:30px;color:#fff}.hero p{color:rgba(238,247,242,.7);font-size:15px;margin-top:10px}
.rew{display:flex;gap:8px;margin-top:18px;flex-wrap:wrap}.rew span{background:rgba(0,214,79,.14);border:1px solid rgba(0,214,79,.4);color:var(--or-l);padding:6px 11px;border-radius:99px;font-size:12.5px;font-weight:600}
form{margin-top:26px}label{display:block;font-size:13px;font-weight:600;color:rgba(238,247,242,.75);margin:14px 0 6px}
.inp{width:100%;padding:14px;border-radius:13px;border:1.5px solid rgba(255,255,255,.14);background:rgba(255,255,255,.06);color:#fff;font-size:16px}
.inp:focus{outline:none;border-color:var(--em)}.inp::placeholder{color:rgba(238,247,242,.4)}
.btn{width:100%;margin-top:22px;padding:16px;border-radius:14px;background:var(--em);color:#000000;font-weight:700;font-size:16px;border:0;cursor:pointer}
.btn:hover{background:#3dff7f}
.gmenu{display:flex;gap:6px;align-items:center;text-decoration:none}.gmenu span{margin-left:auto;color:#8b8b8b}
.gift{margin-top:14px;background:#111;border:1px solid #2a2a2a;border-radius:14px;padding:12px 14px;font-size:14px;color:#fff}.gift b{color:#00d64f}
.err{background:rgba(224,122,99,.16);border:1px solid var(--bad);color:#ffb9a6;padding:12px 14px;border-radius:12px;font-size:14px;margin-top:16px}
.foot{margin-top:auto;padding-top:26px;text-align:center;font-size:12px;color:rgba(238,247,242,.45)}
.empty{text-align:center;margin-top:20vh}
.flogo{width:1.35em;height:1.35em;display:inline-block;vertical-align:-.32em;margin-right:.32em}
</style><link rel="stylesheet" href="cash-theme.css?v=4">
</head><body>
<div class="wrap" role="main">
  <div class="brand"><svg class="flogo" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="15" fill="#00d64f"/><path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000"/><circle cx="22" cy="16.8" r="2.1" fill="#fff"/></svg>Fidelo</div>
  <?php if(!$shop): ?>
    <div class="empty"><h2 style="color:#fff">Lien invalide</h2><p style="color:rgba(238,247,242,.7);margin-top:10px">Ce QR ne correspond à aucun commerce. Demandez au personnel de vous en présenter un valide.</p></div>
  <?php else:
    $rw = $shop['rewards'] ?? []; usort($rw, fn($a,$b)=>$a['pts']-$b['pts']);
  ?>
    <div class="shopcard"><div class="ic"><?= e(strtoupper(mb_substr($shop['name'],0,1))) ?></div>
      <div><div class="nm"><?= e($shop['name']) ?></div><div class="sb">Programme de fidélité</div></div></div>
    <div class="hero"><h1>Votre carte de fidélité, offerte 🎁</h1>
      <p>Créez-la en 10 secondes. Rien à installer : elle se range dans votre téléphone. Chaque passage compte.</p>
      <?php if($rw): ?><div class="rew"><?php foreach(array_slice($rw,0,3) as $r): ?><span><?= (int)$r['pts'] ?> pts · <?= e($r['t']) ?></span><?php endforeach; ?></div><?php endif; ?>
      <?php if($bonus > 0): ?><div class="gift">🎁 <b><?= $bonus ?> point<?= $bonus > 1 ? 's' : '' ?> offert<?= $bonus > 1 ? 's' : '' ?></b> dès la création de votre carte</div><?php endif; ?>
      <?php if($tap !== ''): ?><div class="gift">⭐ Votre <b>premier point</b> est ajouté dès la création de votre carte</div><?php endif; ?>
      <?php if($parrain): $rb = shop_ref_bonus($shop); ?><div class="gift">👥 Invité par <b><?= e(explode(' ', trim($parrain['name']))[0]) ?></b> : <?= $rb ?> point<?= $rb > 1 ? 's' : '' ?> offert<?= $rb > 1 ? 's' : '' ?> à chacun de vous à votre 1<sup>er</sup> passage</div><?php endif; ?>
      <?php if(shop_has_menu($shop)): ?><a class="gift gmenu" href="<?= e($base) ?>/menu.php?s=<?= e($shop['id']) ?>" target="_blank" rel="noopener">📖 <b>Voir le menu</b> de <?= e($shop['name']) ?> <span>↗</span></a><?php endif; ?>
    </div>
    <p style="margin:22px 0 0;font-size:13.5px;line-height:1.5;color:rgba(238,247,242,.7)"><b style="color:#fff">Déjà une carte ici ?</b> Écrivez le même prénom, le même nom et le même téléphone : vous retrouvez votre carte et vos points.</p>
    <?php if($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="s" value="<?= e($s) ?>"><?php if($parrain): ?><input type="hidden" name="par" value="<?= e($par) ?>"><?php endif; ?><?php if($tap !== ''): ?><input type="hidden" name="tap" value="<?= e($tap) ?>"><?php endif; ?>
      <label>Prénom *</label><input class="inp" name="prenom" placeholder="Votre prénom" required autofocus value="<?= e($_POST['prenom'] ?? '') ?>">
      <label>Nom</label><input class="inp" name="nom" placeholder="Votre nom" value="<?= e($_POST['nom'] ?? '') ?>">
      <label>Téléphone <span style="color:rgba(238,247,242,.4);font-weight:400">(recommandé — retrouve votre carte si vous changez de téléphone)</span></label>
      <input class="inp" name="tel" inputmode="tel" placeholder="06 12 34 56 78" value="<?= e($_POST['tel'] ?? '') ?>">
      <button class="btn" type="submit">Créer ma carte →</button>
      <p style="font-size:11.5px;color:rgba(238,247,242,.55);line-height:1.6;margin-top:14px">
        En créant votre carte, vous acceptez que <b><?= e($shop['name']) ?></b> conserve votre prénom,
        votre nom et votre téléphone pour gérer votre fidélité. Aucune publicité, aucune revente
        de vos données. Vous pouvez demander leur suppression à tout moment auprès du commerce. <a href="confidentialite.php" style="color:inherit;text-decoration:underline">Confidentialité</a>.
      </p>
    </form>
    <div class="foot">Propulsé par Fidelo · Vos points sont crédités par le commerçant.</div>
  <?php endif; ?>
</div>
</body></html>
