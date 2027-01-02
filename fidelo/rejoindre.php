<?php
/* ==================================================================
   Fidelo — page « Rejoindre » (self-service client).
   Le client scanne le QR du commerce (?s=<joinToken>) avec l'appareil
   photo, saisit prénom + nom, obtient sa carte de fidélité.
   ================================================================== */
require __DIR__ . '/lib.php'; require __DIR__ . '/badge.php'; fidelo_session();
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
if (!($tm = tap_lire($tap))) $tap = '';
$voir = function (string $card, string $quoi) use ($base, $tap, $tm): string {
  if ($tap === '') return $base . '/carte.php?c=' . rawurlencode($card) . '&' . $quoi . '=1';
  cookie_card_set($card);
  return $base . '/badge.php?b=' . $tm['b'] . ($tm['p'] !== '' ? '&p=' . $tm['p'] : '') . '&m=' . $tm['m'] . '&nv=' . $quoi;
};
$db = db_load();
$shop = shop_by_join($db, $s);
if (!$shop && $j !== '') { $shop = shop_by_short($db, $j); if ($shop) $s = $shop['joinToken']; }
if ($shop) { $LOCK = db_lock($shop['id']); shop_hydrate($db, $shop['id']); $shop = shop_ref($db, $shop['id']); }
$err = '';
$parrain = $shop ? client_parrain($shop, $par) : null;
$bonus = $shop ? shop_welcome_bonus($shop) : 0;
/* Nouveau client : d'abord un petit tableau « Ajouter ma carte » / « Avis Google »,
   posé sur la page. Pas pour un ami invité (il vient pour sa carte), ni après un
   premier envoi, ni si le commerce n'a pas de page d'avis. */
$avis = $shop && web_url_ok((string)($shop['googleReview'] ?? '')) ? (string)$shop['googleReview'] : '';
$choix = $avis !== '' && $_SERVER['REQUEST_METHOD'] !== 'POST' && !$parrain && empty($_GET['nouveau']) && empty($_GET['carte']);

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
  else {
    $r = client_inscrire($db, $shop, (string)($_POST['prenom'] ?? ''), (string)($_POST['nom'] ?? ''), (string)($_POST['tel'] ?? ''), $parrain);
    if (isset($r['card'])) { header('Location: ' . $voir($r['card'], $r['quoi'])); exit; }
    $err = $r['err'];
  }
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
.ch{position:fixed;inset:0;z-index:50;background:rgba(0,0,0,.72);display:flex;align-items:flex-end;justify-content:center}
.ch[hidden]{display:none}
.ch-s{width:100%;max-width:440px;max-height:94vh;max-height:94dvh;overflow-y:auto;background:#111;border-radius:30px 30px 0 0;padding:26px 20px calc(22px + env(safe-area-inset-bottom));text-align:center;animation:chUp .38s cubic-bezier(.2,.8,.2,1)}
@keyframes chUp{from{transform:translateY(100%)}}
@media(min-width:600px){.ch{align-items:center}.ch-s{border-radius:30px;padding-bottom:26px}}
@media(prefers-reduced-motion:reduce){.ch-s{animation:none}}
.ch-l{display:block;width:84px;height:84px;border-radius:50%;object-fit:contain;margin:0 auto}
.ch-n{margin-top:12px;color:#a3a3a3;font-weight:600;font-size:17px;overflow-wrap:anywhere}
.ch-t{font-size:31px;color:#fff;font-weight:700;margin:2px 0 20px}
.ch-b{display:flex;align-items:center;gap:14px;width:100%;min-height:74px;padding:14px 18px;margin-top:12px;border-radius:22px;text-align:left;text-decoration:none;background:#242424;color:#fff}
.ch-b:active{transform:scale(.98);opacity:.85}
.ch-b svg{width:26px;height:26px;flex:none}.ch-b span{flex:1;min-width:0;font-size:14px;line-height:1.35;color:#a3a3a3}
.ch-b b{display:block;font-size:18px;font-weight:600;color:#fff}.ch-b .f{width:16px;height:16px}
.ch-p{background:#00d64f;color:#000}.ch-p b{color:#000}.ch-p span{color:#052c12}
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
      <label>Prénom *</label><input class="inp" name="prenom" placeholder="Votre prénom" required<?= $choix ? '' : ' autofocus' ?> value="<?= e($_POST['prenom'] ?? '') ?>">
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
<?php if($choix):
  $promesse = $tap !== '' ? 'Votre premier point est ajouté dès maintenant'
    : ($bonus > 0 ? $bonus . ' point' . ($bonus > 1 ? 's offerts' : ' offert') . ' dès maintenant'
    : ($rw ? (int)$rw[0]['pts'] . ' points : ' . $rw[0]['t'] : 'Un point à chaque passage'));
  $suite = $base . '/rejoindre.php?s=' . rawurlencode($s) . ($tap !== '' ? '&tap=' . rawurlencode($tap) : '') . '&carte=1';
?>
<div class="ch" id="ch" role="dialog" aria-modal="true" aria-labelledby="chT"><div class="ch-s">
  <img class="ch-l" src="<?= e($base) ?>/brand.php?s=<?= e(rawurlencode($shop['id'])) ?>&amp;t=logo&amp;v=<?= (int)($shop['brandAt'] ?? 1) ?>" alt="">
  <div class="ch-n"><?= e($shop['name']) ?></div><h2 class="ch-t" id="chT">Bienvenue</h2>
  <a class="ch-b ch-p" id="chCarte" href="<?= e($suite) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M3 10h18"/></svg>
    <span><b>Ajouter ma carte</b><?= e($promesse) ?></span><svg class="f" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></a>
  <a class="ch-b" id="chAvis" href="<?= e($avis) ?>" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="#fbbc04" aria-hidden="true"><path d="M12 2.5l2.9 6.1 6.6.9-4.8 4.6 1.2 6.6L12 17.5l-5.9 3.2 1.2-6.6L2.5 9.5l6.6-.9z"/></svg>
    <span><b>Laisser un avis Google</b>Racontez votre passage ici</span><svg class="f" viewBox="0 0 24 24" fill="none" stroke="#a3a3a3" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17L17 7M9 7h8v8"/></svg></a>
</div></div>
<script>
(function(){
  var ch=document.getElementById('ch'), page=document.querySelector('.wrap'), ca=document.getElementById('chCarte');
  page.inert=true; document.body.style.overflow='hidden';
  /* Sans JavaScript, le lien recharge la page avec le formulaire seul. */
  ca.onclick=function(e){ e.preventDefault(); ch.hidden=true; page.inert=false; document.body.style.overflow='';
    var f=document.querySelector('[name=prenom]'); f.scrollIntoView({block:'center'}); f.focus({preventScroll:true}); };
  document.getElementById('chAvis').addEventListener('click',function(){
    try{ navigator.sendBeacon(<?= json_encode($base . '/clip.php') ?>, new URLSearchParams({a:'avis',s:<?= json_encode($s) ?>})); }catch(e){} });
})();
</script>
<?php endif; ?>
</body></html>
