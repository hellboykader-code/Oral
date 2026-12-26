<?php
/* Fidelo — carte physique imprimable d'un client (format carte bancaire).
   Le QR encode FIDELO:<card> : le commerçant la SCANNE pour créditer un point.
   Utile pour les clients sans smartphone / vieux téléphone. */
require __DIR__ . '/lib.php';
$card = preg_replace('/[^A-Za-z0-9_-]/', '', $_GET['c'] ?? '');
$db = db_load();
$found = client_by_card($db, $card);
if (!$found) { http_response_code(404); exit('Carte introuvable.'); }
$base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
$shop = $found['shop']; $client = $found['client'];
$rw = $shop['rewards'] ?? []; usort($rw, fn($a,$b)=>$a['pts']-$b['pts']);
?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="<?= e($base) ?>/logo.svg"><link rel="apple-touch-icon" href="<?= e($base) ?>/apple-touch-icon.png">
<title>Carte — <?= e($client['name']) ?></title>
<style>@font-face{font-family:'Outfit';src:url(fonts/outfit-400.woff2) format('woff2');font-weight:400}@font-face{font-family:'Outfit';src:url(fonts/outfit-500.woff2) format('woff2');font-weight:500}@font-face{font-family:'Outfit';src:url(fonts/outfit-600.woff2) format('woff2');font-weight:600}@font-face{font-family:'Outfit';src:url(fonts/outfit-700.woff2) format('woff2');font-weight:700}@font-face{font-family:'Outfit';src:url(fonts/outfit-800.woff2) format('woff2');font-weight:800}</style>
<script src="qrcode.min.js"></script>
<style>
*{box-sizing:border-box}body{margin:0;font-family:"Outfit",system-ui,sans-serif;background:#e8e6e0;color:#0b0b0b}
.bar{max-width:560px;margin:0 auto;padding:16px 20px;display:flex;gap:10px;align-items:center}
.bar .t{font-family:"Outfit",sans-serif;font-weight:700;font-size:18px}.bar .t i{color:#00b843;font-style:normal}
.btn{margin-left:auto;padding:11px 18px;border-radius:11px;background:#00b843;color:#fff;font-weight:600;border:0;cursor:pointer;font-size:14px}
.stage{max-width:560px;margin:0 auto 40px;padding:0 20px}
.tip{font-size:13px;color:#5a675f;margin-bottom:14px;text-align:center}
/* carte 85.6 x 54 mm */
.card{width:85.6mm;height:54mm;margin:0 auto;border-radius:5mm;overflow:hidden;position:relative;color:#eef7f2;
  background:linear-gradient(150deg,#0b0b0b,#00a33b 90%,#1b1b1b 130%);box-shadow:0 12px 30px -12px rgba(0,0,0,.4);padding:5mm}
.card::before{content:"";position:absolute;inset:0;background:radial-gradient(120% 80% at 88% -10%,rgba(217,169,78,.3),transparent 55%)}
.card>*{position:relative;z-index:2}
.chd{display:flex;justify-content:space-between;align-items:flex-start}
.brand{font-family:"Outfit",sans-serif;font-weight:700;font-size:5mm}.brand i{color:#00d64f;font-style:normal}
.shop{font-size:3mm;color:rgba(238,247,242,.7);margin-top:.5mm}
.qr{position:absolute;top:5mm;right:5mm;background:#fff;padding:1.5mm;border-radius:2mm}
.qr img{display:block;width:18mm;height:18mm;image-rendering:pixelated}
.who{position:absolute;bottom:5mm;left:5mm}
.who .lb{font-size:2.4mm;letter-spacing:.1em;text-transform:uppercase;color:rgba(238,247,242,.6)}
.who .nm{font-family:"Outfit",sans-serif;font-weight:600;font-size:5.5mm;color:#fff}
.who .id{font-size:2.6mm;color:rgba(238,247,242,.55);font-family:monospace;margin-top:.5mm}
.back{margin-top:16px;font-size:12px;color:#5a675f;text-align:center}
@media print{body{background:#fff}.bar,.tip,.back{display:none}.stage{padding:0}.card{box-shadow:none;margin:10mm auto}}
.flogo{width:1.35em;height:1.35em;display:inline-block;vertical-align:-.32em;margin-right:.32em}
</style></head><body>
<div class="bar"><span class="t"><svg class="flogo" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="15" fill="#00d64f"/><path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000"/><circle cx="22" cy="16.8" r="2.1" fill="#fff"/></svg>Fidelo</span><button class="btn" onclick="window.print()">🖨️ Imprimer la carte</button></div>
<div class="stage">
  <div class="tip">Imprimez, découpez (format carte bancaire), remettez au client. Le commerçant scanne ce QR pour créditer les points.</div>
  <div class="card">
    <div class="chd"><div><div class="brand">Fidelo<i>.</i></div><div class="shop"><?= e($shop['name']) ?> · Fidélité</div></div></div>
    <div class="qr"><div id="qr"></div></div>
    <div class="who"><div class="lb">Membre</div><div class="nm"><?= e($client['name']) ?></div><div class="id"><?= e($card) ?></div></div>
  </div>
  <div class="back">💡 Astuce : collez une étiquette NFC (NTAG213) au dos, programmée avec le lien de la carte, pour un « tap » sans scan.</div>
</div>
<script>
const q=qrcode(0,'M');q.addData('FIDELO:'+<?= json_encode($card) ?>);q.make();
document.getElementById('qr').innerHTML=q.createImgTag(4,0).replace('<img','<img alt="Code"');
</script>
</body></html>
