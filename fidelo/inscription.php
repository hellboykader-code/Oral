<?php
/* Fidelo — inscription commerçant (Part 3). Crée le compte + ouvre la session. */
require __DIR__ . '/lib.php'; require __DIR__ . '/lieu.php'; fidelo_session();
$LOCK = db_lock();   // sérialise les écritures concurrentes (lecture-modification-écriture)
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$csrf = csrf_token();
$err = '';

$dbCheck = db_load();
$signupOpen = ($dbCheck['settings']['signupOpen'] ?? true) !== false;
$placesOn = places_on($dbCheck);

/* Code promo (saisi) et code parrain (dans le lien ?p=…) */
$codePromo = promo_norm($_POST['promo'] ?? ($_GET['promo'] ?? ''));
$codeParr  = promo_norm($_POST['p'] ?? ($_GET['p'] ?? ''));
$parrainNom = '';
if ($codeParr !== '') { $pp = shop_by_parrain($dbCheck, $codeParr); $parrainNom = $pp['name'] ?? ''; }
$promoInfo = $codePromo !== '' ? promo_check($dbCheck, $codePromo) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!$signupOpen) { $err = 'Les inscriptions sont momentanément fermées.'; }
  elseif (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) { $err = 'Session expirée, réessayez.'; }
  elseif (trim($_POST['website'] ?? '') !== '') { $err = 'Erreur, réessayez.'; }   // piège à robots
  else {
    $db = db_load();
    if (!rate_hit($db, 'signup:' . client_ip(), 8, 3600)) { $err = 'Trop de tentatives, réessayez plus tard.'; db_save($db); }
    else {
      /* Lieu Google : uniquement un placeId reçu de Google dans CETTE session. */
      $place = places_pick((string)($_POST['placeId'] ?? ''));
      $r = trim($_POST['owner'] ?? '') === '' ? ['ok' => false, 'error' => 'owner'] : shop_create($db, [
        'owner' => $_POST['owner'] ?? '', 'place' => $place,
        'name' => $_POST['name'] ?? '', 'type' => $_POST['type'] ?? 'Commerce',
        'couleur' => $_POST['couleur'] ?? '', 'city' => $_POST['city'] ?? '', 'email' => $_POST['email'] ?? '',
        'pass' => $_POST['pass'] ?? '', 'pin' => $_POST['pin'] ?? '',
      ]);
      if (!$r['ok']) db_save($db);   // garde le compteur anti-abus (shop_create n'a rien modifié)
      if ($r['ok']) {
        // code promo puis parrainage : les deux créditent le nouveau commerce
        if ($codePromo !== '') promo_apply($db, $r['id'], $codePromo);
        if ($codeParr !== '')  parrain_link($db, $r['id'], $codeParr);
        db_save($db);
        // connexion immédiate
        auth_login($db, mb_strtolower(trim($_POST['email'])), $_POST['pass']);
        header('Location: ' . ($base ?: '') . '/index.php'); exit;
      }
      $map = ['owner'=>'Indiquez votre nom.','name'=>'Indiquez le nom du commerce.','email'=>'E-mail invalide.','pass'=>'Mot de passe : 8 caractères minimum, et pas une suite facile (12345678, motdepasse…).',
        'pin'=>'Le code doit contenir 4 chiffres.','weak'=>'Ce code est trop facile à deviner (1234, 0000…). Choisissez-en un autre.','exists'=>'Un compte existe déjà avec cet e-mail.'];
      $err = $map[$r['error']] ?? 'Erreur, vérifiez vos informations.';
    }
  }
}
$old = fn($k) => e(is_string($_POST[$k] ?? '') ? ($_POST[$k] ?? '') : '');
/* Carte essayée sur la page d'accueil : nom et couleur arrivent dans le lien. */
$nomEssai = $_POST['name'] ?? ($_GET['nom'] ?? ''); $nomEssai = is_string($nomEssai) ? mb_substr(trim($nomEssai), 0, 60) : '';
$couleur = couleur_ok($_POST['couleur'] ?? ($_GET['couleur'] ?? ''));
$types = ['Café','Restaurant','Boulangerie','Salon','Commerce'];
$te = ['Café'=>'☕','Restaurant'=>'🍽️','Boulangerie'=>'🥐','Salon'=>'💈','Commerce'=>'🛍️'];
$curType = $_POST['type'] ?? 'Café';
?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="<?= e($base) ?>/logo.svg"><link rel="apple-touch-icon" href="<?= e($base) ?>/apple-touch-icon.png">
<title>Créer ma carte de fidélité digitale — Fidelo</title>
<link rel="canonical" href="https://fidelo.site/inscription.php">
<meta name="description" content="Créez la carte de fidélité digitale de votre commerce : premier mois offert, jusqu'à 20 clients, sans commission. Vos clients n'installent rien.">
<meta name="theme-color" content="#000000">
<link rel="preload" href="fonts/outfit-800.woff2" as="font" type="font/woff2" crossorigin>
<style>
:root{--em:#00d64f;--em-d:#00b843;--em-btn:#00d64f;--or:#00d64f;--lien:#00d64f;--iv:#000000;--me:#111111;--me-d:#2a2a2a;--card:#fff;--line:#2a2a2a;--text:#1c2a25;--muted:#5a675f;--faint:#6f7c76;--deep:#000000;--bad:#ff5a4f;
--disp:"Outfit",system-ui,sans-serif;--body:"Outfit",system-ui,sans-serif;--mono:"Outfit",monospace;}
@media(prefers-color-scheme:dark){:root{--em:#3dff7f;--em-d:#00b843;--em-btn:#0E7F9B;--or:#00d64f;--lien:#3FD3EE;--iv:#000000;--me:#0b0b0b;--me-d:#183B45;--card:#0E323C;--line:#1C4650;--text:#e6efea;--muted:#9fc4cc;--faint:#8fa39a;}}
*{box-sizing:border-box}body{margin:0;background:var(--iv);color:var(--text);font-family:var(--body);-webkit-font-smoothing:antialiased}
h1,h2{font-family:var(--disp);font-weight:600;letter-spacing:-.02em;margin:0}button{font-family:inherit;cursor:pointer;border:0}
.top{padding:18px 22px;max-width:520px;margin:0 auto}.brand{font-family:var(--disp);font-weight:700;font-size:20px}.brand i{color:var(--or);font-style:normal}
.wrap{max-width:520px;margin:0 auto;padding:6px 22px 60px}
.kick{font-family:var(--mono);font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:var(--lien);font-weight:600}
h1{font-size:clamp(26px,5vw,34px);margin:8px 0 6px}.lead{color:var(--muted);font-size:15.5px;margin-bottom:22px}
.err{background:color-mix(in srgb,var(--bad) 12%,transparent);border:1px solid var(--bad);color:var(--bad);padding:12px 14px;border-radius:12px;font-size:14px;margin-bottom:16px}
.f{margin-bottom:14px}.f label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}.req{color:var(--or)}
.inp{width:100%;padding:13px 14px;border-radius:12px;border:1.5px solid var(--line);background:var(--card);color:var(--text);font-size:15px}
.inp:focus{outline:none;border-color:var(--em);box-shadow:0 0 0 4px color-mix(in srgb,var(--em) 14%,transparent)}
.hint{font-size:12px;color:var(--faint);margin-top:5px}.two{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.chips{display:flex;flex-wrap:wrap;gap:9px}.chip{padding:10px 14px;border-radius:11px;border:1.5px solid var(--line);background:var(--card);font-size:14px;font-weight:500;color:var(--muted)}
.chip.on{border-color:var(--em);background:color-mix(in srgb,var(--em) 10%,var(--card));color:var(--em-d);font-weight:600}
.couls{display:flex;flex-wrap:wrap;gap:10px}.couls button{width:44px;height:44px;border-radius:50%;border:0;box-shadow:0 0 0 1.5px var(--line)}.couls button[aria-pressed=true]{box-shadow:0 0 0 3px #000,0 0 0 5.5px #00d64f}
@media(max-width:480px){.couls{display:grid;grid-template-columns:repeat(4,44px);gap:12px 18px}}
.sep{font-family:var(--mono);font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:var(--faint);margin:22px 0 12px;padding-top:16px;border-top:1px solid var(--line)}
.code{max-width:150px;text-align:center;letter-spacing:.5em;font-family:var(--mono);font-size:20px;font-weight:600}
.btn{width:100%;padding:15px;border-radius:13px;background:var(--em-btn);color:#000;font-weight:700;font-size:15px;margin-top:8px}.btn:hover{background:#00b843}
.alt{text-align:center;margin-top:16px;font-size:14px;color:var(--muted)}.alt a{color:var(--lien);font-weight:600;text-decoration:none}
.trial{display:inline-flex;align-items:center;gap:7px;background:var(--me);border:1px solid var(--me-d);color:var(--em-d);padding:6px 12px;border-radius:16px;line-height:1.5;font-size:13px;font-weight:600;margin-bottom:16px}
.gsearch{display:flex;gap:8px}.gsearch[hidden]{display:none}.gsearch .inp{flex:1}
.gbtn{padding:0 16px;border-radius:12px;background:#1b1b1b;color:#fff;font-weight:700;font-size:14px;border:1.5px solid #2a2a2a}
.gres{display:flex;flex-direction:column;gap:6px;margin-top:8px}.gres:empty{display:none}
.gres button{display:block;text-align:left;width:100%;padding:11px 13px;border-radius:12px;background:#111;border:1.5px solid #2a2a2a;color:#fff;font-size:14px}
.gres button b{display:block;font-weight:600}.gres button span{display:block;font-size:12.5px;color:#8b8b8b;margin-top:2px}
.gres button:hover{border-color:#00d64f}.gres .gskip{background:none;border:0;color:#8b8b8b;font-size:13px;text-align:center;padding:6px}
.gres .gmsg{font-size:13px;color:#8b8b8b;padding:4px 2px}
.gpicked{display:flex;align-items:center;gap:11px;margin-top:8px;padding:11px 13px;border-radius:12px;background:color-mix(in srgb,#00d64f 10%,#111);border:1.5px solid #00d64f}
.gpicked[hidden]{display:none}.gpi{width:26px;height:26px;border-radius:50%;background:#00d64f;color:#000;display:grid;place-items:center;font-weight:800;flex:none}
.gpicked div{flex:1;min-width:0}.gpicked b{display:block;font-size:14px}.gpicked span{display:block;font-size:12.5px;color:#8b8b8b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gpicked button{background:none;color:#00d64f;font-weight:600;font-size:13px}
.flogo{width:1.35em;height:1.35em;display:inline-block;vertical-align:-.32em;margin-right:.32em}
</style><link rel="stylesheet" href="cash-theme.css?v=4">
</head><body>
<div class="top"><span class="brand"><svg class="flogo" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="15" fill="#00d64f"/><path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000"/><circle cx="22" cy="16.8" r="2.1" fill="#fff"/></svg>Fidelo</span></div>
<div class="wrap" role="main">
  <span class="kick">Inscription commerçant</span>
  <h1>Créez votre compte</h1>
  <p class="lead">3 minutes, et vos clients cumulent des points dès aujourd'hui.</p>
  <span class="trial">Premier mois offert, jusqu'à <?= PLAN_FREE_MAX ?> clients · sans carte bancaire · kit comptoir 19 € (une fois)</span>
  <?php if($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>
  <?php if (!$signupOpen): ?>
  <div style="background:#2a1210;border:1px solid #5a2a25;color:#ff8a80;padding:14px 16px;border-radius:12px;margin-bottom:16px;font-size:14px">
    Les inscriptions en ligne sont momentanément fermées. Contactez-nous pour ouvrir votre compte.
  </div>
  <?php endif; ?>
  <form method="post" autocomplete="on">
    <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true"
           style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <div class="two">
      <div class="f"><label>Votre nom <span class="req">*</span></label><input class="inp" name="owner" value="<?= $old('owner') ?>" placeholder="Prénom Nom" autocomplete="name" maxlength="60" required></div>
      <div class="f"><label>Nom du commerce <span class="req">*</span></label><input class="inp" name="name" id="shopName" value="<?= e($nomEssai) ?>" placeholder="Ex. Café des Amis" autocomplete="organization" required></div>
    </div>
    <?php if ($placesOn): ?>
    <div class="f gplace" id="gPlace">
      <label>📍 Votre boutique sur Google <span style="font-weight:400;color:var(--muted)">(recommandé)</span></label>
      <div class="gsearch"><input class="inp" id="gQ" placeholder="Nom de la boutique + ville" autocomplete="off"><button type="button" class="gbtn" id="gGo">Chercher</button></div>
      <div class="hint">Remplit l'adresse et le lien « Laisser un avis Google » de votre carte.</div>
      <div id="gRes" class="gres"></div>
      <div id="gPicked" class="gpicked" hidden><span class="gpi"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#000" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span><div><b id="gPN"></b><span id="gPA"></span></div><button type="button" id="gChange">Modifier</button></div>
      <input type="hidden" name="placeId" id="placeId" value="">
    </div>
    <?php endif; ?>
    <div class="f"><label>Type d'établissement</label>
      <div class="chips" id="chips">
        <?php foreach($types as $t): ?><button type="button" class="chip <?= $t===$curType?'on':'' ?>" data-t="<?= e($t) ?>"><?= $te[$t] ?> <?= e($t) ?></button><?php endforeach; ?>
      </div><input type="hidden" name="type" id="typeInp" value="<?= e($curType) ?>"></div>
    <div class="f"><label id="coulL">Couleur de votre carte <span style="font-weight:400;color:var(--muted)">(modifiable plus tard)</span></label>
      <div class="couls" id="couls" role="group" aria-labelledby="coulL">
        <?php foreach (CARTE_COULEURS as $k => $c): ?><button type="button" data-c="<?= $k ?>" aria-label="<?= e($c[0]) ?>" title="<?= e($c[0]) ?>" aria-pressed="<?= $k === $couleur ? 'true' : 'false' ?>" style="background:linear-gradient(140deg,<?= $c[1] ?> 25%,<?= $c[2] ?>)"></button><?php endforeach; ?>
      </div><input type="hidden" name="couleur" id="coulInp" value="<?= e($couleur) ?>"></div>
    <div class="two">
      <div class="f"><label>Ville</label><input class="inp" name="city" value="<?= $old('city') ?>" placeholder="Votre ville"><div class="hint">Optionnel.</div></div>
      <div class="f"><label>E-mail <span class="req">*</span></label><input class="inp" name="email" type="email" value="<?= $old('email') ?>" placeholder="vous@exemple.fr" required></div>
    </div>
    <div class="sep">🔒 Identifiants de connexion</div>
    <div class="two">
      <div class="f"><label>Mot de passe <span class="req">*</span></label><input class="inp" name="pass" type="password" placeholder="••••••••" minlength="8" required><div class="hint">8 caractères min.</div></div>
      <div class="f"><label>Confirmer <span class="req">*</span></label><input class="inp" id="pass2" type="password" placeholder="••••••••" required></div>
    </div>
    <div class="f"><label>Code d'accès rapide — 4 chiffres <span class="req">*</span></label>
      <input class="inp code" name="pin" id="pin" inputmode="numeric" maxlength="4" pattern="\d{4}" placeholder="••••" required>
      <div class="hint">Pour déverrouiller vite ensuite (visage ou ce code).</div></div>
    <div class="f">
      <label for="promo">Code promo <span style="font-weight:400;color:var(--muted)">(facultatif)</span></label>
      <input class="inp" name="promo" id="promo" maxlength="24" placeholder="Ex. LANCEMENT15"
             value="<?= e($codePromo) ?>" style="text-transform:uppercase;letter-spacing:.06em">
      <?php if ($promoInfo && $promoInfo['ok']): ?>
        <div class="hint" style="color:#00d64f;font-weight:600">✓ <?= e($promoInfo['promo']['label'] ?? 'Code valide') ?><?php
          if ($promoInfo['restant'] !== null) echo ' — il reste ' . (int)$promoInfo['restant'] . ' place' . ($promoInfo['restant']>1?'s':'');
        ?></div>
      <?php elseif ($promoInfo): ?>
        <div class="hint" style="color:var(--bad);font-weight:600"><?php
          echo ['inconnu'=>"Ce code n'existe pas.",'epuise'=>"Ce code est épuisé.",
                'expire'=>"Ce code a expiré.",'inactif'=>"Ce code n'est plus actif."][$promoInfo['error']] ?? "Code invalide.";
        ?></div>
      <?php endif; ?>
    </div>
    <?php if ($parrainNom !== ''): ?>
      <input type="hidden" name="p" value="<?= e($codeParr) ?>">
      <div style="background:color-mix(in srgb,var(--em) 10%,var(--card));border:1px solid var(--line);border-radius:12px;padding:12px 14px;margin-top:14px;font-size:13.5px">
        🤝 Vous êtes invité par <b><?= e($parrainNom) ?></b> — <b>2 mois de Fidelo complet offerts</b> pour vous deux.
      </div>
    <?php endif; ?>
    <button class="btn" type="submit">Créer mon compte &amp; démarrer</button>
    <p style="font-size:11.5px;color:var(--faint);line-height:1.6;margin-top:12px;text-align:center">
      En créant votre compte, vous acceptez nos
      <a href="mentions-legales.php" style="color:var(--lien)">mentions légales</a> et notre
      <a href="confidentialite.php" style="color:var(--lien)">politique de confidentialité</a>.
    </p>
  </form>
  <div class="alt">Déjà un compte ? <a href="<?= e($base) ?>/index.php">Se connecter</a></div>
</div>
<script>
const $=s=>document.querySelector(s);
$('#chips').onclick=e=>{const b=e.target.closest('.chip');if(!b)return;document.querySelectorAll('#chips .chip').forEach(c=>c.classList.remove('on'));b.classList.add('on');$('#typeInp').value=b.dataset.t;};
$('#couls').onclick=e=>{const b=e.target.closest('button');if(!b)return;const on=b.getAttribute('aria-pressed')==='true';document.querySelectorAll('#couls button').forEach(x=>x.setAttribute('aria-pressed','false'));b.setAttribute('aria-pressed',String(!on));$('#coulInp').value=on?'':b.dataset.c;};
<?php if ($placesOn): ?>
/* Recherche Google Places : le serveur interroge Google et garde les
   résultats en session ; on ne renvoie que le placeId choisi. */
(function(){
  const CSRF=<?= json_encode($csrf) ?>, q=$('#gQ'), res=$('#gRes');
  let touched=false;
  $('#shopName').addEventListener('input',()=>{if(!touched)q.value=$('#shopName').value;});
  q.addEventListener('input',()=>{touched=true;});
  const esc=x=>String(x).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  async function go(){
    const t=q.value.trim(); if(t.length<3){q.focus();return;}
    res.innerHTML='<div class="gmsg">Recherche…</div>';
    try{
      const r=await (await fetch('lieu.php?a=search',{method:'POST',headers:{'X-CSRF':CSRF,'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({q:t})})).json();
      if(!r.ok){res.innerHTML='<div class="gmsg">'+(r.error==='ratelimit'?'Trop de recherches, réessayez plus tard.':'Recherche indisponible pour le moment — vous pourrez le faire plus tard dans Réglages.')+'</div>';return;}
      res.innerHTML=(r.places.length?r.places.map(p=>'<button type="button" data-id="'+esc(p.id)+'"><b>'+esc(p.name)+'</b><span>'+esc(p.address)+'</span></button>').join(''):'<div class="gmsg">Aucun résultat. Essayez avec la ville ou la rue.</div>')
        +'<button type="button" class="gskip">Je ne trouve pas — continuer sans</button>';
    }catch(e){res.innerHTML='<div class="gmsg">Connexion impossible.</div>';}
  }
  $('#gGo').onclick=go;
  q.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();go();}});
  res.onclick=e=>{
    const b=e.target.closest('button'); if(!b)return;
    if(b.classList.contains('gskip')){res.innerHTML='';return;}
    $('#placeId').value=b.dataset.id;
    $('#gPN').textContent=b.querySelector('b').textContent;
    $('#gPA').textContent=b.querySelector('span').textContent;
    $('#gPicked').hidden=false; res.innerHTML=''; q.parentNode.hidden=true;
  };
  $('#gChange').onclick=()=>{$('#placeId').value='';$('#gPicked').hidden=true;q.parentNode.hidden=false;q.focus();};
})();
<?php endif; ?>
$('#pin').oninput=e=>{e.target.value=e.target.value.replace(/\D/g,'').slice(0,4);};
document.querySelector('form').addEventListener('submit',e=>{
  if(document.querySelector('[name=pass]').value!==$('#pass2').value){e.preventDefault();alert('Les mots de passe ne correspondent pas.');}
});
</script>
</body></html>
