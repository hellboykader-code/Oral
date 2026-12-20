<?php
/* Fidelo — planche de cartes VIERGES pré-imprimées (format carte bancaire).
   Chaque QR encode FIDELO:<card> comme une carte normale : le commerçant
   scanne cette carte plus tard (côté client absent) pour l'activer avec
   le nom du client (voir blank_activate dans api.php). Pas de nom dessus :
   c'est justement le principe — on les imprime À L'AVANCE, en stock. */
require __DIR__ . '/lib.php';
$ids = array_filter(array_map('trim', explode(',', $_GET['ids'] ?? '')));
$ids = array_slice($ids, 0, 200);
$db = db_load();

$shop = null; $cards = [];
foreach ($ids as $token) {
  $token = preg_replace('/[^A-Za-z0-9_-]/', '', $token);
  if ($token === '') continue;
  $found = client_by_card($db, $token);
  if (!$found || empty($found['client']['blank'])) continue;   // déjà activée ou inconnue : on l'ignore
  if ($shop === null) $shop = $found['shop'];
  elseif ($found['shop']['id'] !== $shop['id']) continue;      // sécurité : un seul commerce par planche
  $cards[] = $token;
}
if (!$shop || !$cards) { http_response_code(404); exit('Aucune carte vierge à afficher (déjà activées, ou lien invalide).'); }
?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" href="favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="logo.svg"><link rel="apple-touch-icon" href="apple-touch-icon.png">
<title>Cartes vierges — <?= e($shop['name']) ?></title>
<style>@font-face{font-family:'Outfit';src:url(fonts/outfit-400.ttf) format('truetype');font-weight:400}@font-face{font-family:'Outfit';src:url(fonts/outfit-500.ttf) format('truetype');font-weight:500}@font-face{font-family:'Outfit';src:url(fonts/outfit-600.ttf) format('truetype');font-weight:600}@font-face{font-family:'Outfit';src:url(fonts/outfit-700.ttf) format('truetype');font-weight:700}@font-face{font-family:'Outfit';src:url(fonts/outfit-800.ttf) format('truetype');font-weight:800}</style>
<script src="qrcode.min.js"></script>
<style>
*{box-sizing:border-box}body{margin:0;font-family:"Outfit",system-ui,sans-serif;background:#e8e6e0;color:#0b0b0b}
.bar{max-width:900px;margin:0 auto;padding:16px 20px;display:flex;gap:10px;align-items:center}
.bar .t{font-family:"Outfit",sans-serif;font-weight:700;font-size:18px}.bar .t i{color:#00b843;font-style:normal}
.btn{margin-left:auto;padding:11px 18px;border-radius:11px;background:#00b843;color:#fff;font-weight:600;border:0;cursor:pointer;font-size:14px}
.stage{max-width:900px;margin:0 auto 40px;padding:0 20px}
.tip{font-size:13px;color:#5a675f;margin-bottom:18px;text-align:center}
.grid{display:grid;grid-template-columns:repeat(2,85.6mm);gap:8mm;justify-content:center}
/* carte 85.6 x 54 mm, identique au format des cartes clients imprimées */
.card{width:85.6mm;height:54mm;border-radius:5mm;overflow:hidden;position:relative;color:#eef7f2;
  background:linear-gradient(150deg,#0b0b0b,#00a33b 90%,#1b1b1b 130%);box-shadow:0 12px 30px -12px rgba(0,0,0,.4);padding:5mm;
  break-inside:avoid;page-break-inside:avoid}
.card::before{content:"";position:absolute;inset:0;background:radial-gradient(120% 80% at 88% -10%,rgba(217,169,78,.3),transparent 55%)}
.card>*{position:relative;z-index:2}
.chd{display:flex;justify-content:space-between;align-items:flex-start}
.brand{font-family:"Outfit",sans-serif;font-weight:700;font-size:5mm}.brand i{color:#00d64f;font-style:normal}
.shop{font-size:3mm;color:rgba(238,247,242,.7);margin-top:.5mm}
.qr{position:absolute;top:5mm;right:5mm;background:#fff;padding:1.5mm;border-radius:2mm}
.qr img{display:block;width:18mm;height:18mm;image-rendering:pixelated}
.who{position:absolute;bottom:5mm;left:5mm}
.who .lb{font-size:2.4mm;letter-spacing:.1em;text-transform:uppercase;color:rgba(238,247,242,.6)}
.who .nm{font-family:"Outfit",sans-serif;font-weight:600;font-size:4.6mm;color:rgba(255,255,255,.85);font-style:italic}
.who .id{font-size:2.6mm;color:rgba(238,247,242,.55);font-family:monospace;margin-top:.5mm}
.back{margin-top:18px;font-size:12px;color:#5a675f;text-align:center}
@media print{body{background:#fff}.bar,.tip,.back{display:none}.stage{padding:0}.grid{gap:6mm}.card{box-shadow:none}}
.flogo{width:1.35em;height:1.35em;display:inline-block;vertical-align:-.32em;margin-right:.32em}
</style></head><body>
<div class="bar"><span class="t"><svg class="flogo" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="15" fill="#00d64f"/><path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000"/><circle cx="22" cy="16.8" r="2.1" fill="#fff"/></svg>Fidelo</span><button class="btn" onclick="window.print()">🖨️ Imprimer <?= count($cards) ?> carte<?= count($cards)>1?'s':'' ?></button></div>
<div class="stage">
  <div class="tip">Imprimez, découpez (format carte bancaire), gardez en stock au comptoir. Quand vous remettez une carte à un client, scannez-la dans l'app pour l'activer avec son nom.</div>
  <div class="grid">
    <?php foreach ($cards as $i => $token): ?>
    <div class="card">
      <div class="chd"><div><div class="brand">Fidelo<i>.</i></div><div class="shop"><?= e($shop['name']) ?> · Fidélité</div></div></div>
      <div class="qr"><div id="qr<?= $i ?>"></div></div>
      <div class="who"><div class="lb">Carte disponible</div><div class="nm">Non attribuée</div><div class="id"><?= e($token) ?></div></div>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="back">💡 Astuce : collez une étiquette NFC (NTAG213) au dos de chaque carte, programmée avec son lien (<span class="mono">carte.php?c=<?= e($cards[0]) ?></span>), pour un « tap » sans scan.</div>
</div>
<script>
const tokens = <?= json_encode($cards) ?>;
tokens.forEach((t,i)=>{
  const q=qrcode(0,'M');q.addData('FIDELO:'+t);q.make();
  document.getElementById('qr'+i).innerHTML=q.createImgTag(4,0).replace('<img','<img alt="Code"');
});
</script>
</body></html>
