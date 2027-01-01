/* Fiche commerçant (A4 recto verso) : « Fidelo au comptoir ».
   node fiche.js  →  fiche-commercant.pdf (Playwright + Chromium requis)
   Les libellés entre « » sont ceux de l'application : les relire ici après tout
   changement d'écran. Captures réelles de l'app (commerce et cliente fictifs). */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const ici = (f) => path.join(__dirname, f);
const fidelo = (f) => path.join(__dirname, '../../../fidelo', f);
const b64 = (f) => fs.readFileSync(f).toString('base64');

const AIDE_TEL = '07 45 92 95 20';
const AIDE_MAIL = 'contact@fidelo.site';
const ESPACE = 'https://fidelo.site/index.php';

const ICO = JSON.parse(fs.readFileSync(ici('icones.json'), 'utf8'));
const ico = (n, c = '') => `<svg class="ico ${c}" viewBox="${ICO.vb}"><path d="${ICO.p[n]}"/></svg>`;
const doigt = `<svg class="ico" viewBox="0 0 24 24"><path d="M9 11.24V7.5C9 6.12 10.12 5 11.5 5S14 6.12 14 7.5v3.74c1.21-.81 2-2.18 2-3.74C16 5.01 13.99 3 11.5 3S7 5.01 7 7.5c0 1.56.79 2.93 2 3.74zm9.84 4.63l-4.54-2.26c-.17-.07-.35-.11-.54-.11H13v-6c0-.83-.67-1.5-1.5-1.5S10 6.67 10 7.5v10.74l-3.43-.72c-.08-.01-.15-.03-.24-.03-.31 0-.59.13-.79.33l-.79.8 4.94 4.94c.27.27.65.44 1.06.44h6.79c.75 0 1.33-.55 1.44-1.28l.75-5.27c.01-.07.02-.14.02-.2 0-.62-.38-1.16-.91-1.38z"/></svg>`;
const ondes = `<svg viewBox="0 0 60 40"><g fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round"><rect x="5" y="3" width="19" height="34" rx="4.5"/><path d="M12.5 31h4"/><path d="M32 13q5 7 0 14M39.5 9q8 11 0 22M47 5q11 15 0 30"/></g></svg>`;
const logo = `<img class="logo" src="data:image/svg+xml;base64,${b64(fidelo('logo.svg'))}" alt="">`;

/* Espaces insécables à la française */
const t = (s) => s.replace(/« /g, '«\u00a0').replace(/ »/g, '\u00a0»').replace(/ ([?!:;])/g, '\u00a0$1').replace(/(\d) (point|cadeau|client)/g, '$1\u00a0$2').replace(/([+−]) (\d)/g, '$1\u00a0$2');

/* tap = [x %, y %] : où appuyer */
const tel = (n, tap) => `<div class="tel"><img src="data:image/jpeg;base64,${b64(ici(`captures/${n}.jpg`))}" alt="">${tap ? `<i class="tap" style="left:${tap[0]}%;top:${tap[1]}%">${doigt}</i>` : ''}</div>`;

const geste = (n, titre, texte, qui, a, b) => `<section class="geste">
  <h2><b>${n}</b>${t(titre)}</h2><div class="tx">${t(texte)}</div>
  <p class="qui">${t(qui)}</p><div class="tels">${a}<i class="fl">${ico('arrow-forward')}</i>${b}</div></section>`;

const recto = `<div class="page">
  <header><div class="marque">${logo}Fidelo</div><span class="pastille">À garder près de la caisse</span></header>
  <h1>Fidelo au comptoir, <em>en 4 gestes</em></h1>
  <div class="gestes">
  ${geste(1, 'Un nouveau client', `<p>Il scanne l’affichette, ou en approche son téléphone. Il écrit son prénom et sa carte s’ouvre : rien à installer.</p><p>Scannez ensuite sa carte pour son premier point.</p>`, 'Sur son téléphone', tel('inscription'), tel('carte'))}
  ${geste(2, 'Il passe en caisse : + 1 point', `<p>Touchez « Scanner une carte » et visez le code sur son téléphone. Le point s’ajoute tout seul.</p><p><b>Encore plus vite :</b> tendez votre badge, il en approche son téléphone.</p>`, 'Sur votre téléphone', tel('scan'), tel('plus1'))}
  ${geste(3, 'Il a gagné un cadeau', `<p>Touchez « Récompense débloquée ! », puis « Offrir maintenant ». Ses points sont retirés tout seuls.</p><p class="alerte">${ico('warning-outline')}<span>Sans ce bouton, il garde ses points et peut redemander le même cadeau.</span></p>`, 'Sur votre téléphone', tel('plus1cadeau', [91, 91.5]), tel('recompense', [88, 88]))}
  ${geste(4, 'Retrouver un client', `<p>Dans « Clients », cherchez son nom. Dans sa fiche : « + 1 point », ou « − 1 » en cas d’erreur.</p><p>« Récompense prête » montre tous les cadeaux à donner, même gagnés avec le badge. Touchez « Offrir ».</p>`, 'Sur votre téléphone', tel('clients-prets', [64, 40]), tel('fiche-client', [99, 82.5]))}
  </div>
  <div class="barre"><p>En bas<br>de l’écran</p>
    ${[['home', 'Accueil', 'Vos points du jour'], ['people', 'Clients', 'Chercher, corriger'], ['scan', 'Scanner', 'Ajouter un point'], ['chatbubble-outline', 'Messages', 'Écrire aux clients'], ['options-outline', 'Réglages', 'Cadeaux, badge, aide']].map(([i, a, b]) => `<div class="ong${i === 'scan' ? ' v' : ''}"><i>${ico(i)}</i><span><b>${a}</b>${b}</span></div>`).join('')}
  </div>
  <p class="bas">${t('Sur ordinateur : fidelo.site, avec le même e-mail et le même mot de passe. Pour donner un cadeau, le bouton s’appelle « Remettre ».')}</p>
</div>`;

const depart = (n, i, titre, texte) => `<div class="dep"><i>${ico(i)}</i><h3>${n}. ${t(titre)}</h3><p>${t(texte)}</p></div>`;
const roue = `<i class="roue">${ico('settings-outline')}</i>`;
const regle = (i, texte) => `<li>${ico(i)}<span>${t(texte)}</span></li>`;
const souci = (q, r) => `<div><h4>${t(q)}</h4><p>${t(r)}</p></div>`;

const verso = (qr) => `<div class="page">
  <h1 class="h1b">La première fois</h1>
  <div class="deps">
    ${depart(1, 'log-in-outline', 'Connectez-vous', 'Application « Fidelo » sur Google Play, ou site fidelo.site : c’est le même compte. Pas encore inscrit ? Touchez « Créer mon commerce ».')}
    ${depart(2, 'gift-outline', 'Vos cadeaux', 'Réglages, puis « Récompenses ». Par exemple : 5 points, un café offert. Finissez par « Enregistrer le catalogue ».')}
    ${depart(3, 'storefront-outline', 'Posez l’affichette', 'Près de la caisse, bien en vue. Pour la réimprimer : Réglages, « QR d’inscription », « Imprimer l’affichette ».')}
    ${depart(4, 'people-outline', 'Faites un essai', 'Créez une carte avec le téléphone d’un collègue, puis scannez-la : vous êtes prêt.')}
  </div>
  <section class="badge">
    <div class="bg"><h2>Votre badge<br>+ 1 point</h2><p>${t('Le client approche son téléphone, son point s’ajoute : vous n’avez rien à scanner.')}</p><div class="rond">${logo}<b>Fidelo</b>${ondes}</div></div>
    <ul>
      ${regle('key-outline', '<b>Gardez-le avec vous,</b> comme vos clés. Posé sur le comptoir, tout le monde pourrait s’en servir.')}
      ${regle('logo-apple', '<b>iPhone :</b> écran allumé, le haut du téléphone contre le badge, puis <b>toucher la notification</b>.')}
      ${regle('logo-android', '<b>Android :</b> NFC activé, téléphone déverrouillé, le dos contre le badge.')}
      ${regle('time-outline', '<b>1 point par client et par jour.</b> Pour changer : sur fidelo.site, la roue ' + roue + ' puis « Badge\u00a0NFC ».')}
      ${regle('ban-outline', '<b>Ne le laissez pas</b> contre du métal, un téléphone, un autre badge ou le terminal de paiement.')}
      ${regle('shield-checkmark-outline', '<b>Perdu ou volé ?</b> Sur fidelo.site, la roue ' + roue + ' puis « Badge\u00a0NFC » : choisissez « Badge désactivé ». Et prévenez-nous.')}
    </ul>
  </section>
  <h1 class="h1b">Un souci ?</h1>
  <div class="soucis">
    ${souci('Le badge ne réagit pas', 'Scannez la carte du client : le point est le même.')}
    ${souci('« Votre point du jour est déjà validé »', 'Il a déjà eu son point avec le badge. Un autre achat ? Scannez sa carte.')}
    ${souci('« Déjà scannée »', 'Cette carte vient de recevoir un point. Touchez « Annuler », ou « Ajouter le point » si c’est voulu.')}
    ${souci('Un point en trop', '« Clients », le nom du client, puis « − 1 ».')}
    ${souci('Il a changé de téléphone', '« Clients », son nom, « Sa carte » : il scanne le QR code et retrouve sa carte et ses points.')}
    ${souci('Il n’a pas de smartphone', 'Réglages, « Cartes vierges » : imprimez-lui une carte. Elle s’active au premier scan.')}
    ${souci('Pas d’internet', 'L’application garde le point scanné et l’ajoute au retour du réseau.')}
    ${souci('Et mes employés ?', 'Connectez-vous sur leur téléphone, puis ils ouvrent Fidelo avec votre code à 4 chiffres. Un départ ? Réglages, « Appareils connectés », « Révoquer ».')}
    ${souci('Client supprimé par erreur', 'Réglages, « Corbeille » : vous avez 30 jours pour le récupérer.')}
    ${souci('Mot de passe oublié', 'Touchez « Mot de passe oublié ? » sur l’écran de connexion.')}
  </div>
  <footer><div class="aide"><h2>${t('Besoin d’aide ?')}</h2><p>${ico('logo-whatsapp')}<b>${AIDE_TEL}</b></p><p>${ico('mail-outline')}<b>${AIDE_MAIL}</b></p></div><div class="ouvrir"><p>Scannez pour<br>ouvrir <b>Fidelo</b></p>${qr}</div></footer>
</div>`;

const css = `${[400, 500, 600, 700, 800].map((w) => `@font-face{font-family:O;font-weight:${w};src:url(data:font/woff2;base64,${b64(fidelo(`fonts/outfit-${w}.woff2`))})}`).join('')}
@page{size:210mm 297mm;margin:0}*{box-sizing:border-box;margin:0;padding:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}
body{font-family:O;color:#0b0b0b;font-size:9.4pt;line-height:1.36}i{font-style:normal}
.page{width:210mm;height:297mm;padding:9mm 11mm 0;position:relative;overflow:hidden;break-after:page}
.ico{display:block;fill:currentColor;width:100%;height:100%}.logo{display:block}
header{display:flex;justify-content:space-between;align-items:center}
.marque{display:flex;align-items:center;gap:2mm;font:800 15pt/1 O;letter-spacing:-.03em}.marque .logo{width:8.6mm;height:8.6mm}
.pastille{font:600 9pt/1 O;padding:2.2mm 4mm;border:.35mm solid #0b0b0b;border-radius:9mm}
h1{font:800 25.5pt/1 O;letter-spacing:-.045em;margin:4.6mm 0 4.2mm}h1 em{font-style:normal;color:#00a33f}
.gestes{display:grid;grid-template-columns:1fr 1fr;gap:4.2mm}
.geste{background:#f1f4f0;border-radius:6mm;height:108.6mm;padding:4.4mm 4.6mm 0;position:relative}
.geste h2{display:flex;align-items:center;gap:2.4mm;font:700 13.6pt/1 O;letter-spacing:-.03em}
.geste h2 b{width:7.4mm;height:7.4mm;border-radius:50%;background:#00d64f;display:grid;place-items:center;font:800 11.5pt/1 O;letter-spacing:0}
.tx{margin-top:2mm}.tx p+p{margin-top:1.1mm}
.alerte{display:flex;gap:1.8mm;align-items:center;background:#0b0b0b;color:#fff;border-radius:2.6mm;padding:1.5mm 2.4mm;font-weight:600;font-size:8.9pt;line-height:1.28}.alerte .ico{width:5mm;height:5mm;flex:none;color:#00d64f}
.tels{position:absolute;left:4.6mm;right:4.6mm;bottom:4mm;display:flex;justify-content:center;align-items:center;gap:9mm}
.qui{position:absolute;left:0;right:0;bottom:68.4mm;text-align:center;font:600 8.2pt/1 O;color:#5d665f}
.tel{position:relative;width:33.4mm;height:63.37mm;border:.8mm solid #0b0b0b;border-radius:4.4mm;background:#000}.tel img{display:block;width:100%;height:100%;object-fit:cover;border-radius:3.5mm}
.fl{position:absolute;left:50%;top:50%;width:6.4mm;height:6.4mm;margin:-3.2mm;border-radius:50%;background:#00d64f;padding:1.35mm}
.tap{position:absolute;width:7.4mm;height:7.4mm;margin:-3.7mm;border-radius:50%;background:#fff;border:.45mm solid #0b0b0b;padding:1mm}
.barre{margin-top:4.2mm;height:18mm;border-radius:6mm;background:#0b0b0b;color:#fff;display:flex;align-items:center;padding:0 4mm 0 5mm;gap:3.4mm}.barre>p{font:700 10.4pt/1.12 O;letter-spacing:-.02em;padding-right:.6mm;white-space:nowrap}
.ong{display:flex;align-items:center;gap:1.7mm;flex:1 1 auto}.ong i{width:8.6mm;height:8.6mm;border-radius:50%;background:#262626;padding:1.9mm;flex:none}.ong.v i{background:#00d64f;color:#000}
.ong span{font:400 7.5pt/1.22 O;color:#c9d0ca}.ong b{display:block;font:700 9.2pt/1.1 O;color:#fff}
.bas{margin-top:2.8mm;text-align:center;font-size:8.4pt;color:#4b544d}
.h1b{font-size:22pt;margin:0 0 4mm}
.deps{display:grid;grid-template-columns:repeat(4,1fr);gap:5mm}.dep>i{display:block;width:11mm;height:11mm;border-radius:50%;background:#00d64f;padding:2.5mm}
.dep h3{font:700 11.4pt/1.14 O;letter-spacing:-.025em;margin:2.6mm 0 1.4mm}.dep p{font-size:9pt;line-height:1.36;color:#2c332e}
.badge{margin:6mm 0;background:#00d64f;border-radius:7mm;padding:5.4mm 6.4mm;display:grid;grid-template-columns:50mm 1fr;gap:7mm}
.bg h2{font:800 19pt/1.02 O;letter-spacing:-.04em}.bg p{font:500 9.3pt/1.34 O;margin-top:2.4mm}
.rond{width:31mm;height:31mm;border-radius:50%;background:#0b0b0b;color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;margin:3.6mm auto 0}.rond .logo{width:7mm}.rond b{font:800 9.6pt/1 O;margin:1.1mm 0 1.6mm}.rond svg{width:12mm;color:#00d64f}
.badge ul{list-style:none;display:grid;gap:2mm;align-content:space-between}.badge li{display:flex;align-items:center;gap:3mm;font-size:9.3pt;line-height:1.33}.badge li .ico{width:7.6mm;height:7.6mm;border-radius:50%;background:#0b0b0b;color:#fff;padding:1.6mm;flex:none}.badge li b{font-weight:700}.roue{display:inline-block;width:3.7mm;height:3.7mm;vertical-align:-.7mm}.badge li .roue .ico{width:100%;height:100%;padding:0;background:none;color:#0b0b0b}
.soucis{display:grid;grid-template-columns:1fr 1fr;column-gap:8mm}.soucis>div{border-top:.3mm solid #cfd6d0;padding:2.2mm 0 2.4mm}.soucis h4{font:700 10.2pt/1.2 O;letter-spacing:-.015em}.soucis p{font-size:9.1pt;line-height:1.34;color:#2c332e;margin-top:.6mm}
footer{position:absolute;left:11mm;right:11mm;bottom:9mm;height:28mm;border-radius:7mm;background:#0b0b0b;color:#fff;display:flex;justify-content:space-between;align-items:center;padding:0 4mm 0 7mm}
.aide h2{font:800 15pt/1 O;letter-spacing:-.03em;margin-bottom:2.6mm}.aide p{display:flex;align-items:center;gap:2mm;font-size:10.4pt;line-height:1.5}.aide .ico{width:4.4mm;height:4.4mm;color:#00d64f}.aide b{font-weight:600}
.ouvrir{display:flex;align-items:center;gap:4mm;text-align:right;font:500 9.6pt/1.3 O}.ouvrir svg{width:22mm;height:22mm;background:#fff;border-radius:3mm;padding:1.8mm}`;

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 794, height: 1123 } });
  await p.addScriptTag({ path: fidelo('qrcode.min.js') });
  const qr = await p.evaluate((u) => {
    const q = window.qrcode(0, 'M'); q.addData(u); q.make(); const n = q.getModuleCount(); let d = '';
    for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) if (q.isDark(y, x)) d += `M${x} ${y}h1v1h-1z`;
    return `<svg viewBox="0 0 ${n} ${n}" shape-rendering="crispEdges"><path fill="#000" d="${d}"/></svg>`;
  }, ESPACE);
  await p.setContent(`<!doctype html><html lang="fr"><meta charset="utf-8"><title>Fidelo – fiche commerçant</title><style>${css}</style>${recto}${verso(qr)}</html>`);
  await p.evaluate(() => document.fonts.ready);
  /* Rien ne doit déborder : ni d'un cadre, ni sous les téléphones */
  const pb = await p.evaluate(() => {
    const r = (e) => e.getBoundingClientRect(), out = [];
    document.querySelectorAll('.geste').forEach((g, i) => { const e = r(g.querySelector('.qui')).top - r(g.querySelector('.tx')).bottom; if (e < 6) out.push(`geste ${i + 1} : texte trop long (${e.toFixed(0)} px)`); });
    const f = r(document.querySelector('footer')).top - r(document.querySelector('.soucis')).bottom; if (f < 6) out.push(`verso trop long (${f.toFixed(0)} px)`);
    const a = r(document.querySelector('.page')).bottom - r(document.querySelector('.bas')).bottom; if (a < 18) out.push(`recto trop long (${a.toFixed(0)} px)`);
    document.querySelectorAll('.page *').forEach((e) => { if (!e.matches('.tel') && e.scrollWidth > e.clientWidth + 1 && e.clientWidth && getComputedStyle(e).display !== 'inline') out.push('déborde : ' + (e.className || e.tagName)); });
    return { out, marges: [f, a].map((x) => Math.round(x)) };
  });
  console.log(pb.out.length ? 'À CORRIGER\n' + pb.out.join('\n') : 'mise en page OK', pb.marges);
  await p.pdf({ path: ici('fiche-commercant.pdf'), preferCSSPageSize: true, printBackground: true });
  await b.close();
})().catch((e) => { console.error(e); process.exit(1); });
