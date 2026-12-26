const { chromium } = require('playwright');
const fs = require('fs'), path = require('path'), { execFileSync } = require('child_process');
const F = path.join(__dirname, '../fidelo'), OUT = F + '/ig', W = require('os').tmpdir();
const font = w => `@font-face{font-family:Outfit;font-weight:${w};src:url(data:font/woff2;base64,${fs.readFileSync(`${F}/fonts/outfit-${w}.woff2`).toString('base64')})}`;
const logo = s => fs.readFileSync(F + '/logo.svg', 'utf8').replace('width="64" height="64"', `width="${s}" height="${s}"`);
const CSS = [400,500,600,700,800].map(font).join('') + `
*{margin:0;padding:0;box-sizing:border-box}
body{background:#000;color:#fff;font-family:Outfit,'Noto Color Emoji',sans-serif;overflow:hidden}
.p{width:1080px;height:1350px;padding:80px;display:flex;flex-direction:column;position:relative;
 background:radial-gradient(900px 700px at 85% 8%,rgba(0,214,79,.20),transparent 60%),#000}
.br{display:flex;align-items:center;gap:18px;font-size:40px;font-weight:700}
h1{font-size:104px;line-height:1.02;font-weight:800;letter-spacing:-2px;margin-top:70px}
h1 em{font-style:normal;color:#00d64f}
.s{font-size:42px;line-height:1.35;color:#b9b9b9;margin-top:34px}
.v{flex:1;display:flex;flex-direction:column;justify-content:center;gap:28px}
.ft{display:flex;justify-content:space-between;align-items:center;font-size:34px;color:#8b8b8b}
.ft b{background:#00d64f;color:#000;border-radius:99px;padding:20px 40px;font-weight:700}
.card{background:linear-gradient(160deg,#00d64f,#00a83e);color:#000;border-radius:48px;padding:52px}
.card .t{font-size:40px;font-weight:700;display:flex;justify-content:space-between}
.g{display:grid;grid-template-columns:repeat(5,1fr);gap:24px;margin-top:40px}
.d{aspect-ratio:1;border-radius:50%;border:5px solid rgba(0,0,0,.35);display:flex;align-items:center;justify-content:center;font-size:56px}
.d.on{background:#000;border-color:#000;color:#00d64f;font-weight:800}
.row{background:#1b1b1b;border-radius:36px;padding:36px 40px;display:flex;gap:30px;align-items:center;font-size:40px;line-height:1.3}
.row i{font-style:normal;font-size:56px;width:92px;height:92px;border-radius:50%;background:#000;display:flex;align-items:center;justify-content:center;flex:none}
.row small{display:block;color:#8b8b8b;font-size:30px}
.big{font-size:330px;font-weight:800;color:#00d64f;line-height:.9;letter-spacing:-10px}
.two{display:grid;grid-template-columns:1fr 1fr;gap:28px}
.tile{background:#1b1b1b;border-radius:36px;padding:44px}
.tile b{display:block;font-size:96px;font-weight:800;color:#00d64f}
.tile span{font-size:32px;color:#b9b9b9}`;
const card = (n, lab, gift='☕') => `<div class="card"><div class="t"><span>${lab}</span><span>${n}/10</span></div><div class="g">${
  Array.from({length:10},(_, i)=>`<div class="d${i<n?' on':''}">${i<n?'✓':(i===9?gift:'')}</div>`).join('')}</div></div>`;
const row = (ic, t, s='') => `<div class="row"><i>${ic}</i><div>${t}${s?`<small>${s}</small>`:''}</div></div>`;
const posts = [
 ['p01','La carte de fidélité,<br><em>sans carton.</em>','',card(6,'Votre commerce'),
  "La carte de fidélité de votre commerce, directement sur le téléphone de vos clients. 📱\n\nCréez la vôtre : fidelo.site"],
 ['p02','Zéro appli<br><em>à télécharger.</em>','',row('1','Le client scanne le QR code','au comptoir')+row('2','Il écrit son prénom','et son numéro')+row('3','Sa carte est prête','sur son téléphone'),
  "Personne n'a envie d'installer une appli de plus. Avec Fidelo, un QR code suffit. ✅\n\nfidelo.site"],
 ['p03','10 passages,<br><em>1 café offert.</em>','Vous choisissez la récompense.',card(7,'Votre café'),
  "Café, viennoiserie, coupe, dessert… c'est vous qui choisissez le cadeau. 🎁\n\nfidelo.site"],
 ['p04','Il vous reste<br><em>des croissants ?</em>','Prévenez vos clients en un message.',row('🔔','« Il me reste 12 croissants : −50 % jusqu\'à 19 h »','Votre commerce · à l\'instant'),
  "Moins de gaspillage, plus de passages : envoyez une notification aux clients qui l'ont acceptée. 🥐\n\nfidelo.site"],
 ['p05','Un client<br><em>ne revient plus ?</em>','Fidelo le relance pour vous.',row('💚','« Vous nous manquez ! Un point offert à votre prochaine visite. »','Relance automatique')+row('📅','Après 30 jours sans visite','réglable : 21, 30, 45 ou 60 jours'),
  "La relance des clients absents se fait toute seule, avec un petit cadeau si vous le souhaitez. 💚\n\nfidelo.site"],
 ['p06','Premier mois<br><em>offert.</em>','Jusqu’à 20 clients. Ensuite : 29&nbsp;€ par mois ou 250&nbsp;€ par an.','<div class="big">0 €</div><div class="s">Kit comptoir NFC : 19 €, une seule fois.</div>',
  "Testez Fidelo avec vos premiers clients : le premier mois est offert, jusqu’à 20 clients. Ensuite, 29 € par mois ou 250 € par an. Kit comptoir NFC à 19 €, une seule fois.\n\nfidelo.site"],
 ['p07','Le kit<br><em>comptoir NFC.</em>','Le téléphone s\'approche, c\'est fait.',row('📲','1 carte de comptoir NFC + QR','le nouveau client crée sa carte')+row('🏷️','1 badge NFC « Point »','vous ajoutez un point en un geste')+row('📦','19 €, une seule fois','livraison offerte'),
  "Une carte sur le comptoir, un badge dans votre main : vos clients cumulent leurs points en un geste. 📲\n\nfidelo.site"],
 ['p08','Leur carte,<br><em>jamais oubliée.</em>','Dans Google Wallet ou sur l\'écran d\'accueil.',card(8,'Votre boulangerie','🥐'),
  "« J'ai oublié ma carte » : c'est fini. Le téléphone, lui, on ne l'oublie pas. 😉\n\nfidelo.site"],
 ['p09','Votre bilan,<br><em>chaque mois.</em>','Reçu par e-mail, sans rien calculer.','<div class="two"><div class="tile"><b>✓</b><span>Passages</span></div><div class="tile"><b>＋</b><span>Nouveaux clients</span></div><div class="tile"><b>🎁</b><span>Cadeaux offerts</span></div><div class="tile"><b>↩</b><span>Clients revenus</span></div></div>',
  "Passages, nouveaux clients, cadeaux, clients revenus : votre bilan arrive par e-mail chaque mois. 📊\n\nfidelo.site"],
 ['p10','Joyeux<br><em>anniversaire !</em>','Le cadeau part tout seul.',row('🎂','« Joyeux anniversaire ! Un point offert. »','Votre commerce')+row('✨','Automatique','une fois par an, vous n\'y pensez plus'),
  "Une petite attention le jour J, et vos clients s'en souviennent. 🎂\n\nfidelo.site"],
 ['p11','Un ami amené,<br><em>un point gagné.</em>','Le parrainage récompense les deux.',row('🤝','Un client partage son invitation','depuis sa carte')+row('👋','Son ami fait sa première visite','')+row('➕','Un point chacun','réglable de 0 à 3'),
  "Le bouche-à-oreille, en mieux : parrain et filleul gagnent un point. 🤝\n\nfidelo.site"],
 ['p12','Votre menu,<br><em>sur leur carte.</em>','Photos ou carte écrite, au choix.',row('📖','Voir le menu','directement depuis la carte de fidélité')+row('✏️','Vous le modifiez quand vous voulez','sans rien réimprimer'),
  "Ajoutez votre menu à la carte de fidélité : vos clients l'ont toujours sous la main. 📖\n\nfidelo.site"],
 ['p13','Plus d\'avis<br><em>sur Google.</em>','Un bouton, au bon moment.',row('⭐','« Vous avez aimé ? Laissez un avis »','proposé après un passage')+row('🤝','Sans contrepartie','un avis sincère, jamais acheté'),
  "Après un passage, la carte propose à votre client de laisser un avis Google, simplement. ⭐\n\nfidelo.site"],
 ['p14','Café, resto,<br><em>salon, boutique.</em>','Une carte à vos couleurs.',row('☕','Café et boulangerie')+row('🍽️','Restaurant')+row('💈','Salon et boutique'),
  "Quel que soit votre commerce, vos habitués méritent d'être récompensés. 💚\n\nfidelo.site"],
];
const TAGS = "\n\n#fidelite #cartedefidelite #commercants #commercedeproximite #boulangerie #cafe #restaurant #coiffeur #petitcommerce #fidelo";
const foot = `<div class="ft"><span>fidelo.site</span><b>Créez votre carte</b></div>`;
const page = (body, css='') => `<!doctype html><meta charset="utf-8"><style>${CSS}${css}</style>${body}`;

const reelCss = `.p{height:1920px;padding:110px 80px 260px;justify-content:center;gap:60px}
.sc{position:absolute;inset:0;padding:260px 80px 320px;display:flex;flex-direction:column;justify-content:center;gap:56px;opacity:0}
h1{margin:0;font-size:120px}.s{margin:0;font-size:50px}.br{position:absolute;left:80px;top:110px}`;
const reels = [
 ['r01', [
   `<h1>Encore des cartes<br><em>en carton ?</em></h1><div class="s">Perdues, oubliées, jamais tamponnées…</div>`,
   `<h1>Passez au<br><em>téléphone.</em></h1>${card(0,'Votre commerce')}<div class="s">Un passage, un point.</div>`,
   `<h1>10e passage :<br><em>cadeau ! 🎉</em></h1>${card(10,'Votre commerce')}`,
   `<div style="align-self:center">${logo(300)}</div><h1 style="text-align:center">Premier mois<br><em>offert.</em></h1><div class="s" style="text-align:center">Jusqu’à 20 clients · sans appli · kit comptoir 19 €<br><br>fidelo.site</div>`],
  "Votre carte de fidélité sur le téléphone de vos clients, sans appli. 📱\n\nfidelo.site"],
 ['r02', [
   `<h1>Fin de journée,<br><em>des invendus ?</em></h1><div style="font-size:300px;text-align:center">🥐🥖</div>`,
   `<h1>Envoyez<br><em>un message.</em></h1>${row('✍️','Il me reste 12 croissants : −50 % jusqu\'à 19 h')}`,
   `<h1>Vos clients<br><em>le reçoivent.</em></h1>${row('🔔','« Il me reste 12 croissants : −50 % jusqu\'à 19 h »','Votre commerce · à l\'instant')}<div class="s">Notification aux clients qui l'ont acceptée.</div>`,
   `<div style="align-self:center">${logo(300)}</div><h1 style="text-align:center">La fidélité<br><em>qui fait revenir.</em></h1><div class="s" style="text-align:center">fidelo.site</div>`],
  "Des invendus ? Prévenez vos clients fidèles en quelques secondes. 🔔\n\nfidelo.site"],
];

(async () => {
  const b = await chromium.launch(), file = [];
  const SEUL = (process.env.SEUL || '').split(',').filter(Boolean);   // SEUL=p06,r01 : ne redessine que ceux-là
  const voulu = id => !SEUL.length || SEUL.includes(id);
  const p = await b.newPage({ viewport: { width: 1080, height: 1350 } });
  for (const [id, h, s, v, legende] of posts) {
    if (!voulu(id)) { file.push({ id, type: 'image', fichier: `${id}.jpg`, legende: legende + TAGS }); continue; }
    await p.setContent(page(`<div class="p"><div class="br">${logo(70)}Fidelo</div><h1>${h}</h1>${s?`<div class="s">${s}</div>`:''}<div class="v">${v}</div>${foot}</div>`));
    await p.evaluate(() => document.fonts.ready);
    const over = await p.evaluate(() => document.querySelector('.p').scrollHeight);
    if (over > 1350) console.log('DÉBORDE', id, over);
    await p.screenshot({ path: `${OUT}/${id}.jpg`, type: 'jpeg', quality: 90 });
    file.push({ id, type: 'image', fichier: `${id}.jpg`, legende: legende + TAGS });
  }
  await p.setViewportSize({ width: 1080, height: 1920 });
  for (const [id, scenes, legende] of reels) {
    if (!voulu(id)) { file.push({ id, type: 'reel', fichier: `${id}.mp4`, legende: legende + TAGS }); continue; }
    const dir = `${W}/${id}`; fs.rmSync(dir, { recursive: true, force: true }); fs.mkdirSync(dir);
    await p.setContent(page(`<div class="p"><div class="br">${logo(70)}Fidelo</div>${scenes.map(s=>`<div class="sc">${s}</div>`).join('')}</div>`, reelCss));
    await p.evaluate(() => document.fonts.ready);
    const FPS = 30, D = 3, N = scenes.length * D * FPS;
    for (let f = 0; f < N; f++) {
      await p.evaluate(({ t, D, n }) => {
        const k = Math.min(n - 1, Math.floor(t / D)), u = t - k * D, ease = x => 1 - Math.pow(1 - Math.max(0, Math.min(1, x)), 3);
        document.querySelectorAll('.sc').forEach((sc, i) => {
          sc.style.opacity = i === k ? (k === n - 1 ? ease(u / .4) : Math.min(ease(u / .4), ease((D - u) / .25))) : 0;
          if (i !== k) return;
          [...sc.children].forEach((c, j) => { const e = ease((u - j * .18) / .55); c.style.transform = `translateY(${(1 - e) * 70}px)`; c.style.opacity = e; });
          if (k === 1) sc.querySelectorAll('.d').forEach((d, j) => {   // tampons qui se remplissent
            if (!sc.querySelector('.d.on') || sc.dataset.anim) { sc.dataset.anim = 1; const on = u > .7 + j * .2 && j < 7; d.classList.toggle('on', on); d.textContent = on ? '✓' : (j === 9 ? '☕' : ''); }
            const t2 = sc.querySelector('.card .t span:last-child'); if (sc.dataset.anim && t2) t2.textContent = sc.querySelectorAll('.d.on').length + '/10';
          });
        });
      }, { t: f / FPS, D, n: scenes.length });
      await p.screenshot({ path: `${dir}/f${String(f).padStart(4, '0')}.jpg`, type: 'jpeg', quality: 92 });
    }
    execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-framerate', String(FPS), '-i', `${dir}/f%04d.jpg`, '-f', 'lavfi', '-i', 'anullsrc=r=44100:cl=stereo',
      '-shortest', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-crf', '24', '-c:a', 'aac', '-b:a', '96k', '-movflags', '+faststart', `${OUT}/${id}.mp4`]);
    file.push({ id, type: 'reel', fichier: `${id}.mp4`, legende: legende + TAGS });
    fs.rmSync(dir, { recursive: true, force: true });
  }
  fs.writeFileSync(`${OUT}/file.json`, JSON.stringify(file, null, 1) + '\n');
  await b.close();
})();
