<?php
/* Fidelo — affichette imprimable (QR d'inscription à poser dans le commerce).
   Par défaut : A5 paysage (présentoir de comptoir incliné), imprimé en deux
   exemplaires sur une feuille A4 à couper en deux. ?f=a4 : A4 paysage.
   ?f=portrait : A4 portrait. ?nfc=0 : sans l'emplacement de la carte NFC
   (elle se glisse derrière la feuille, dans le présentoir). */
require __DIR__ . '/lib.php';
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$s = preg_replace('/[^A-Za-z0-9_-]/', '', $_GET['s'] ?? '');
$db = db_load();
$shop = shop_by_join($db, $s);
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$joinUrl = $scheme . '://' . $host . ($base ?: '') . '/rejoindre.php?s=' . $s;
if (!$shop) { http_response_code(404); exit('Commerce introuvable.'); }
$shortUrl = preg_replace('#^https?://#', '', $scheme . '://' . $host . ($base ?: '') . '/j/' . ($shop['shortCode'] ?? ''));
$rw = $shop['rewards'] ?? []; usort($rw, fn($a,$b)=>$a['pts']-$b['pts']);
$f = in_array($_GET['f'] ?? '', ['a4', 'portrait'], true) ? $_GET['f'] : 'a5';
$portrait = $f === 'portrait'; $a5 = $f === 'a5';
$nfc = !$portrait && ($_GET['nfc'] ?? '1') !== '0';
$lien = fn(string $f, bool $nfc) => 'affiche.php?' . http_build_query(['s' => $s] + ($f === 'a5' ? [] : ['f' => $f]) + ($nfc ? [] : ['nfc' => 0]));
$lnom = mb_strlen($shop['name']);
?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="<?= e($base) ?>/logo.svg"><link rel="apple-touch-icon" href="<?= e($base) ?>/apple-touch-icon.png">
<title>Affichette — <?= e($shop['name']) ?></title>
<style>@font-face{font-family:'Outfit';src:url(fonts/outfit-400.woff2) format('woff2');font-weight:400}@font-face{font-family:'Outfit';src:url(fonts/outfit-500.woff2) format('woff2');font-weight:500}@font-face{font-family:'Outfit';src:url(fonts/outfit-600.woff2) format('woff2');font-weight:600}@font-face{font-family:'Outfit';src:url(fonts/outfit-700.woff2) format('woff2');font-weight:700}@font-face{font-family:'Outfit';src:url(fonts/outfit-800.woff2) format('woff2');font-weight:800}</style>
<style>
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
:root{--tq:#00b843;--tq-d:#00a33b;--co:#d1fc71;--ink:#0b0b0b;--cream:#F3FCFD;--line:#D6EEF1;--muted:#4e767f;
--grad:linear-gradient(125deg,#00b843 0%,#00d64f 45%,#d1fc71 112%);
--disp:"Outfit",sans-serif;--body:"Outfit",sans-serif}
body{margin:0;font-family:var(--body);background:#e2e7e9;color:var(--ink)}
.bar{max-width:640px;margin:0 auto;padding:16px 20px;display:flex;gap:10px;align-items:center}
.bar .t{display:flex;align-items:center;gap:7px;font-family:var(--disp);font-weight:800;font-size:18px}
.bar .t i{color:var(--co);font-style:normal}.bar .t svg{width:24px;height:24px}
.btn{margin-left:auto;padding:12px 20px;border-radius:12px;background:var(--grad);color:#fff;font-weight:700;border:0;cursor:pointer;font-size:14.5px;font-family:var(--body);box-shadow:0 12px 26px -12px rgba(0,214,79,.7)}
.hint{max-width:640px;margin:0 auto 8px;padding:0 20px;color:var(--muted);font-size:13px}
.sheet{max-width:640px;margin:0 auto 40px;background:#fff;border-radius:18px;overflow:hidden;box-shadow:0 22px 54px -22px rgba(0,0,0,.34)}
.poster{aspect-ratio:210/297;display:flex;flex-direction:column;align-items:center;text-align:center;padding:8.5% 8%;
  background:radial-gradient(80% 42% at 82% 6%,rgba(0,214,79,.10),transparent 60%),#fff}
.top{display:flex;align-items:center;gap:7px;font-family:var(--disp);font-weight:800;font-size:21px;color:var(--ink)}
.top i{color:var(--co);font-style:normal}.top svg{width:27px;height:27px}
.h1{font-family:var(--disp);font-weight:800;font-size:min(8.4vw,38px);line-height:1.04;letter-spacing:-.02em;margin-top:8%}
.shopn{font-family:var(--disp);font-weight:800;font-size:min(5.4vw,23px);color:var(--tq-d);margin-top:12px}
.sub{color:var(--muted);font-size:min(3.9vw,16px);margin-top:10px;max-width:26ch}
.qrbox{width:46%;max-width:230px;aspect-ratio:1;background:#fff;border:2px solid var(--line);border-radius:20px;padding:4%;margin-top:6%;
  box-shadow:0 18px 34px -18px rgba(0,214,79,.5)}
.qrbox svg{display:block;width:100%;height:100%}
.cta{font-family:var(--disp);font-weight:800;font-size:min(4.8vw,20px);color:var(--tq);margin-top:5%}
/* rabais / lien court pour les téléphones anciens */
.link{margin-top:14px;background:var(--cream);border:1.5px solid var(--line);border-radius:12px;padding:10px 16px;font-size:min(3.4vw,14px);color:var(--muted);line-height:1.5}
.link b{color:var(--ink);font-family:var(--body);font-weight:800;letter-spacing:.01em}
/* étapes (portrait) */
.steps{display:flex;gap:4%;margin-top:6%;width:100%;justify-content:center}
.steps .st{display:flex;flex-direction:column;align-items:center;gap:7px;width:30%;color:var(--muted);font-size:min(3.1vw,12.5px);line-height:1.35}
.steps .n{width:34px;height:34px;border-radius:50%;background:var(--grad);color:#fff;display:flex;align-items:center;justify-content:center;font-family:var(--disp);font-weight:800;font-size:16px}
/* récompenses */
.chips{display:flex;gap:7px;flex-wrap:wrap;justify-content:center;margin-top:6%}
.chips span{background:var(--cream);color:var(--tq-d);padding:6px 13px;border-radius:99px;font-size:min(3.2vw,13px);font-weight:700}
.foot{margin-top:auto;color:#9bb0b4;font-size:min(2.9vw,12px);padding-top:5%}
.copie{display:none}
/* ---- paysage : tout est en « unités » (297 × 210) : 1 mm en A4, 0,707 mm en A5 ---- */
.pays .bar,.pays .hint,.pays .sheet{max-width:980px}
.fmt{display:flex;gap:8px;flex-wrap:wrap;max-width:980px;margin:0 auto 10px;padding:0 20px}
.fmt a{padding:9px 14px;border-radius:99px;background:#fff;border:1.5px solid #c9d3d6;color:var(--ink);font-size:13.5px;font-weight:600;text-decoration:none}
.fmt a.on{background:#0b0b0b;border-color:#0b0b0b;color:#fff}
.pays .sheet{container-type:inline-size;border-radius:14px}
.land{--u:1mm;aspect-ratio:297/210;display:flex;gap:calc(var(--u)*9);padding:calc(var(--u)*10);background:#fff;overflow:hidden}
@supports (width:1cqw){.land{--u:calc(100cqw/297)}}
.lg{flex:1;min-width:0;display:flex;flex-direction:column;padding:calc(var(--u)*3) 0 calc(var(--u)*1) calc(var(--u)*3)}
.sh{display:flex;align-items:center;gap:calc(var(--u)*4)}
.sh img{width:calc(var(--u)*21);height:calc(var(--u)*21);border-radius:50%;flex:none}
.sh b{font-weight:800;font-size:calc(var(--u)*var(--n));line-height:1.08;letter-spacing:-.01em;overflow-wrap:anywhere;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.ti{font-weight:800;font-size:calc(var(--u)*17.5);line-height:1;letter-spacing:-.03em;margin-top:calc(var(--u)*11)}
.ti em{font-style:normal;color:var(--tq-d)}
.su{font-size:calc(var(--u)*6);line-height:1.3;color:#3d4a4d;margin-top:calc(var(--u)*5)}
.ca{display:flex;align-items:center;gap:calc(var(--u)*4);background:#0b0b0b;color:#fff;border-radius:calc(var(--u)*6);padding:calc(var(--u)*4.5) calc(var(--u)*6);margin-top:calc(var(--u)*8)}
.ca svg{width:calc(var(--u)*13);height:calc(var(--u)*13);flex:none}
.ca div{min-width:0}
.ca .p{color:#00d64f;font-weight:700;font-size:calc(var(--u)*5.2)}
.ca .c{font-weight:800;font-size:calc(var(--u)*var(--n));line-height:1.12;overflow-wrap:anywhere;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.et{display:flex;gap:calc(var(--u)*5);margin-top:auto;padding-top:calc(var(--u)*4)}
.et div{flex:1;font-size:calc(var(--u)*4.3);line-height:1.28;color:#3d4a4d;font-weight:500}
.et b{display:flex;align-items:center;justify-content:center;width:calc(var(--u)*8);height:calc(var(--u)*8);border-radius:50%;background:#00d64f;color:#000;font-weight:800;font-size:calc(var(--u)*4.8);margin-bottom:calc(var(--u)*2)}
.pi{margin-top:calc(var(--u)*6);font-size:calc(var(--u)*3.6);color:#5b6a6d}
.pi b{color:var(--ink)}
.pan{width:calc(var(--u)*108);flex:none;background:#00d64f;color:#000;border-radius:calc(var(--u)*9);display:flex;flex-direction:column;align-items:center;justify-content:space-between;padding:calc(var(--u)*7) calc(var(--u)*8);text-align:center}
.pan .t1{font-weight:800;font-size:calc(var(--u)*10);line-height:1.05;letter-spacing:-.02em}
.pan .t2{font-weight:600;font-size:calc(var(--u)*4.6);line-height:1.25;margin-top:calc(var(--u)*1.5)}
.lqr{background:#fff;border-radius:calc(var(--u)*5);padding:calc(var(--u)*6);width:calc(var(--u)*78);height:calc(var(--u)*78)}
.sans .pan{justify-content:center;gap:calc(var(--u)*12)}
.sans .lqr{width:calc(var(--u)*92);height:calc(var(--u)*92)}
.lqr svg{display:block;width:100%;height:100%}
.zn{width:calc(var(--u)*92);height:calc(var(--u)*58);border:calc(var(--u)*.9) dashed #000;border-radius:calc(var(--u)*6);display:flex;align-items:center;gap:calc(var(--u)*4);padding:0 calc(var(--u)*6);text-align:left}
.zn svg{width:calc(var(--u)*27);height:calc(var(--u)*27);flex:none}
.zn .ou{font-weight:600;font-size:calc(var(--u)*4.6)}
.zn .t1{font-size:calc(var(--u)*8)}
@media print{
  @page{size:<?= $f === 'a4' ? 'A4 landscape' : 'A4 portrait' ?>;margin:0}
  html,body{margin:0;background:#fff}.bar,.hint,.fmt{display:none}
  .pays .sheet{width:297mm;max-width:none;border-radius:0}
  .land{--u:1mm;width:297mm;height:209.5mm;aspect-ratio:auto}
  <?php if ($a5): ?>.pays .sheet{width:210mm;container-type:normal}
  .land{--u:.70707mm;width:210mm;height:148.4mm}
  .sheet+.sheet{border-top:.2mm dashed #b9b9b9}
  .copie{display:block!important}<?php endif; ?>
  .sheet{box-shadow:none;border-radius:0;margin:0;max-width:none}
  .poster{aspect-ratio:auto;height:100vh;padding:9% 8%}
}
</style></head><body class="<?= $portrait ? '' : 'pays' ?>">
<div class="bar">
  <span class="t"><svg viewBox="0 0 32 32"><circle cx="16" cy="16" r="15" fill="#00d64f"/><path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000"/><circle cx="22" cy="16.8" r="2.1" fill="#fff"/></svg>Fidelo<i>.</i></span>
  <button class="btn" onclick="window.print()">🖨️ Imprimer l'affichette</button>
</div>
<div class="fmt">
  <a class="<?= $a5 ? 'on' : '' ?>" href="<?= e($lien('a5', $nfc || $portrait)) ?>">A5 paysage (conseillé)</a>
  <a class="<?= $f === 'a4' ? 'on' : '' ?>" href="<?= e($lien('a4', $nfc || $portrait)) ?>">A4 paysage</a>
  <a class="<?= $portrait ? 'on' : '' ?>" href="<?= e($lien('portrait', true)) ?>">A4 portrait</a>
  <?php if (!$portrait): ?><a href="<?= e($lien($f, !$nfc)) ?>"><?= $nfc ? 'Retirer la zone NFC' : 'Ajouter la zone NFC' ?></a><?php endif; ?>
</div>
<div class="hint"><?php if ($portrait): ?>Imprimez en A4, puis posez l'affichette sur votre comptoir. Vos clients scannent avec l'appareil photo de leur téléphone.<?php else: ?>
<?php if ($a5): ?>Imprimez sur une feuille A4 normale, à l'échelle <b>100 %</b> : vous obtenez <b>deux affichettes A5</b>. Coupez la feuille en deux, puis glissez-les dans un présentoir incliné A5 paysage.<?php else: ?>Imprimez en A4 <b>paysage</b>, à l'échelle <b>100 %</b>, puis glissez la feuille dans un présentoir incliné A4 paysage.<?php endif; ?>
<?php if ($nfc): ?> Collez la carte NFC « Inscription » <b>derrière la feuille</b>, au niveau du cadre en pointillés, puis vérifiez avec votre téléphone.<?php endif; endif; ?></div>

<?php if (!$portrait): ?>
<div class="sheet"><div class="land<?= $nfc ? '' : ' sans' ?>">
  <div class="lg">
    <div class="sh"><img src="<?= e($base) ?>/brand.php?s=<?= e(rawurlencode($shop['id'])) ?>&amp;t=logo&amp;v=<?= (int)($shop['brandAt'] ?? 1) ?>" alt=""><b style="--n:<?= $lnom > 34 ? 7.5 : ($lnom > 18 ? 9.5 : 12) ?>"><?= e($shop['name']) ?></b></div>
    <div class="ti">Votre carte<br>de fidélité,<br><em>dans votre<br>téléphone.</em></div>
    <div class="su">Un point à chaque visite. Gratuit, sans application.</div>
    <?php if ($rw): ?><div class="ca"><svg viewBox="0 0 24 24" fill="none" stroke="#00d64f" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v8h16v-8M2.5 7.5h19V12h-19zM12 7.5V20M12 7.5S10.8 3 8 3a2.2 2.2 0 0 0 0 4.5zM12 7.5S13.2 3 16 3a2.2 2.2 0 0 1 0 4.5z"/></svg><div><div class="p">À <?= (int)$rw[0]['pts'] ?> point<?= (int)$rw[0]['pts'] > 1 ? 's' : '' ?></div><div class="c" style="--n:<?= mb_strlen($rw[0]['t']) > 28 ? 6 : 8 ?>"><?= e($rw[0]['t']) ?></div></div></div><?php endif; ?>
    <div class="et">
      <div><b>1</b>Scannez<?= $nfc ? ' ou approchez le téléphone' : ' le code' ?></div>
      <div><b>2</b>Entrez votre prénom et votre numéro</div>
      <div><b>3</b>Votre carte est prête&nbsp;!</div>
    </div>
    <div class="pi">Sans scanner&nbsp;: <b><?= e($shortUrl) ?></b> &nbsp;·&nbsp; Propulsé par Fidelo</div>
  </div>
  <div class="pan">
    <div><div class="t1">Scannez-moi</div><div class="t2">avec l'appareil photo</div></div>
    <div class="lqr" id="qr"></div>
    <?php if ($nfc): ?><div class="zn"><svg viewBox="0 0 48 48" fill="none" stroke="#000" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="6" width="21" height="36" rx="4.5"/><path d="M13 36.5h5M32 18a9 9 0 0 1 0 12M37 13.5a16 16 0 0 1 0 21M42 9a23 23 0 0 1 0 30"/></svg><div><div class="ou">ou, sans scanner,</div><div class="t1">approchez votre téléphone ici</div></div></div><?php endif; ?>
  </div>
</div></div>
<?php else: ?>
<div class="sheet"><div class="poster">
  <div class="top">◆ Fidelo<i>.</i></div>
  <div class="h1">Votre carte de fidélité</div>
  <div class="shopn"><?= e($shop['name']) ?></div>
  <div class="sub">Cumulez des points à chaque visite. C'est gratuit, sans application.</div>

  <div class="qrbox"><div id="qr"></div></div>
  <div class="cta">📸 Scannez avec votre appareil photo</div>

  <div class="link">📱 Ancien téléphone&nbsp;? Ouvrez votre navigateur et tapez&nbsp;:<br><b><?= e($shortUrl) ?></b></div>

  <div class="steps">
    <div class="st"><div class="n">1</div>Scannez le code (ou tapez le lien)</div>
    <div class="st"><div class="n">2</div>Entrez votre prénom &amp; téléphone</div>
    <div class="st"><div class="n">3</div>Votre carte est prête&nbsp;!</div>
  </div>

  <?php if ($rw): ?><div class="chips"><?php foreach (array_slice($rw, 0, 3) as $r): ?><span><?= (int)$r['pts'] ?> pts · <?= e($r['t']) ?></span><?php endforeach; ?></div><?php endif; ?>

  <div class="foot">Aucune application à installer · Propulsé par Fidelo</div>
</div></div>
<?php endif; ?>

<script src="qrcode.min.js"></script>
<script>
var url=<?= json_encode($joinUrl) ?>;
var q=qrcode(0,'M');q.addData(url);q.make();
document.getElementById('qr').innerHTML=q.createSvgTag({cellSize:4,margin:0,scalable:true});
<?php if ($a5): ?>/* deuxième exemplaire, visible seulement à l'impression */
var f1=document.querySelector('.sheet'),f2=f1.cloneNode(true);f2.classList.add('copie');f2.setAttribute('aria-hidden','true');f2.querySelector('#qr').removeAttribute('id');f1.after(f2);
<?php endif; ?>
</script>
</body></html>
