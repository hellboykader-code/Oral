<?php require __DIR__ . '/lib.php'; require __DIR__ . '/lieu.php'; fidelo_session(); $CSRF = csrf_token(); $BASE = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/'); ?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<link rel="icon" href="<?= e($BASE) ?>/favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="<?= e($BASE) ?>/logo.svg"><link rel="apple-touch-icon" href="<?= e($BASE) ?>/apple-touch-icon.png">
<title>Fidelo — Espace commerçant</title>
<meta name="theme-color" content="#000000">
<link rel="manifest" href="<?= e($BASE) ?>/manifest.php">
<link rel="preload" href="fonts/outfit-800.woff2" as="font" type="font/woff2" crossorigin>
<script src="jsqr.min.js"></script>
<script src="qrcode.min.js"></script>
<style>
:root{--em:#00d64f;--em-d:#00b843;--em-l:#3dff7f;--or:#00d64f;--or-l:#7dffaa;--or-d:#00b843;
--iv:#000000;--me:#111111;--me-d:#2a2a2a;--card:#fff;--line:#2a2a2a;--text:#1c2a25;--muted:#5a675f;--faint:#8a958e;
--deep:#000000;--deep2:#111111;--good:#00d64f;--warn:#ffb020;--bad:#ff5a4f;--grid:#E2F2F4;
--disp:"Outfit",system-ui,sans-serif;--body:"Outfit",system-ui,sans-serif;--mono:"Outfit",monospace;}
@media(prefers-color-scheme:dark){:root{--em:#3dff7f;--em-d:#00b843;--em-l:#7dffaa;--or:#00d64f;--or-l:#f2d78f;--or-d:#c99f45;
--iv:#000000;--me:#0b0b0b;--me-d:#183B45;--card:#0E323C;--line:#1C4650;--text:#e6efea;--muted:#9fc4cc;--faint:#728178;--grid:#20342b;}}
*{box-sizing:border-box}body{margin:0;background:var(--iv);color:var(--text);font-family:var(--body);-webkit-font-smoothing:antialiased;overscroll-behavior:none}
h1,h2,h3,h4{font-family:var(--disp);font-weight:600;letter-spacing:-.02em;margin:0;line-height:1.12}
button{font-family:inherit;cursor:pointer;border:0;background:none;color:inherit}input{font-family:inherit}
[hidden]{display:none!important}.mono{font-family:var(--mono);font-variant-numeric:tabular-nums}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:13px 20px;border-radius:12px;font-weight:600;font-size:15px;transition:transform .12s,background .2s,border-color .2s}
.btn:active{transform:translateY(1px)}.btn-p{background:var(--em);color:#fff}.btn-p:hover{background:var(--em-d)}
.btn-g{background:var(--card);border:1.5px solid var(--line);color:var(--text)}.btn-gold{background:var(--or);color:#000000}
.field{width:100%;padding:13px;border-radius:12px;border:1.5px solid var(--line);background:var(--card);color:var(--text);font-size:15px}
.field:focus{outline:none;border-color:var(--em)}

/* ===== LOCK ===== */
#lock{position:fixed;inset:0;z-index:50;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:26px;text-align:center;
background:radial-gradient(70% 45% at 78% 8%,rgba(0,214,79,.18),transparent 60%),radial-gradient(60% 40% at 15% 100%,rgba(0,214,79,.14),transparent 62%),linear-gradient(168deg,#000000,#0b0b0b 55%,#000000);color:#eef7f2}
#lock .brand{position:absolute;top:22px;left:24px;font-family:var(--disp);font-weight:700;font-size:19px;color:#fff}#lock .brand i{color:var(--or);font-style:normal}
.lshop{display:flex;align-items:center;gap:10px;margin-bottom:26px}.lshop .ic{width:40px;height:40px;border-radius:12px;background:var(--em);color:#000000;display:grid;place-items:center;font-family:var(--disp);font-weight:700}.lshop .ic:has(svg){background:none}
.lshop .nm{font-family:var(--disp);font-weight:600;font-size:16px;color:#fff}.lshop .sb{font-size:11px;color:rgba(238,247,242,.5);font-family:var(--mono);text-align:left}
.lview{display:none;flex-direction:column;align-items:center;width:100%;max-width:340px}.lview.on{display:flex}
.scanner{position:relative;width:150px;height:150px;display:grid;place-items:center;margin-bottom:22px}
.ring{position:absolute;inset:0;border-radius:50%;border:2px solid rgba(255,255,255,.13)}.ring.r2{inset:14px;border-color:rgba(0,214,79,.28)}.ring.r3{inset:28px;border-color:rgba(0,214,79,.15)}
.fico{width:66px;height:66px;color:var(--em-l);z-index:2}
.corner{position:absolute;width:30px;height:30px;border:3px solid var(--em-l);z-index:2}
.corner.tl{top:8px;left:8px;border-right:0;border-bottom:0;border-radius:11px 0 0 0}.corner.tr{top:8px;right:8px;border-left:0;border-bottom:0;border-radius:0 11px 0 0}
.corner.bl{bottom:8px;left:8px;border-right:0;border-top:0;border-radius:0 0 0 11px}.corner.br{bottom:8px;right:8px;border-left:0;border-top:0;border-radius:0 0 11px 0}
.scanbar{position:absolute;left:14px;right:14px;height:2px;background:var(--or);box-shadow:0 0 12px var(--or);z-index:3;opacity:0}
.scanner.scan .scanbar{opacity:1;animation:sweep 1.4s ease-in-out}.scanner.scan .ring{animation:pulse 1.1s ease-in-out infinite}
@keyframes sweep{0%{top:16px}50%{top:130px}100%{top:16px}}@keyframes pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.04)}}
.scanner.ok{animation:okpop .4s cubic-bezier(.2,1.4,.4,1)}@keyframes okpop{0%{transform:scale(.9)}60%{transform:scale(1.06)}100%{transform:scale(1)}}
.lview h2{font-size:22px;color:#fff}.lview .hint{color:rgba(238,247,242,.66);font-size:14px;margin-top:8px}
.big-btn{margin-top:24px;width:100%;max-width:290px;padding:15px;border-radius:14px;background:var(--em);color:#000000;font-weight:700;font-size:15px}
.link{margin-top:15px;color:rgba(238,247,242,.7);font-size:13.5px;font-weight:600;text-decoration:underline;text-underline-offset:3px}
.dots{display:flex;gap:15px;margin:6px 0 24px}.dots i{width:14px;height:14px;border-radius:50%;border:2px solid rgba(255,255,255,.2)}
.dots i.f{background:var(--em-l);border-color:var(--em-l)}.dots.err i{border-color:var(--bad)}.dots.err{animation:shake .4s}
@keyframes shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-8px)}75%{transform:translateX(8px)}}
.pad{display:grid;grid-template-columns:repeat(3,1fr);gap:13px;width:100%;max-width:280px}
.key{aspect-ratio:1;border-radius:50%;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);font-family:var(--disp);font-size:25px;font-weight:600;color:#fff;display:grid;place-items:center;-webkit-tap-highlight-color:transparent}
.key:active{transform:scale(.94);background:var(--em);color:#000000}.key.fn{background:transparent;border:0}.key.fn svg{width:23px;height:23px;color:rgba(238,247,242,.75)}
.lform{width:100%;max-width:300px;text-align:left}.lform label{display:block;font-size:12.5px;font-weight:600;color:rgba(238,247,242,.7);margin:12px 0 6px}
.lform .field{background:rgba(255,255,255,.06);border-color:rgba(255,255,255,.14);color:#fff}
.attempts{margin-top:14px;font-size:12.5px;color:#e88068;min-height:16px}

/* ===== APP ===== */
#app{display:none;flex-direction:column;min-height:100vh;padding-bottom:78px}
#app.on{display:flex}
.ahead{padding:calc(16px + env(safe-area-inset-top)) 16px 14px;background:linear-gradient(160deg,var(--deep),var(--em-d) 140%);color:#eaf5f0;position:sticky;top:0;z-index:10}
.ahead .row{display:flex;align-items:center;gap:10px;max-width:900px;margin:0 auto}
.ahead .av{width:36px;height:36px;border-radius:11px;background:var(--or);color:#000000;display:grid;place-items:center;font-family:var(--disp);font-weight:700}
.ahead .nm{font-family:var(--disp);font-weight:600;font-size:16px;color:#fff}.ahead .sb{font-size:11px;color:rgba(234,245,240,.6);font-family:var(--mono)}
.ahead .set{margin-left:auto;width:36px;height:36px;border-radius:10px;background:rgba(255,255,255,.1);display:grid;place-items:center}
.wrap{max-width:900px;margin:0 auto;width:100%;padding:14px 16px}
.screen{display:none;animation:fade .22s}.screen.on{display:block}@keyframes fade{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
.tiles{display:grid;grid-template-columns:1fr 1fr 1fr;gap:9px}.tile{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:12px 8px;text-align:center}
.tile .n{font-family:var(--mono);font-size:23px;font-weight:500;color:var(--text);line-height:1}.tile .k{font-size:10.5px;color:var(--muted);margin-top:5px}
.goalcard{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:13px;margin-top:10px}
.goalbar{height:9px;border-radius:99px;background:var(--me-d);overflow:hidden;margin-top:9px}.goalbar>i{display:block;height:100%;background:linear-gradient(90deg,var(--em),var(--em-l));border-radius:99px;transition:width .6s}
.sect{font-family:var(--disp);font-weight:600;font-size:15px;margin:18px 2px 10px;display:flex;justify-content:space-between;align-items:center}.sect a,.sect button{font-size:12.5px;color:var(--em);font-weight:600}
.cli{display:flex;align-items:center;gap:11px;padding:11px 12px;background:var(--card);border:1px solid var(--line);border-radius:12px;margin-bottom:8px;width:100%;text-align:left}
.cli .av{width:38px;height:38px;border-radius:11px;background:var(--me);color:var(--em-d);display:grid;place-items:center;font-weight:600;flex-shrink:0}
.cli .nm{font-weight:600;color:var(--text);font-size:14px}.cli .mt{font-size:11px;color:var(--faint);font-family:var(--mono)}
.cli .pts{margin-left:auto;text-align:right}.cli .pts b{font-family:var(--mono);font-size:16px;color:var(--em);font-weight:600}.cli .pts span{font-size:9px;color:var(--faint);display:block;letter-spacing:.05em}
.badge{background:var(--or);color:#000000;font-size:9px;font-weight:700;padding:2px 6px;border-radius:6px}
/* scanner */
.cam-box{position:relative;height:56vh;min-height:340px;background:#000000;border-radius:16px;overflow:hidden;display:grid;place-items:center}
.cam-box video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.cam-frame{position:relative;z-index:2;width:62%;aspect-ratio:1;border-radius:20px;box-shadow:0 0 0 100vmax rgba(11,21,18,.5)}
.cam-frame::before,.cam-frame::after{content:"";position:absolute;width:26px;height:26px;border:3px solid var(--or)}
.cam-frame::before{top:-3px;left:-3px;border-right:0;border-bottom:0;border-radius:8px 0 0 0}.cam-frame::after{bottom:-3px;right:-3px;border-left:0;border-top:0;border-radius:0 0 8px 0}
.cam-hint{position:absolute;z-index:3;bottom:12px;left:0;right:0;text-align:center;color:#eaf5f0;font-size:12px;font-family:var(--mono)}
.scan-actions{display:flex;flex-direction:column;gap:9px;margin-top:12px}
/* rewards edit */
.rw-e{display:flex;align-items:center;gap:10px;padding:10px;background:var(--card);border:1px solid var(--line);border-radius:12px;margin-bottom:8px}
.rw-e .p{width:60px}.rw-e .p .field{text-align:center;font-family:var(--mono);font-weight:600;padding:9px 4px}.rw-e .field{padding:9px 11px;font-size:14px}
.rw-e .m{flex:1}.rw-e .del{width:32px;height:32px;border-radius:8px;display:grid;place-items:center;color:var(--faint);border:1px solid var(--line)}
.addrw{width:100%;padding:11px;border-radius:12px;border:1.5px dashed var(--line);color:var(--em);font-weight:600;margin-top:2px}
/* stats */
.kpis{display:grid;grid-template-columns:1fr 1fr;gap:9px}.kpi{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:13px}
.kpi .k{font-size:11.5px;color:var(--muted)}.kpi .v{font-family:var(--disp);font-weight:700;font-size:24px;margin-top:6px}
.panel{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:15px;margin-top:12px}
.chart{position:relative}.chart svg{display:block;width:100%;height:auto;overflow:visible}
.segbar{display:flex;height:13px;border-radius:7px;overflow:hidden;gap:2px;margin:12px 0}
.seg-i{display:flex;align-items:center;gap:9px;font-size:13px;margin-bottom:8px}.seg-i .d{width:10px;height:10px;border-radius:3px}.seg-i .c{margin-left:auto;font-family:var(--mono);font-weight:600}
.bil{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px}
.bil div{background:var(--line);border-radius:14px;padding:11px 12px}.bil b{display:block;font-size:24px;font-weight:800;line-height:1.1}.bil span{font-size:11.5px;color:var(--muted)}
.bil div.hi{background:var(--em);color:#000}.bil div.hi span{color:#000;opacity:.75}
.reconq{background:linear-gradient(160deg,var(--deep),var(--deep2));color:#eef7f2;border-radius:16px;padding:16px;margin-top:12px}
.reconq h3{color:#fff;font-size:17px}.reconq .l{font-size:12.5px;color:rgba(238,247,242,.75);margin-top:4px}
.slp{display:flex;align-items:center;gap:10px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:10px;margin-top:8px}
.slp .av{width:34px;height:34px;border-radius:10px;background:rgba(255,255,255,.12);color:#fff;display:grid;place-items:center;font-weight:600;font-size:12px}
.slp .nm{font-weight:600;font-size:13px;color:#fff}.slp .mt{font-size:11px;color:rgba(238,247,242,.6);font-family:var(--mono)}
.slp .days{margin-left:auto;font-size:11px;font-weight:600;color:#ffb9a6;background:rgba(224,122,99,.16);padding:3px 8px;border-radius:99px}
.slp .rel{padding:8px 12px;border-radius:9px;background:var(--or);color:#000000;font-weight:600;font-size:12px}.slp.done .rel{background:rgba(255,255,255,.12);color:rgba(238,247,242,.7);pointer-events:none}
/* nav */
.nav{position:fixed;bottom:0;left:0;right:0;z-index:20;display:grid;grid-template-columns:repeat(5,1fr);background:var(--card);border-top:1px solid var(--line);padding:6px 6px calc(6px + env(safe-area-inset-bottom));max-width:900px;margin:0 auto}
.nav button{display:flex;flex-direction:column;align-items:center;gap:3px;padding:5px;border-radius:10px;color:var(--faint);font-size:10px;font-weight:500}
.nav button svg{width:21px;height:21px}.nav button.on{color:var(--em)}
.nav .fab{position:relative;top:-12px}.nav .fab .i{width:46px;height:46px;border-radius:15px;background:var(--em);color:#fff;display:grid;place-items:center;box-shadow:0 8px 18px -6px rgba(14,131,103,.7)}.nav .fab svg{width:23px;height:23px}
/* sheet */
.sheet{position:fixed;inset:0;z-index:40;background:rgba(11,21,18,.45);display:none;align-items:flex-end}.sheet.on{display:flex;animation:fade .2s}
.sheet .card{width:100%;max-width:900px;margin:0 auto;background:var(--card);border-radius:22px 22px 0 0;padding:18px 16px calc(18px + env(safe-area-inset-bottom));animation:up .28s cubic-bezier(.2,.9,.3,1);max-height:88vh;overflow-y:auto;-webkit-overflow-scrolling:touch}
@keyframes up{from{transform:translateY(30px)}to{transform:none}}
.qr-box{background:#fff;padding:12px;border-radius:14px;width:fit-content;margin:6px auto 0}.qr-box img{width:180px;height:180px;image-rendering:pixelated;display:block}
.rwlist{max-height:38vh;overflow-y:auto}
.rwl{display:flex;align-items:center;gap:11px;padding:10px 12px;background:var(--card);border:1px solid var(--line);border-radius:12px;margin-bottom:8px}
.rwl.ok{border-color:var(--or);background:color-mix(in srgb,var(--or) 9%,var(--card))}.rwl.lock{opacity:.55}
.rwl .rp{width:44px;height:44px;border-radius:12px;flex-shrink:0;display:grid;place-items:center;flex-direction:column;line-height:1;font-family:var(--mono);font-weight:600;font-size:15px;background:var(--me);color:var(--em-d)}
.rwl.ok .rp{background:linear-gradient(140deg,var(--or-l),var(--or));color:#000000}.rwl .rp small{font-size:7.5px;letter-spacing:.05em;margin-top:2px;opacity:.7}
.rwl .rt{font-weight:600;font-size:13.5px;color:var(--text)}.rwl .rlk{font-size:11.5px;color:var(--faint);font-family:var(--mono);flex-shrink:0}
.ptA{position:fixed;inset:0;z-index:60;display:none;place-items:center;background:rgba(11,21,18,.55)}.ptA.on{display:grid}
.coin{width:120px;height:120px;border-radius:50%;background:radial-gradient(circle at 35% 30%,#7dffaa,var(--or) 60%,var(--or-d));display:grid;place-items:center;color:#000000;font-family:var(--disp);font-weight:700;font-size:34px;box-shadow:0 0 0 10px rgba(0,214,79,.25);animation:okpop .5s cubic-bezier(.2,1.4,.4,1)}
.toast{position:fixed;left:50%;bottom:90px;transform:translateX(-50%) translateY(16px);background:var(--deep);color:#eef7f2;padding:12px 18px;border-radius:12px;font-size:14px;font-weight:500;z-index:100;opacity:0;transition:.3s;pointer-events:none;max-width:90vw;text-align:center}.toast.on{opacity:1;transform:translateX(-50%) translateY(0)}
@media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
.flogo{width:1.35em;height:1.35em;display:inline-block;vertical-align:-.32em;margin-right:.32em}
#sCoul button{box-shadow:0 0 0 1.5px var(--line)}#sCoul button[aria-pressed=true]{box-shadow:0 0 0 3px #000,0 0 0 5.5px #00d64f}
@media(max-width:480px){#sCoul{display:grid!important;grid-template-columns:repeat(4,44px);gap:12px 18px!important}}
</style><link rel="stylesheet" href="cash-theme.css?v=4">
</head><body>

<!-- ===================== LOCK ===================== -->
<div id="lock" role="main">
  <div class="brand"><svg class="flogo" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="15" fill="#00d64f"/><path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000"/><circle cx="22" cy="16.8" r="2.1" fill="#fff"/></svg>Fidelo</div>
  <div class="lshop"><div class="ic" id="lIc"><svg viewBox="0 0 32 32" width="40" height="40" aria-hidden="true"><circle cx="16" cy="16" r="15" fill="#00d64f"/><path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000"/><circle cx="22" cy="16.8" r="2.1" fill="#fff"/></svg></div><div><div class="nm" id="lShop">Fidelo</div><div class="sb">ESPACE COMMERÇANT</div></div></div>

  <div class="lview" id="lFace">
    <div class="scanner" id="scanner">
      <div class="ring"></div><div class="ring r2"></div><div class="ring r3"></div>
      <span class="corner tl"></span><span class="corner tr"></span><span class="corner bl"></span><span class="corner br"></span><div class="scanbar"></div>
      <svg class="fico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2"/><circle cx="9" cy="11" r=".6" fill="currentColor"/><circle cx="15" cy="11" r=".6" fill="currentColor"/><path d="M9.4 15.2s1 1 2.6 1 2.6-1 2.6-1"/></svg>
    </div>
    <h2 id="faceT">Ouvrir votre espace</h2><p class="hint" id="faceHint" role="status">Regardez votre écran pour ouvrir votre espace.</p>
    <button class="big-btn" id="faceBtn">Déverrouiller</button>
    <button class="link" id="toPin">Utiliser le code à 4 chiffres</button>
  </div>

  <div class="lview" id="lPin">
    <h2 style="margin-bottom:18px">Entrez votre code</h2>
    <div class="dots" id="dots"><i></i><i></i><i></i><i></i></div>
    <div class="pad" id="pad">
      <button class="key">1</button><button class="key">2</button><button class="key">3</button>
      <button class="key">4</button><button class="key">5</button><button class="key">6</button>
      <button class="key">7</button><button class="key">8</button><button class="key">9</button>
      <button class="key fn" id="kFace"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2"/><circle cx="9" cy="11" r=".7" fill="currentColor"/><circle cx="15" cy="11" r=".7" fill="currentColor"/></svg></button>
      <button class="key">0</button>
      <button class="key fn" id="kDel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M21 5H8L2 12l6 7h13a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1z"/><path d="m16 9-6 6M10 9l6 6"/></svg></button>
    </div>
    <div class="attempts" id="pinMsg"></div>
    <button class="link" id="toPass">Se connecter par mot de passe</button>
  </div>

  <div class="lview" id="lPass">
    <h2>Connexion</h2><p class="hint">Entrez vos identifiants de commerçant.</p>
    <div class="lform">
      <label>E-mail</label><input class="field" id="pMail" type="email" autocomplete="username" placeholder="vous@exemple.fr">
      <label>Mot de passe</label><input class="field" id="pPass" type="password" autocomplete="current-password" placeholder="••••••••">
    </div>
    <button class="big-btn" id="passBtn">Se connecter</button>
    <div class="attempts" id="passMsg"></div>
    <a class="link" href="<?= e($BASE) ?>/inscription.php">Créer un compte commerçant</a>
    <a class="link" href="<?= e($BASE) ?>/motdepasse.php">Mot de passe oublié ?</a>
  </div>
</div>

<!-- ===================== APP ===================== -->
<div id="app">
  <div class="ahead"><div class="row">
    <div class="av" id="hIc">·</div>
    <div style="flex:1"><div class="nm" id="hShop" role="heading" aria-level="1">Fidelo</div><div class="sb">Espace commerçant <span id="qBadge" style="color:var(--or-l);font-weight:600"></span></div></div>
    <button class="set" id="btnOffers" aria-label="Nos offres" title="Nos offres" style="margin-right:8px"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#eaf5f0" stroke-width="2" stroke-linejoin="round"><path d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9z"/></svg></button>
    <button class="set" id="btnInbox" aria-label="Annonces et messages" title="Annonces et messages" style="margin-right:8px;position:relative"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#eaf5f0" stroke-width="2"><path d="M4 4h16v16H4z" opacity="0"/><path d="M21 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h9"/><path d="M3 7l9 6 9-6"/><circle cx="19" cy="17" r="4" fill="#ff5a4f" stroke="none" style="display:none" id="inboxDot"/></svg></button>
    <button class="set" id="btnInstall" aria-label="Installer l'app" title="Ajouter à l'écran d'accueil" style="margin-right:8px"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#eaf5f0" stroke-width="2"><path d="M12 3v12m0 0 4-4m-4 4-4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg></button>
    <button class="set" id="btnSet" aria-label="Réglages"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#eaf5f0" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-2.7 1.1V21a2 2 0 1 1-4 0v-.1A1.6 1.6 0 0 0 6.6 19.4l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0-1.1-2.7H2a2 2 0 1 1 0-4h.1A1.6 1.6 0 0 0 4.6 7.4l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 1.8.3H9.4A1.6 1.6 0 0 0 10.5 3.6V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 2.7 1.1l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0-.3 1.8V9.4a1.6 1.6 0 0 0 1.5 1.1H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1.5z"/></svg></button>
  </div></div>

  <div class="wrap" role="main">
    <!-- ACCUEIL -->
    <div class="screen on" data-s="home">
      <div id="kitBox"></div>
      <div class="tiles"><div class="tile"><div class="n" id="tPts">0</div><div class="k">points aujourd'hui</div></div>
        <div class="tile"><div class="n" id="tCli">0</div><div class="k">clients</div></div>
        <div class="tile"><div class="n" id="tRw">0</div><div class="k">récompenses</div></div></div>
      <div class="goalcard"><div style="display:flex;justify-content:space-between;font-size:12px"><span style="color:var(--muted)">Objectif du jour</span><span class="mono" id="goalTxt" style="color:var(--em);font-weight:600">0/25</span></div><div class="goalbar"><i id="goalFill" style="width:0"></i></div></div>
      <div class="sect">Derniers passages <button data-go="clients">Tous</button></div>
      <div id="feed"></div>
    </div>
    <!-- CLIENTS -->
    <div class="screen" data-s="clients">
      <input class="field" id="cQ" placeholder="Rechercher un client…">
      <div style="display:flex;gap:8px;margin-top:8px"><button class="btn btn-p" id="cJoin" style="flex:1">📲 QR d'inscription</button><button class="btn btn-g" id="cAdd" style="flex:1">+ Client</button></div>
      <button class="btn btn-g" id="cBlank" style="width:100%;margin-top:8px">🖨️ Imprimer des cartes vierges</button>
      <button class="btn btn-g" id="cBroadcast" style="width:100%;margin-top:8px">📣 Message groupé</button>
      <div id="cList" style="margin-top:12px"></div>
    </div>
    <!-- SCANNER -->
    <div class="screen" data-s="scan">
      <div class="cam-box"><video id="cam" playsinline muted></video><div class="cam-frame"></div><div class="cam-hint" id="camHint">Visez le code du client</div></div>
      <div class="scan-actions"><button class="btn btn-p" id="camBtn">Démarrer la caméra</button><button class="btn btn-gold" id="simBtn">Saisir un code manuellement</button></div>
    </div>
    <!-- CADEAUX -->
    <div class="screen" data-s="rw">
      <div class="sect">Menu de récompenses <button id="rwSave">Enregistrer</button></div>
      <div id="rwList"></div>
      <button class="addrw" id="rwAdd">+ Ajouter un palier</button>
    </div>
    <!-- STATS -->
    <div class="screen" data-s="stats">
      <div class="panel" id="bilanP"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px"><div style="font-family:var(--disp);font-weight:600;font-size:14px" id="bilanT">Bilan du mois</div><button class="link" id="bilanCfg" style="color:var(--em);font-size:12.5px;font-weight:700">⚙️ Relance & rapport</button></div>
        <div class="bil" id="bilanG"></div><div id="bilanL" style="font-size:12.5px;color:var(--muted);margin-top:8px"></div></div>
      <div class="kpis"><div class="kpi"><div class="k">Clients actifs</div><div class="v" id="kActive">0</div></div><div class="kpi"><div class="k">Total clients</div><div class="v" id="kTotal">0</div></div></div>
      <div class="panel"><div style="font-family:var(--disp);font-weight:600;font-size:14px;margin-bottom:6px">Points donnés · 8 jours</div><div class="chart" id="chart"></div></div>
      <div class="panel"><div style="font-family:var(--disp);font-weight:600;font-size:14px">Vos clients</div><div class="segbar" id="segbar"></div><div id="seglist"></div></div>
      <div class="reconq"><h3>Réveillez vos clients endormis</h3><p class="l">Inactifs depuis 14 jours et plus. Relance gratuite (notification / WhatsApp).</p><div id="sleepers"></div></div>
      <div class="panel"><div style="font-family:var(--disp);font-weight:600;font-size:14px;margin-bottom:8px">Meilleurs clients</div><div id="top"></div></div>
    </div>
  </div>

  <div class="nav">
    <button class="on" data-nav="home"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 10l9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>Accueil</button>
    <button data-nav="clients"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>Clients</button>
    <button class="fab" data-nav="scan"><span class="i"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 12h10"/></svg></span>Scanner</button>
    <button data-nav="rw"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 12v10H4V12M2 7h20v5H2zM12 22V7M12 7A3.5 3.5 0 1 0 8.5 3.5C8.5 6 12 7 12 7z"/></svg>Cadeaux</button>
    <button data-nav="stats"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M7 14l3-3 3 3 4-5"/></svg>Stats</button>
  </div>

  <div class="sheet" id="sheet"><div class="card" id="sheetC" role="dialog" aria-modal="true" tabindex="-1" style="outline:none"></div></div>
  <div class="ptA" id="ptA"><div class="coin">+1</div></div>

  <!-- Aide rapide : un souci ? contacter AK DEV directement sur WhatsApp. -->
  <a href="https://wa.me/33745929520?text=Bonjour%2C%20j%27ai%20besoin%20d%27aide%20avec%20mon%20espace%20Fidelo" target="_blank" rel="noopener" aria-label="Besoin d'aide ? Contactez-nous sur WhatsApp" title="Besoin d'aide ? WhatsApp"
     style="position:fixed;right:16px;bottom:calc(92px + env(safe-area-inset-bottom));z-index:25;width:48px;height:48px;border-radius:50%;background:#25D366;display:flex;align-items:center;justify-content:center;box-shadow:0 6px 18px rgba(0,0,0,.35);text-decoration:none">
    <svg width="24" height="24" viewBox="0 0 24 24" fill="#fff"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.85.5 3.58 1.35 5.05L2 22l5.25-1.37a9.9 9.9 0 0 0 4.79 1.22h.01c5.46 0 9.9-4.45 9.9-9.91C21.96 6.45 17.5 2 12.04 2zm5.8 14.02c-.24.68-1.4 1.3-1.93 1.38-.5.08-1.12.11-1.8-.11-.42-.13-.96-.31-1.65-.6-2.9-1.25-4.79-4.17-4.94-4.36-.14-.2-1.18-1.57-1.18-3 0-1.42.75-2.12 1.02-2.41.26-.29.57-.36.76-.36h.55c.18 0 .42-.07.65.5.24.58.82 2 .89 2.14.07.14.12.31.02.5-.1.19-.15.31-.29.48-.14.17-.3.37-.43.5-.14.14-.29.29-.12.57.17.29.75 1.24 1.61 2 1.11.99 2.04 1.3 2.33 1.45.29.14.46.12.63-.07.17-.19.72-.84.92-1.13.19-.29.38-.24.65-.14.26.1 1.66.78 1.94.92.29.14.48.21.55.33.07.12.07.7-.17 1.38z"/></svg>
  </a>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script>
const BASE=<?= json_encode($BASE) ?>;
let CSRF=<?= json_encode($CSRF) ?>;
const PLACES_ON=<?= places_on(db_load()) ? 'true' : 'false' ?>;
const PLAN_MAX=<?= (int)PLAN_FREE_MAX ?>;
const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
let SHOP=null;
const initials=n=>(n||'?').trim().split(/\s+/).map(w=>(w.match(/[\p{L}\p{N}]/u)||[''])[0]).join('').slice(0,2).toUpperCase()||'?';   // lettres/chiffres seulement : sûr dans du HTML
let tT;function toast(m){const t=$('#toast');t.textContent=m;t.classList.add('on');clearTimeout(tT);tT=setTimeout(()=>t.classList.remove('on'),2400);}

async function api(a,data={},rejoue=false){
  const b=new URLSearchParams({a,...data});
  /* Réseau coupé : fetch REJETTE. On renvoie « net » au lieu de laisser l'erreur
     remonter, sinon ni la file hors ligne ni les messages ne s'exécutent. */
  let j=null;
  try{const r=await fetch(BASE+'/api.php',{method:'POST',headers:{'X-CSRF':CSRF,'Content-Type':'application/x-www-form-urlencoded'},body:b});j=await r.json();}catch(e){}
  if(!j||typeof j!=='object')j={ok:false,error:'net'};
  if(j.csrf)CSRF=j.csrf;
  if(j.error==='csrf'&&j.csrf&&!rejoue)return api(a,data,true);      // page restée ouverte longtemps : jeton neuf, on rejoue une fois
  if(j.error==='expired'){toast(j.message||'Abonnement arrêté');if(SHOP&&(SHOP.plan||'decouverte')==='decouverte'){SHOP.alert='quota_off';openOffers(j.message);}}
  if(j.error==='suspended'){showSuspended();}
  /* session coupée à distance (mot de passe changé, appareil retiré) → écran de connexion */
  if(j.error==='auth'&&SHOP){SHOP=null;location.reload();}
  return j;
}
/* Motif réel d'un refus (message du serveur d'abord), jamais un « Erreur » nu si on sait. */
const ERR={net:'Pas de connexion — réessayez',ratelimit:'Trop de tentatives, réessayez dans un instant',csrf:'Session expirée, réessayez',notfound:'Client introuvable'};
const errTxt=(r,d='Erreur, réessayez')=>(r&&(r.message||ERR[r.error]))||d;
function showSuspended(){
  document.body.innerHTML='<div style="position:fixed;inset:0;display:grid;place-items:center;padding:30px;text-align:center;background:linear-gradient(168deg,#000000,#0b0b0b);color:#eef7f2;font-family:var(--body)">'
   +'<div><div style="font-size:46px">🔒</div><h2 style="font-family:var(--disp);color:#fff;margin-top:14px">Compte suspendu</h2>'
   +'<p style="color:rgba(238,247,242,.7);margin-top:10px;max-width:34ch">Votre accès Fidelo est temporairement suspendu. Contactez votre fournisseur pour le réactiver.</p></div></div>';
}
function qrURL(t,cell){const q=qrcode(0,'M');q.addData(t);q.make();return q.createDataURL(cell||5,6);}

/* ---------------- WebAuthn (visage / empreinte réels) ---------------- */
let WA_READY=false;
const b64uBuf=s=>{const p='='.repeat((4-s.length%4)%4);const b=atob((s+p).replace(/-/g,'+').replace(/_/g,'/'));return Uint8Array.from([...b].map(c=>c.charCodeAt(0)));};
const bufB64=b=>btoa(String.fromCharCode(...new Uint8Array(b)));
const bufB64u=b=>bufB64(b).replace(/\+/g,'-').replace(/\//g,'_').replace(/=+$/,'');
/* Nom que l'utilisateur connaît, selon l'appareil. */
const UA=navigator.userAgent,IPAD=/Mac/.test(UA)&&navigator.maxTouchPoints>1;
const BIO=/iPhone|iPad/.test(UA)||IPAD?'Face ID / Touch ID':/Mac/.test(UA)?'Touch ID':/Windows/.test(UA)?'Windows Hello':'l\'empreinte ou le visage';
const waPeut=async()=>!!window.PublicKeyCredential&&await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable().catch(()=>false);
/* Le défi est demandé d'avance : Safari n'ouvre Face ID que si l'appel suit
   immédiatement l'appui sur le bouton. */
let WA_OPT=null,WA_STOP=null;
async function waPrepare(){const o=await api('wa_aopts');WA_OPT=o.ok?o:null;return o;}
async function faceAuth(){          // '' = ouvert, sinon le motif à afficher
  const o=WA_OPT||await waPrepare();WA_OPT=null;
  if(!o.ok)return o.error==='nocred'?'nocred':errTxt(o);
  let msg='Non reconnu. Réessayez ou utilisez votre code.';
  try{
    WA_STOP=new AbortController();
    const as=await navigator.credentials.get({signal:WA_STOP.signal,publicKey:{challenge:b64uBuf(o.challenge),rpId:o.rpId,timeout:60000,
      userVerification:'required',allowCredentials:o.allow.map(c=>({type:'public-key',id:b64uBuf(c.id)}))}});
    const r=await api('wa_auth',{id:bufB64u(as.rawId),authData:bufB64(as.response.authenticatorData),
      clientData:bufB64(as.response.clientDataJSON),sig:bufB64(as.response.signature)});
    if(r.ok){SHOP=r.shop;WA_READY=true;$('#lock').style.display='none';enterApp();return '';}
    if(r.error==='locked')msg='Trop d\'essais. Utilisez votre code.';else if(r.error==='net')msg=ERR.net;
  }catch(e){}
  waPrepare();
  return msg;
}
/* Propose d'activer le visage / l'empreinte. Un vrai bouton (et pas une fenêtre
   « confirm ») : sans appui juste avant, Safari refuse sans rien afficher. */
const ouvert=()=>$('#sheet').classList.contains('on');
async function offerFace(force){
  if(!force&&(WA_READY||ouvert()||/[?&](paid|kit)=/.test(location.search)||localStorage.getItem('fidelo_bio_non')))return;
  if(!await waPeut()){if(force)toast('Aucun visage ni empreinte enregistré sur cet appareil, ou navigateur incompatible');return;}
  const o=await api('wa_ropts');
  if(!o.ok){if(force)toast(o.error==='nodevice'?'Reconnectez-vous d\'abord avec votre mot de passe':errTxt(o));return;}
  if(o.deja){WA_READY=true;if(force)toast('✓ Déjà activé');return;}
  if(!force&&ouvert())return;
  sheet(`<h3 style="font-size:20px">Ouvrir avec ${BIO} ?</h3>
    <p style="font-size:14px;color:var(--muted);margin:8px 0 4px;line-height:1.5">La prochaine fois, plus besoin de taper votre code sur cet appareil. Votre visage et votre empreinte restent dans l'appareil : Fidelo ne les reçoit jamais.</p>
    <div id="waMsg" role="status" style="font-size:13px;color:#ff5a4f;margin-top:8px"></div>
    <button class="btn btn-p" id="waOui" style="width:100%;margin-top:12px">Activer</button>
    <button class="btn btn-g" id="waNon" style="width:100%;margin-top:8px">Plus tard</button>`);
  $('#waNon').onclick=()=>{localStorage.setItem('fidelo_bio_non','1');closeSheet();if(!force)toast('Vous pourrez l\'activer dans les réglages');};
  $('#waOui').onclick=()=>waActive(o);
}
async function waActive(o){
  const b=$('#waOui'),dit=t=>{const m=$('#waMsg');if(m)m.textContent=t;};b.disabled=true;dit('');
  let er='Échec de l\'activation. Réessayez.';
  try{
    const cred=await navigator.credentials.create({publicKey:{challenge:b64uBuf(o.challenge),rp:{id:o.rpId,name:'Fidelo'},
      user:{id:b64uBuf(o.userId),name:o.userName,displayName:o.userName},
      pubKeyCredParams:[{type:'public-key',alg:-7},{type:'public-key',alg:-257}],
      authenticatorSelection:{authenticatorAttachment:'platform',userVerification:'required'},timeout:60000,attestation:'none'}});
    const pub=cred.response.getPublicKey?cred.response.getPublicKey():null;
    if(!pub)er='Navigateur trop ancien : mettez-le à jour.';
    else{
      const r=await api('wa_reg',{id:bufB64u(cred.rawId),pub:bufB64(pub),clientData:bufB64(cred.response.clientDataJSON)});
      if(r.ok){WA_READY=true;localStorage.removeItem('fidelo_bio_non');closeSheet();toast('✓ Activé : la prochaine fois, ouvrez avec '+BIO);return;}
      er=errTxt(r,er);
    }
  }catch(e){if(e&&e.name==='NotAllowedError')er='Activation annulée. Appuyez sur « Activer » pour réessayer.';}
  const n=await api('wa_ropts');if(n.ok)Object.assign(o,n);      // défi neuf pour l'essai suivant
  if($('#waOui'))$('#waOui').disabled=false;dit(er);
}

/* ---------------- BOOT ---------------- */
(async()=>{
  const me=await api('me');
  if(me.csrf)CSRF=me.csrf; WA_READY=!!me.waReady;
  if(me.shop){$('#lShop').textContent=me.shop.name;$('#lIc').textContent=initials(me.shop.name);}
  if(me.auth){SHOP=me.shop;enterApp();}
  else{
    if(WA_READY&&!await waPeut())WA_READY=false;
    $('#kFace').style.visibility=WA_READY?'':'hidden';        // jamais de bouton visage qui ne fait rien
    lockShow(WA_READY?'lFace':me.deviceKnown?'lPin':'lPass');
    if(WA_READY){await waPrepare();runFace(true);}
  }
})();

/* ---------------- LOCK ---------------- */
function lockShow(id){$$('#lock .lview').forEach(v=>v.classList.toggle('on',v.id===id));$('#lock').style.display='flex';}
async function runFace(auto){
  const sc=$('#scanner'),h=$('#faceHint'),b=$('#faceBtn');
  h.textContent='Authentification…';b.disabled=true;sc.classList.add('scan');
  const er=await faceAuth();sc.classList.remove('scan');b.disabled=false;
  if(!er)return;
  if(er==='nocred'){WA_READY=false;$('#kFace').style.visibility='hidden';lockShow('lPin');return;}
  h.textContent=auto===true?'Appuyez sur le bouton pour ouvrir votre espace.':er;
}
$('#faceT').textContent='Ouvrir avec '+BIO;
$('#faceBtn').onclick=()=>runFace();
const versCode=()=>{if(WA_STOP)WA_STOP.abort();pin='';renderDots();lockShow('lPin');};
$('#toPin').onclick=versCode;
$('#toPass').onclick=()=>lockShow('lPass');
$('#kFace').onclick=()=>{lockShow('lFace');runFace();};

let pin='';
function renderDots(){$$('#dots i').forEach((d,i)=>d.classList.toggle('f',i<pin.length));}
$('#pad').addEventListener('click',e=>{const k=e.target.closest('.key');if(!k||k.classList.contains('fn'))return;
  if(pin.length>=4)return;pin+=k.textContent.trim();renderDots();if(pin.length===4)setTimeout(submitPin,130);});
$('#kDel').onclick=()=>{pin=pin.slice(0,-1);renderDots();};
async function submitPin(){
  const r=await api('pin',{pin});
  if(r.ok){SHOP=r.shop;$('#lock').style.display='none';enterApp();return;}
  $('#dots').classList.add('err');
  $('#pinMsg').textContent = r.error==='locked'?'Trop d\'essais — connectez-vous par mot de passe.'
    : r.error==='nodevice'?'Appareil non reconnu — mot de passe requis.':ERR[r.error]||'Code incorrect.';
  if(r.error==='locked'||r.error==='nodevice')setTimeout(()=>lockShow('lPass'),900);
  setTimeout(()=>{$('#dots').classList.remove('err');pin='';renderDots();},450);
}
$('#passBtn').onclick=async()=>{
  const email=$('#pMail').value.trim(),pass=$('#pPass').value;
  if(!email||!pass){$('#passMsg').textContent='Renseignez e-mail et mot de passe.';return;}
  $('#passBtn').disabled=true;
  const r=await api('login',{email,pass});$('#passBtn').disabled=false;
  if(r.ok){SHOP=r.shop;$('#lShop').textContent=r.shop.name;$('#lIc').textContent=initials(r.shop.name);$('#lock').style.display='none';enterApp();}
  else $('#passMsg').textContent = r.error==='ratelimit'?'Trop de tentatives, réessayez plus tard.':ERR[r.error]||'E-mail ou mot de passe incorrect.';
};

/* ---------------- APP ---------------- */
function enterApp(){
  $('#lock').style.display='none';        // toujours masquer le verrou en entrant
  $('#app').classList.add('on');
  $('#hShop').textContent=SHOP.name;$('#hIc').textContent=initials(SHOP.name);
  const paye=new URLSearchParams(location.search).get('paid')==='1';     // retour de Stripe : pas d'alerte « suspendu » à quelqu'un qui vient de payer
  if(SHOP.alert&&!paye)showAlertBanner(SHOP.alert);
  if(SHOP.alert==='quota_off'&&!paye)openOffers(QUOTA_OFF);
  loadHome();renderRewards();qBadge();flushQueue();renderKit();kitReturn();payReturn();
  setTimeout(offerFace,1200);
}
/* ---- Kit comptoir (1 badge NFC + 1 carte de comptoir NFC), 19 € — indispensable pour démarrer ---- */
const KIT_ST={paye:'Payé — en préparation',expedie:'En route 📦',pret:'Prêt à retirer ✅',remis:'Reçu'};
function renderKit(){
  const box=$('#kitBox'); if(!box)return;
  const k=SHOP.kit;
  if(k&&k.st==='remis'){box.innerHTML='';return;}
  if(!k){
    box.innerHTML=`<div style="background:var(--card);border:1.5px solid var(--em);border-radius:16px;padding:14px 16px;margin-bottom:12px">
      <div style="display:flex;gap:12px;align-items:center"><div style="font-size:30px">📦</div>
        <div style="flex:1"><div style="font-weight:700;font-size:15px">Commandez votre kit comptoir</div>
        <div style="font-size:12.5px;color:var(--muted);margin-top:2px">1 badge NFC + 1 carte de comptoir NFC avec votre QR code — pour démarrer avec vos clients.</div></div></div>
      <button class="btn btn-p" id="kitGo" style="width:100%;margin-top:12px">Recevoir mon kit · 19 €</button></div>`;
    $('#kitGo').onclick=openKit;return;
  }
  const lab=KIT_ST[k.st]||k.st;
  box.innerHTML=`<div style="background:var(--card);border:1px solid var(--line);border-radius:16px;padding:12px 16px;margin-bottom:12px;display:flex;gap:12px;align-items:center">
    <div style="font-size:26px">📦</div><div style="flex:1;font-size:13px"><b>Kit comptoir</b> · <span style="color:var(--em)">${esc(lab)}</span>
    ${k.st==='expedie'&&k.track?`<div style="color:var(--muted);margin-top:2px">Suivi : <a href="https://www.laposte.fr/outils/suivre-vos-envois?code=${encodeURIComponent(k.track)}" target="_blank" style="color:var(--em)">${esc(k.track)}</a></div>`:''}
    ${k.st==='pret'?`<div style="color:var(--muted);margin-top:2px">Retrait à Créteil, sur rendez-vous.</div>`:''}
    ${k.st==='paye'?`<div style="color:var(--muted);margin-top:2px">${k.dl==='retrait'?'Nous vous prévenons dès qu\'il est prêt.':'Nous vous envoyons le numéro de suivi par e-mail.'}</div>`:''}</div></div>`;
}
function openKit(){
  let dl='livraison';
  sheet(`<h3 style="font-size:19px">📦 Votre kit comptoir</h3>
    <p style="font-size:13px;color:var(--muted);margin:6px 0 12px">Tout pour démarrer : <b style="color:var(--text)">1 badge NFC</b> (un point à chaque achat) et <b style="color:var(--text)">1 carte de comptoir NFC</b> avec votre QR code (inscription d'un geste), préparés pour votre commerce.</p>
    <div style="font-size:34px;font-weight:800;margin:4px 0 12px">19 €<span style="font-size:13px;font-weight:500;color:var(--muted)"> · paiement unique</span></div>
    <div id="kitDl">
      <button class="btn btn-g kdl on" data-v="livraison" style="display:block;width:100%;text-align:left;line-height:1.4;padding:12px 16px;margin-bottom:8px;border:1.5px solid var(--em)">🚚 <b>Livraison offerte</b> en France<br><span style="font-size:12px;color:var(--muted)">Adresse demandée au paiement · suivi La Poste par e-mail</span></button>
      <button class="btn btn-g kdl" data-v="retrait" style="display:block;width:100%;text-align:left;line-height:1.4;padding:12px 16px;border:1.5px solid var(--line)">🏬 <b>Retrait à Créteil</b><br><span style="font-size:12px;color:var(--muted)">Sur rendez-vous, nous vous prévenons quand il est prêt</span></button>
    </div>
    <button class="btn btn-p" id="kitPay" style="width:100%;margin-top:14px">Payer 19 € par carte</button>
    <div style="font-size:11.5px;color:var(--faint);text-align:center;margin-top:8px">Paiement sécurisé par Stripe · TVA non applicable, art. 293 B du CGI</div>`);
  $$('.kdl').forEach(b=>b.onclick=()=>{dl=b.dataset.v;$$('.kdl').forEach(x=>x.style.borderColor='var(--line)');b.style.borderColor='var(--em)';});
  $('#kitPay').onclick=async()=>{
    $('#kitPay').disabled=true;$('#kitPay').textContent='Ouverture du paiement…';
    const r=await api('kit_checkout',{dl});
    if(r.ok&&r.url){location.href=r.url;return;}
    $('#kitPay').disabled=false;$('#kitPay').textContent='Payer 19 € par carte';
    toast(r.error==='deja'?'Votre kit est déjà commandé':r.error==='stripe_off'?'Paiement indisponible pour le moment — contactez-nous':'Erreur, réessayez');
  };
}
/* Retour de Stripe : le webhook peut arriver quelques secondes après. */
async function kitReturn(){
  const q=new URLSearchParams(location.search).get('kit'); if(q===null)return;
  history.replaceState(null,'',location.pathname);
  if(q!=='ok'){toast('Paiement annulé');return;}
  toast('✓ Paiement reçu — merci !');
  for(let i=0;i<6&&!SHOP.kit;i++){await new Promise(r=>setTimeout(r,2500));const m=await api('me');if(m.auth&&m.shop)SHOP=m.shop;}
  renderKit();
}
/* Retour d'un paiement de formule : la confirmation de Stripe arrive parfois
   quelques secondes après la page → on attend, puis on ouvre tout sans recharger. */
async function payReturn(){
  const p=new URLSearchParams(location.search),q=p.get('paid'); if(q===null)return;
  const vise=p.get('plan')||''; history.replaceState(null,'',location.pathname);
  if(q!=='1'){toast('Paiement annulé — rien n\'a été débité');return;}
  const pret=()=>vise?SHOP.plan===vise:(SHOP.plan||'decouverte')!=='decouverte';
  if(!pret())sheet(`<h3 style="font-size:20px">✓ Paiement reçu, merci !</h3>
    <p id="payAtt" role="status" style="font-size:14px;color:var(--muted);margin-top:10px;line-height:1.5">Nous activons votre formule, quelques secondes…</p>
    <button class="btn btn-g" style="width:100%;margin-top:16px" onclick="closeSheet()">Fermer</button>`);
  for(let i=0;i<12&&!pret();i++){await new Promise(r=>setTimeout(r,i<3?1500:2500));const m=await api('me');if(m.auth&&m.shop)SHOP=m.shop;}
  if(!pret()){const e=$('#payAtt');if(e)e.textContent='La confirmation prend plus de temps que prévu. Votre paiement est bien enregistré : rouvrez cette page dans quelques minutes, ou contactez-nous si rien ne change.';return;}
  if($('#payAtt'))closeSheet();
  const b=$('#alertBanner');if(b)b.remove();
  toast('✓ Paiement reçu — formule '+(PLAN_NOM[SHOP.plan]||'')+' active');loadHome();flushQueue();
}
/* Mois offert : places restantes et date de fin, sans alarmisme. */
const finMois=()=>SHOP.quotaFin?new Date(SHOP.quotaFin*1000).toLocaleDateString('fr-FR',{day:'numeric',month:'long'}):'';
function showQuota(q,max){
  const old=$('#quotaBar'); if(old)old.remove();
  if(q===null||q===undefined||SHOP.alert==='quota_off')return;
  const pris=max-q, pct=Math.min(100,Math.round(pris/max*100));
  const plein=q<=0, bas=q<=5;
  const b=document.createElement('div'); b.id='quotaBar';
  b.style.cssText='background:var(--card);border:1px solid '+(plein?'#5a2a25':'var(--line)')+
    ';border-radius:14px;padding:12px 14px;margin-bottom:12px';
  b.innerHTML=`<div style="display:flex;justify-content:space-between;font-size:13px;font-weight:600">
      <span>Mois offert${finMois()?' jusqu\'au '+finMois():''}</span>
      <span style="color:${plein?'#ff5a4f':(bas?'#ffb020':'var(--em)')}">${pris} / ${max} clients</span></div>
    <div style="height:7px;border-radius:99px;background:var(--me);margin-top:8px;overflow:hidden">
      <div style="height:100%;width:${pct}%;border-radius:99px;background:${plein?'#ff5a4f':'var(--em)'}"></div></div>
    <div style="font-size:12px;color:var(--muted);margin-top:8px">${plein
      ? 'Vous avez atteint le maximum du mois offert. Choisissez une formule pour inscrire d\'autres clients.'
      : 'Il vous reste <b>'+q+' place'+(q>1?'s':'')+'</b>. Ensuite, ou à la fin du mois, choisissez une formule pour continuer.'}</div>`;
  const home=$('.screen[data-s=home]');
  if(home)home.insertBefore(b,home.firstChild);
}
const QUOTA_OFF='Compte suspendu : votre mois offert est terminé. Vos clients et leurs points sont conservés — choisissez une formule pour reprendre tout de suite.';
function showAlertBanner(kind){
  if($('#alertBanner'))return;
  let msg,couleur='#ffb020';
  if(kind==='impaye'){msg='⚠️ Paiement en attente — régularisez pour continuer sans interruption.';couleur='#ff5a4f';}
  else if(kind==='quota_off'){msg='⛔ Compte suspendu — touchez ici pour vous abonner et reprendre.';couleur='#d43c31';}
  else if(kind.startsWith('quota_')){
    const j=parseInt(kind.slice(6),10);
    msg='⚠️ '+PLAN_MAX+' clients atteints — choisissez une formule pour en ajouter. Mois offert : encore '+j+' jour'+(j>1?'s':'')+'.';couleur=j<=3?'#d43c31':'#8a5a00';}
  else if(kind.startsWith('trial_')){
    const j=parseInt(kind.slice(6),10);
    msg=(j<=1?'⏳ Dernier jour offert.':'⏳ Encore '+j+' jours offerts.')+' Ensuite, choisissez une formule pour continuer. Touchez ici.';couleur=j<=3?'#d43c31':'#8a5a00';
  } else return;
  const b=document.createElement('div');b.id='alertBanner';
  b.style.cssText='background:'+couleur+';color:#fff;font-size:13px;font-weight:600;text-align:center;padding:9px 14px';
  b.textContent=msg;
  if(kind!=='impaye'){b.style.cursor='pointer';b.setAttribute('role','button');b.onclick=()=>openOffers(kind==='quota_off'?QUOTA_OFF:'');}
  $('#app').insertBefore(b,$('#app').firstChild);
}
function nav(s){$$('.nav button').forEach(b=>b.classList.toggle('on',b.dataset.nav===s));
  $$('.screen').forEach(x=>x.classList.toggle('on',x.dataset.s===s));
  if(s!=='scan')stopCam();
  if(s==='clients')loadClients();if(s==='stats')loadStats();if(s==='home')loadHome();}
$$('.nav button').forEach(b=>b.onclick=()=>nav(b.dataset.nav));
$$('[data-go]').forEach(b=>b.onclick=()=>nav(b.dataset.go));

function cliRow(c){const rw=c.claim;return `<button class="cli" data-cid="${c.id}"><span class="av">${initials(c.name)}</span>
  <span style="flex:1;min-width:0"><span class="nm">${esc(c.name)}</span><br><span class="mt">${c.visits} visites</span></span>
  ${rw?'<span class="badge">CADEAU</span>':''}<span class="pts"><b>${c.points}</b><span>points</span></span></button>`;}
function esc(s){return (s||'').replace(/[<>&"]/g,m=>({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[m]));}
function bindCli(root){$$('.cli[data-cid]',root||document).forEach(b=>b.onclick=()=>openClient(b.dataset.cid));}

async function loadHome(){
  const r=await api('home');if(!r.ok)return;
  $('#tPts').textContent=r.today.pts;$('#tCli').textContent=r.nClients;$('#tRw').textContent=r.today.rw;
  const g=Math.min(100,Math.round(r.today.pts/r.goal*100));$('#goalFill').style.width=g+'%';$('#goalTxt').textContent=r.today.pts+'/'+r.goal;
  $('#feed').innerHTML=r.feed.map(cliRow).join('')||'<div style="color:var(--faint);font-size:13px;text-align:center;padding:16px">Aucun passage pour l\'instant.</div>';
  bindCli($('#feed'));
  showQuota(r.quota, r.freeMax);
  const dot=$('#inboxDot'); if(dot) dot.style.display=(r.inboxUnread||r.annUnread)?'block':'none';
}
async function openInbox(){
  sheet(`<h3 style="font-size:18px">📣 Annonces Fidelo</h3><div id="annList" style="margin-top:10px">Chargement…</div>
    <h3 style="font-size:18px;margin-top:22px">📨 Messages de vos clients</h3><div id="inboxList" style="margin-top:10px">Chargement…</div>`);
  const [ra,ri]=await Promise.all([api('announcements'),api('inbox')]);
  const dot=$('#inboxDot'); if(dot) dot.style.display='none';
  $('#annList').innerHTML=(ra.ok&&ra.items.length)?ra.items.map(m=>`<div style="padding:10px 0;border-top:1px solid var(--line)">
    <div style="display:flex;justify-content:space-between;gap:8px;font-size:12px;color:var(--muted)"><b style="color:var(--text)">${esc(m.title)}</b><span>${new Date(m.at*1000).toLocaleString('fr-FR',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})}</span></div>
    <div style="font-size:14px;margin-top:4px">${esc(m.body)}</div></div>`).join('')
    :'<div style="color:var(--faint);font-size:13px;text-align:center;padding:16px">Aucune annonce pour l\'instant.</div>';
  if(!ri.ok){$('#inboxList').textContent='Erreur.';return;}
  $('#inboxList').innerHTML=ri.messages.length?ri.messages.map(m=>`<div style="padding:10px 0;border-top:1px solid var(--line)">
    <div style="display:flex;justify-content:space-between;gap:8px;font-size:12px;color:var(--muted)"><b style="color:var(--text)">${esc(m.name)}</b><span>${new Date(m.at*1000).toLocaleString('fr-FR',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'})}</span></div>
    <div style="font-size:14px;margin-top:4px">${esc(m.text)}</div></div>`).join('')
    :'<div style="color:var(--faint);font-size:13px;text-align:center;padding:16px">Aucun message pour l\'instant.</div>';
}
$('#btnInbox').onclick=openInbox;
let cSeq=0;   // la réponse d'une ancienne frappe ne doit pas écraser la plus récente
async function loadClients(){const n=++cSeq,r=await api('clients',{q:$('#cQ').value});if(!r.ok||n!==cSeq)return;
  $('#cList').innerHTML=r.clients.map(cliRow).join('')||'<div style="color:var(--faint);font-size:13px;text-align:center;padding:16px">Aucun client.</div>';bindCli($('#cList'));}
$('#cQ').oninput=()=>loadClients();
function joinUrl(){return location.origin+BASE+'/rejoindre.php?s='+SHOP.join;}
$('#cJoin').onclick=()=>{
  sheet(`<h3 style="font-size:17px;text-align:center">Inscription des clients</h3>
    <p style="text-align:center;font-size:12.5px;color:var(--muted);margin-top:4px">Le client scanne ce code avec son appareil photo, entre son prénom, et reçoit sa carte.</p>
    <div class="qr-box"><img src="${qrURL(joinUrl(),5)}"></div>
    <div style="text-align:center;font-size:11.5px;color:var(--faint);margin-top:8px">Sans scanner : <b class="mono" style="color:var(--text)">${location.host}${BASE}/j/${SHOP.short}</b></div>
    <div style="display:flex;gap:8px;margin-top:12px">
      <a class="btn btn-p" style="flex:1" href="${BASE}/affiche.php?s=${SHOP.join}" target="_blank">🖨️ Imprimer l'affichette</a>
      <button class="btn btn-g" style="flex:1" id="jCopy">Copier le lien</button>
    </div>
    <button class="btn btn-g" style="width:100%;margin-top:8px" onclick="closeSheet()">Fermer</button>`);
  $('#jCopy').onclick=()=>{navigator.clipboard?.writeText(joinUrl()).then(()=>toast('🔗 Lien copié'),()=>toast(joinUrl()));};
};
$('#cAdd').onclick=()=>{sheet(`<h3 style="font-size:18px">Nouveau client</h3>
  <input class="field" id="nName" placeholder="Prénom / nom" style="margin-top:10px">
  <input class="field" id="nTel" placeholder="Téléphone (optionnel)" style="margin-top:8px">
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Date de naissance <span style="font-weight:400;color:var(--faint)">(optionnel — pour le cadeau d'anniversaire 🎂)</span></label>
  <input class="field" id="nBday" type="date">
  <button class="btn btn-p" id="nOk" style="width:100%;margin-top:12px">Créer & afficher le code</button>`);
  $('#nOk').onclick=async()=>{const name=$('#nName').value.trim();if(!name){$('#nName').focus();return;}
    const r=await api('client_add',{name,tel:$('#nTel').value,bday:$('#nBday').value});
    if(r.ok){if(r.existing)toast('Ce client a déjà une carte — la voici');loadClients();showQR(r.client);}
    else if(r.error==='quota')showUpgrade(r.message);
    else toast(errTxt(r));};};

$('#cBlank').onclick=()=>{sheet(`<h3 style="font-size:18px">🖨️ Cartes vierges</h3>
  <p style="font-size:12.5px;color:var(--muted);margin:6px 0 12px">Imprimez un lot de cartes à l'avance, gardez-les au comptoir. Quand vous en remettez une à un client, scannez-la pour l'activer avec son nom — ça compte comme sa première visite.</p>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Combien de cartes ?</label>
  <input class="field" id="bqN" type="number" inputmode="numeric" value="10" min="1" max="200">
  <button class="btn btn-p" id="bqOk" style="width:100%;margin-top:12px">Générer & imprimer</button>`);
  $('#bqOk').onclick=async()=>{
    const n=Math.max(1,Math.min(200,parseInt($('#bqN').value)||0));
    $('#bqOk').disabled=true;                                          // deux appuis = deux lots
    const r=await api('blank_batch',{n});
    if(!r.ok){$('#bqOk').disabled=false;if(r.error==='quota'){closeSheet();showUpgrade(r.message);}else toast(errTxt(r));return;}
    loadHome();
    /* Un vrai lien : Safari bloque les fenêtres ouvertes après une attente réseau. */
    const nb=r.cards.length,u=BASE+'/cartesvierges.php?ids='+encodeURIComponent(r.cards.map(c=>c.card).join(','));
    sheet(`<h3 style="font-size:18px">✓ ${nb} carte${nb>1?'s':''} prête${nb>1?'s':''}</h3>
      ${nb<n?`<p style="font-size:12.5px;color:#ffb020;margin:6px 0 0">Limité à ${nb} : c'est le nombre de places qui vous restent pendant le mois offert.</p>`:''}
      <p style="font-size:12.5px;color:var(--muted);margin:6px 0 12px">Ouvrez la planche pour l'imprimer.</p>
      <a class="btn btn-p" style="width:100%" href="${esc(u)}" target="_blank" rel="noopener">🖨️ Ouvrir la planche à imprimer</a>
      <button class="btn btn-g" style="width:100%;margin-top:8px" onclick="closeSheet()">Fermer</button>`);
  };};

/* fiche client */
let sheetDe=null;   // bouton à retrouver au clavier après fermeture
function sheet(h){
  const s=$('#sheet'),c=$('#sheetC');
  if(!s.classList.contains('on'))sheetDe=document.activeElement;
  c.innerHTML=h;s.classList.add('on');c.scrollTop=0;
  const t=c.querySelector('h3');if(t)c.setAttribute('aria-label',t.textContent.trim());
  c.querySelectorAll('label:not([for])').forEach(l=>{if(l.querySelector('input,select,textarea'))return;   // étiquette placée avant son champ
    const n=l.nextElementSibling,f=n&&(n.matches('input,select,textarea')?n:n.querySelector('input,select,textarea'));if(f&&f.id)l.htmlFor=f.id;});
  fondInerte(true);c.focus({preventScroll:true});}
function fondInerte(v){[...$('#app').children].forEach(x=>{if(x.id!=='sheet')x.inert=v;});}
function closeSheet(){const s=$('#sheet');if(!s.classList.contains('on'))return;s.classList.remove('on');fondInerte(false);
  if(sheetDe&&sheetDe.isConnected)sheetDe.focus({preventScroll:true});sheetDe=null;}
$('#sheet').onclick=e=>{if(e.target.id==='sheet')closeSheet();};
addEventListener('keydown',e=>{if(e.key==='Escape')closeSheet();});

/* « Nos offres » : accès permanent aux formules (bouton étoile de l'en-tête).
   Aussi ouvert automatiquement à 20 clients ou à la fin du mois offert. */
const OFFRES=[
  {k:'mensuel',t:'Mensuel',p:'29 €',u:'/ mois',d:'Prélevé automatiquement chaque mois par carte. Sans engagement, résiliable à tout moment.'},
  {k:'annuel',t:'Annuel',p:'250 €',u:'/ an',d:'Plus de 3 mois offerts. Renouvelé automatiquement chaque année, résiliable à tout moment.',best:1},
  {k:'avie',t:'À vie',p:'525 €',u:'une seule fois',d:'Payé une fois, illimité pour toujours.'}];
const PLAN_NOM={decouverte:'Mois offert',mensuel:'Mensuel',annuel:'Annuel',avie:'À vie'};
function openOffers(msg){
  const pl=SHOP.plan||'decouverte', abo=pl==='mensuel'||pl==='annuel', ap=SHOP.billing==='apple'&&pl!=='decouverte', gp=ap||(SHOP.billing==='gplay'&&pl!=='decouverte');
  const etat=pl==='decouverte'
    ? (SHOP.essai?`Offert jusqu'au <b>${finMois()}</b>, puis une formule au choix.`:SHOP.alert==='quota_off'?'Terminé. Choisissez une formule pour reprendre.':`Jusqu'au <b>${finMois()}</b>, ${PLAN_MAX} clients au maximum. Ensuite, une formule au choix.`)
    : (pl==='avie'?'Clients illimités, pour toujours. Merci ! 💚':'Clients illimités.');
  const avant=['Clients illimités','Cartes Apple et Google Wallet','Messages & notifications','Menu, parrainage, NFC','Support prioritaire'];
  const carte=o=>{const cur=o.k===pl;
    const peut=!gp&&!cur&&pl!=='avie'&&(!abo||o.k==='avie');
    return `<div class="ofr${o.best?' best':''}${cur?' cur':''}">
      ${o.best&&!cur?'<span class="ofb">Le plus avantageux</span>':''}${cur?'<span class="ofb">Votre formule</span>':''}
      <div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px">
        <b style="font-size:16px">${o.t}</b><span><b class="ofp">${o.p}</b> <small style="color:var(--muted)">${o.u}</small></span></div>
      <div style="font-size:12.5px;color:var(--muted);margin-top:4px">${o.d}</div>
      ${peut?`<button class="btn ${o.best?'btn-p':'btn-g'} upP" data-plan="${o.k}" style="width:100%;margin-top:10px">${o.k==='avie'&&abo?'Passer à vie':'Choisir '+o.t}</button>`:''}
    </div>`;};
  sheet(`<style>.ofr{position:relative;border:1px solid var(--line);border-radius:16px;padding:14px;margin-top:12px;background:var(--card)}
    .ofr.best{border-color:var(--em)}.ofr.cur{border-color:var(--em);background:rgba(0,214,79,.07)}
    .ofb{position:absolute;top:-9px;right:12px;background:var(--em);color:#000;font-size:10.5px;font-weight:700;padding:2px 9px;border-radius:99px}
    .ofp{font-size:20px;font-family:var(--disp)}.ofl{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}
    .ofl span{font-size:11.5px;padding:5px 10px;border-radius:99px;background:rgba(0,214,79,.1);color:var(--text)}</style>
    <h3 style="font-size:20px">Nos offres</h3>
    ${msg?`<p style="font-size:13px;color:#ffb020;margin-top:6px">${esc(msg)}</p>`:''}
    <div style="margin-top:10px;padding:12px 14px;border-radius:14px;background:rgba(255,255,255,.06);border:1px solid var(--line)">
      <div style="font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted)">Formule actuelle</div>
      <div style="font-weight:700;font-size:16px;margin-top:2px">${PLAN_NOM[pl]||esc(pl)}</div>
      <div style="font-size:12.5px;color:var(--muted);margin-top:3px">${etat}</div></div>
    ${gp?`<div style="margin-top:10px;font-size:13px;padding:12px 14px;border-radius:14px;border:1px solid var(--line)">${ap?'Votre formule a été prise dans <b>l\'app iPhone</b> : modification ou résiliation dans Réglages → votre nom → Abonnements.':'Votre abonnement est géré sur <b>Google Play</b> : modification ou résiliation depuis le Play Store → Paiements et abonnements.'}</div>`:''}
    <div class="ofl">${avant.map(a=>`<span>✓ ${a}</span>`).join('')}</div>
    ${OFFRES.map(carte).join('')}
    ${!gp&&SHOP.portal?`<button class="btn btn-g" id="ofPortal" style="width:100%;margin-top:12px">Gérer mon abonnement · factures</button>`:''}
    <div id="upMsg" style="font-size:12.5px;color:var(--faint);margin-top:10px;text-align:center">Paiement sécurisé par Stripe</div>
    <button class="btn btn-g" style="width:100%;margin-top:8px" onclick="closeSheet()">Fermer</button>`);
  $$('.upP').forEach(b=>b.onclick=async()=>{
    $('#upMsg').textContent='Redirection vers le paiement…';$$('.upP').forEach(x=>x.disabled=true);
    const r=await api('stripe_checkout',{plan:b.dataset.plan});
    if(r.ok&&r.url){location.href=r.url;return;}
    $$('.upP').forEach(x=>x.disabled=false);
    $('#upMsg').textContent={stripe_off:'Paiement pas encore configuré — contactez-nous.',gplay:'Abonnement géré sur Google Play.',apple:'Abonnement géré dans l\'App Store.',
      deja:'Vous avez déjà la formule à vie.',portal_needed:'Changez de rythme depuis « Gérer mon abonnement ».'}[r.error]||ERR[r.error]||'Erreur, réessayez.';
  });
  const po=$('#ofPortal'); if(po)po.onclick=async()=>{
    $('#upMsg').textContent='Ouverture…';
    const r=await api('stripe_portal',{});
    if(r.ok&&r.url)location.href=r.url; else $('#upMsg').textContent='Portail indisponible pour le moment — contactez-nous.';
  };
}
function showUpgrade(msg){openOffers(msg||'Le mois offert va jusqu\'à '+PLAN_MAX+' clients. Choisissez une formule pour continuer, vos clients actuels restent intacts.');}
$('#btnOffers').onclick=()=>openOffers();
async function openClient(cid){const r=await api('client_get',{cid});if(!r.ok){toast(errTxt(r));return;}const c=r.client;
  const nx=c.next,prog=nx?Math.round(c.points/nx.pts*100):100;
  const rws=[...(SHOP.rewards||[])].sort((a,b)=>a.pts-b.pts);
  const rwHtml=rws.map(x=>{const ok=c.points>=x.pts;
    return `<div class="rwl ${ok?'ok':'lock'}"><div class="rp">${x.pts}<small>PTS</small></div>
      <div style="flex:1;min-width:0"><div class="rt">${esc(x.t)}</div></div>
      ${ok?`<button class="btn btn-gold rmt" data-pts="${x.pts}" data-t="${esc(x.t)}" style="padding:8px 13px;font-size:13px">Remettre</button>`
          :`<span class="rlk">encore ${x.pts-c.points} pt${(x.pts-c.points)>1?'s':''}</span>`}</div>`;}).join('');
  sheet(`<div style="display:flex;align-items:center;gap:12px"><span class="av" style="width:46px;height:46px;border-radius:12px;background:var(--me);color:var(--em-d);display:grid;place-items:center;font-weight:600;font-size:17px">${initials(c.name)}</span>
    <div style="flex:1"><div style="font-family:var(--disp);font-weight:600;font-size:18px">${esc(c.name)}</div><div class="mono" style="font-size:11px;color:var(--faint)">${esc(c.tel)} · ${c.visits} visites</div></div>
    <div style="text-align:right"><div class="mono" style="font-size:26px;color:var(--em);font-weight:600;line-height:1">${c.points}</div><div style="font-size:9px;color:var(--faint)">POINTS</div></div></div>
    <div style="margin-top:12px;font-size:12px;color:var(--muted);display:flex;justify-content:space-between"><span>${nx?('Prochain palier : '+esc(nx.t)):'Palier max 🎉'}</span><span class="mono">${nx?(c.points+'/'+nx.pts):''}</span></div>
    <div class="goalbar"><i style="width:${prog}%"></i></div>
    <div style="display:flex;gap:8px;margin-top:14px"><button class="btn btn-p" id="ap" style="flex:1">+1 point</button><button class="btn btn-g" id="sq" style="flex:1">Code à scanner</button></div>
    <div style="display:flex;gap:8px;margin-top:8px"><button class="btn btn-g" id="undo" style="flex:1">− Annuler un point</button><button class="btn btn-g" id="mycard" style="flex:1">🪪 Sa carte</button></div>
    <div style="display:flex;gap:8px;margin-top:8px"><button class="btn btn-g" id="cedit" style="flex:1">✏️ Modifier</button><button class="btn btn-g" id="cdel" style="flex:1;color:#ff5a4f">🗑 Supprimer</button></div>
    <div style="font-size:12px;color:var(--muted);margin:16px 2px 8px;font-weight:600">Récompenses <span style="color:var(--faint);font-weight:400">— le client choisit, ou continue à cumuler</span></div>
    <div class="rwlist">${rwHtml}</div>`);
  $('#ap').onclick=()=>{closeSheet();addPoint({cid:c.id});};
  $('#sq').onclick=()=>showQR(c);
  $('#undo').onclick=async()=>{if(c.points<1){toast('Aucun point à annuler');return;}
    if(!confirm('Retirer 1 point à '+c.name+' ?'))return;
    const x=await api('adjust',{cid:c.id,delta:-1});if(x.ok){toast('− 1 point ('+x.client.points+' pts)');openClient(c.id);loadHome();}else toast(errTxt(x));};
  $('#mycard').onclick=()=>showCustomerCard(c);
  $('#cedit').onclick=()=>editClient(c);
  $('#cdel').onclick=async()=>{
    if(!confirm('Supprimer '+c.name+' ?\n\nSa carte ne marchera plus. Vous pouvez le restaurer pendant 30 jours (Réglages → Corbeille), ensuite ses '+c.points+' point(s) sont effacés.'))return;
    const x=await api('client_del',{cid:c.id});
    if(x.ok){toast('Client supprimé');closeSheet();loadHome();if($('.screen[data-s=clients]').classList.contains('on'))loadClients();}
    else toast(errTxt(x));};
  $$('.rmt').forEach(b=>b.onclick=async()=>{
    if(!confirm('Remettre « '+b.dataset.t+' » à '+c.name+' ? '+b.dataset.pts+' points seront déduits.'))return;
    const x=await api('redeem',{cid:c.id,rw:b.dataset.pts,t:b.dataset.t});
    if(x.ok){toast('🎁 « '+x.reward.t+' » remise — reste '+x.client.points+' pts');closeSheet();loadHome();if($('.screen[data-s=clients]').classList.contains('on'))loadClients();}
    else toast(x.error==='insufficient'?'Points insuffisants':errTxt(x));});}
function editClient(c){
  sheet(`<h3 style="font-size:18px">✏️ Modifier la fiche</h3>
    <p style="font-size:12.5px;color:var(--muted);margin:6px 0 10px">Corrigez le nom ou le téléphone. Les points ne changent pas.</p>
    <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Nom du client</label>
    <input class="field" id="ceName" maxlength="50" value="${esc(c.name)}">
    <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Téléphone</label>
    <input class="field" id="ceTel" maxlength="30" inputmode="tel" value="${c.tel==='—'?'':esc(c.tel)}">
    <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Date de naissance <span style="font-weight:400;color:var(--faint)">(optionnel — pour le cadeau d'anniversaire 🎂)</span></label>
    <input class="field" id="ceBday" type="date" value="${c.bday?('2000-'+c.bday):''}">
    <button class="btn btn-p" id="ceOk" style="width:100%;margin-top:14px">Enregistrer</button>`);
  $('#ceOk').onclick=async()=>{
    const name=$('#ceName').value.trim();
    if(!name){$('#ceName').focus();return;}
    const x=await api('client_edit',{cid:c.id,name,tel:$('#ceTel').value.trim(),bday:$('#ceBday').value});
    if(x.ok){toast('✓ Fiche mise à jour');openClient(c.id);loadHome();
      if($('.screen[data-s=clients]').classList.contains('on'))loadClients();}
    else toast(errTxt(x));};
}
function showQR(c){sheet(`<h3 style="font-size:17px;text-align:center">Code de ${esc(c.name)}</h3>
  <p style="text-align:center;font-size:12px;color:var(--muted);margin-top:4px">Le client le présente, vous le scannez.</p>
  <div class="qr-box"><img src="${qrURL('FIDELO:'+c.card,5)}"></div>
  <div class="mono" style="text-align:center;font-size:11px;color:var(--faint);margin-top:8px">FIDELO:${c.card}</div>
  <button class="btn btn-g" style="width:100%;margin-top:12px" onclick="closeSheet()">Fermer</button>`);}
function cardUrl(c){return location.origin+BASE+'/carte.php?c='+c.card;}
function showCustomerCard(c){
  sheet(`<h3 style="font-size:17px;text-align:center">Carte de ${esc(c.name)}</h3>
    <p style="text-align:center;font-size:12px;color:var(--muted);margin-top:4px">Le client scanne pour ouvrir SA carte sur son téléphone (utile s'il l'a perdue, ou pour l'imprimer sur une carte physique).</p>
    <div class="qr-box"><img src="${qrURL(cardUrl(c),5)}"></div>
    <div style="text-align:center;font-size:11px;color:var(--faint);margin-top:8px" class="mono">${location.host}${BASE}/carte.php?c=${c.card}</div>
    <div style="display:flex;gap:8px;margin-top:12px">
      <a class="btn btn-p" style="flex:1" href="${BASE}/carteimp.php?c=${c.card}" target="_blank">🖨️ Imprimer sa carte</a>
      <button class="btn btn-g" style="flex:1" onclick="navigator.clipboard?.writeText('${cardUrl(c)}').then(()=>toast('🔗 Lien copié'))">Copier le lien</button>
    </div>
    <button class="btn btn-g" style="width:100%;margin-top:8px" onclick="closeSheet()">Fermer</button>`);}

/* --- file d'attente hors-ligne : si le réseau tombe, le scan est mémorisé
   et crédité automatiquement au retour de la connexion --- */
function qGet(){try{return JSON.parse(localStorage.getItem('fidelo_q')||'[]');}catch(e){return[];}}
function qSet(a){try{localStorage.setItem('fidelo_q',JSON.stringify(a));}catch(e){}}
function qBadge(){const n=qGet().length;const b=$('#qBadge');if(b)b.textContent=n?('⏳ '+n+' en attente'):'';}
const qCle=q=>q.card||('#'+q.cid);
let qEnvoi=false;
async function flushQueue(){
  const Q=qGet();if(qEnvoi||!Q.length||!SHOP)return;qEnvoi=true;const rest=[],vus=new Set();let done=0,perdus=0,stop=false;
  for(const it of Q){
    if(stop||(it.sid&&it.sid!==(SHOP&&SHOP.id))){rest.push(it);continue;}      // scan d'un AUTRE commerce sur ce poste
    const {sid,at,...d}=it;
    /* Deux passages espacés, renvoyés ensemble : le serveur y verrait un double scan
       (les vrais doubles, eux, sont écartés à la mise en attente). */
    if(vus.has(qCle(it)))d.force='1';
    const r=await api('add_point',d);
    if(['net','auth','csrf','ratelimit','expired','suspended'].includes(r.error)){rest.push(it);stop=true;continue;}   // rien à voir avec la carte : on garde
    vus.add(qCle(it));if(r.ok)done++;else if(r.error!=='recent')perdus++;}
  qSet([...rest,...qGet().slice(Q.length)]);qBadge();qEnvoi=false;             // + les scans arrivés pendant l'envoi
  if(done||perdus)toast((done?'✓ '+done+' point(s) en attente crédité(s)':'')+(done&&perdus?' · ':'')+(perdus?perdus+' carte(s) non reconnue(s)':''));
  if(done)loadHome();
}
addEventListener('online',flushQueue);
async function addPoint(q){
  const r=await api('add_point',q);
  if(r.error==='net'){const Q=qGet(),sid=SHOP?SHOP.id:'',at=Date.now();
    if(!q.force&&Q.some(x=>x.sid===sid&&qCle(x)===qCle(q)&&at-(x.at||0)<90000)){toast('⏳ Déjà mémorisé il y a un instant');return;}
    Q.push({...q,sid,at});qSet(Q);qBadge();toast('⏳ Hors ligne — sera crédité au retour du réseau');return;}
  /* Le même client vient d'être crédité il y a quelques secondes : on demande
     confirmation plutôt que de doubler son point sans rien dire. */
  if(r.error==='recent'){
    const c=r.client, s=r.seconds;
    sheet(`<h3 style="font-size:18px">⏱️ Déjà crédité</h3>
      <p style="font-size:13.5px;color:var(--muted);margin:8px 0 2px">
        <b>${esc(c.name)}</b> a reçu un point il y a ${s<60?s+' seconde'+(s>1?'s':''):'moins de 2 minutes'}.
        Il a ${c.points} point${c.points>1?'s':''}.</p>
      <p style="font-size:12.5px;color:var(--faint);margin-top:8px">C'est souvent un double scan : deux personnes ont scanné, ou l'écran a été touché deux fois.</p>
      <div style="display:flex;gap:8px;margin-top:14px">
        <button class="btn btn-g" id="rcN" style="flex:1">Annuler</button>
        <button class="btn btn-p" id="rcY" style="flex:1">Créditer quand même</button></div>`);
    $('#rcN').onclick=closeSheet;
    $('#rcY').onclick=()=>{closeSheet();addPoint(Object.assign({},q,{force:'1'}));};
    return;
  }
  /* Carte pré-imprimée pas encore remise à un client : on demande son nom
     au lieu de créditer un point à une carte anonyme. */
  if(r.error==='blank'){
    const card=r.card;
    sheet(`<h3 style="font-size:18px">🆕 Nouvelle carte</h3>
      <p style="font-size:12.5px;color:var(--muted);margin:6px 0 12px">Cette carte vient du stock pré-imprimé. Entrez le nom du client pour l'activer — ça comptera comme sa première visite.</p>
      <input class="field" id="baName" placeholder="Prénom / nom">
      <input class="field" id="baTel" placeholder="Téléphone (optionnel)" style="margin-top:8px">
      <button class="btn btn-p" id="baOk" style="width:100%;margin-top:12px">Activer la carte</button>`);
    $('#baName').focus();
    $('#baOk').onclick=async()=>{
      const name=$('#baName').value.trim();if(!name){$('#baName').focus();return;}
      const x=await api('blank_activate',{card,name,tel:$('#baTel').value});
      if(x.ok){closeSheet();toast('✓ Carte activée pour '+x.client.name);loadHome();
        if($('.screen[data-s=clients]').classList.contains('on'))loadClients();}
      else if(x.error==='quota'){closeSheet();showUpgrade(x.message);}
      else toast(errTxt(x));
    };
    return;
  }
  if(!r.ok){toast(r.error==='notfound'?'Code inconnu dans votre commerce':errTxt(r));return;}
  $('#ptA').classList.add('on');
  setTimeout(()=>{$('#ptA').classList.remove('on');
    if(r.unlocked)toast('🎉 '+r.client.name+' débloque : '+r.unlocked.t);
    else toast('✓ +1 point pour '+r.client.name+' ('+r.client.points+' pts)');
    loadHome();if($('.screen[data-s=clients]').classList.contains('on'))loadClients();},700);
}

/* SCANNER */
let stream=null,raf=null,vfc=null,scanning=false,warned=false,frames=0,errs=0;const cam=$('#cam'),cv=document.createElement('canvas');
$('#camBtn').onclick=()=>{scanning?stopCam():startCam();};
async function getStream(){
  try{return await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false});}
  catch(e){return await navigator.mediaDevices.getUserMedia({video:true,audio:false});}
}
async function startCam(){
  stopCam();warned=false;frames=0;errs=0;
  if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia){$('#camHint').textContent='Caméra non supportée — utilisez « Saisir un code »';return;}
  if(typeof jsQR!=='function'){$('#camHint').textContent='⚠️ Lecteur QR non chargé — rechargez la page';toast('Lecteur QR indisponible. Rechargez la page.');return;}
  $('#camBtn').textContent='…';$('#camHint').textContent='Démarrage de la caméra…';
  try{
    stream=await getStream();
    cam.setAttribute('playsinline','');cam.setAttribute('muted','');cam.muted=true;cam.srcObject=stream;
    await new Promise(r=>{if(cam.readyState>=1)return r();cam.onloadedmetadata=()=>r();setTimeout(r,1200);});
    await cam.play().catch(()=>{});
    scanning=true;$('#camBtn').textContent='Arrêter';$('#camHint').textContent='Centrez le QR du client dans le cadre';
    schedule();
  }catch(e){
    scanning=false;stream=null;$('#camBtn').textContent='Réessayer la caméra';
    $('#camHint').textContent='Caméra refusée — autorisez-la, ou « Saisir un code »';
    toast('Autorisez la caméra (réglages du navigateur), ou saisissez le code.');
  }
}
function stopCam(){scanning=false;if(raf)cancelAnimationFrame(raf);raf=null;if(vfc&&cam.cancelVideoFrameCallback){try{cam.cancelVideoFrameCallback(vfc);}catch(e){}}vfc=null;if(stream){try{stream.getTracks().forEach(t=>t.stop());}catch(e){}stream=null;}try{cam.srcObject=null;}catch(e){}const b=$('#camBtn');if(b)b.textContent='Démarrer la caméra';}
function schedule(){
  if(!scanning)return;
  if(cam.requestVideoFrameCallback){vfc=cam.requestVideoFrameCallback(()=>tick());}
  else{raf=requestAnimationFrame(tick);}
}
/* Lecture d'une image : on alterne carré central (net, rapide) et image
   entière (rattrape un QR décentré). jsQR 1.4 plante avec 'onlyInvert' :
   on utilise 'attemptBoth', qui lit les QR normaux ET inversés sans erreur. */
function readFrame(useCrop){
  const vw=cam.videoWidth,vh=cam.videoHeight;
  if(!vw||!vh)return null;
  let sx=0,sy=0,sw=vw,sh=vh,w,h;
  if(useCrop){const side=Math.min(vw,vh);sx=(vw-side)/2;sy=(vh-side)/2;sw=sh=side;w=h=Math.min(512,side);}
  else{const k=Math.min(1,560/Math.max(vw,vh));w=Math.round(vw*k);h=Math.round(vh*k);}
  cv.width=w;cv.height=h;
  const x=cv.getContext('2d',{willReadFrequently:true});
  x.drawImage(cam,sx,sy,sw,sh,0,0,w,h);
  const img=x.getImageData(0,0,w,h);
  return jsQR(img.data,w,h,{inversionAttempts:'attemptBoth'});
}
function tick(){
  if(!scanning)return;
  frames++;
  if(cam.readyState>=2&&cam.videoWidth){
    try{
      const code=readFrame(frames%2===0);
      if(code&&code.data){errs=0;onScan(code.data);return;}
      errs=0;
    }catch(err){
      /* une image illisible ne doit JAMAIS tuer le scanner : on continue */
      errs++;
      if(errs===45){$('#camHint').textContent='Lecture difficile — rapprochez le QR, plus de lumière';}
      if(errs>400){scanning=false;$('#camHint').textContent='Lecteur en erreur — utilisez « Saisir un code »';
        $('#camBtn').textContent='Réessayer la caméra';return;}
    }
    if(frames===150&&errs===0)$('#camHint').textContent='Rapprochez le QR du cadre (20-25 cm)';
  }
  schedule();
}
function onScan(data){
  data=(data||'').trim();
  if(!/^FIDELO:/i.test(data)){ $('#camHint').textContent='Visez le QR de la carte du client 🎫'; schedule(); return; }
  if(navigator.vibrate)navigator.vibrate(60);
  stopCam();addPoint({card:data.slice(7)});
}
$('#simBtn').onclick=()=>{sheet(`<h3 style="font-size:17px">Saisir un code</h3>
  <p style="font-size:12px;color:var(--muted);margin-top:4px">Le code figure sous le QR du client (FIDELO:…).</p>
  <input class="field" id="mCode" placeholder="FIDELO:XXXXXXXX" style="margin-top:10px">
  <button class="btn btn-p" id="mOk" style="width:100%;margin-top:10px">Valider +1</button>`);
  $('#mOk').onclick=()=>{let v=$('#mCode').value.trim();if(v.startsWith('FIDELO:'))v=v.slice(7);if(!v)return;closeSheet();addPoint({card:v});};};

/* RÉCOMPENSES */
let RW=[];
function renderRewards(){RW=JSON.parse(JSON.stringify(SHOP.rewards||[]));drawRw();}
function drawRw(){$('#rwList').innerHTML=RW.map((r,i)=>`<div class="rw-e"><div class="p"><input class="field" type="number" min="1" value="${r.pts}" data-p="${i}"></div>
  <div class="m"><input class="field" value="${esc(r.t)}" placeholder="Récompense" data-t="${i}"></div>
  <button class="del" data-d="${i}"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/></svg></button></div>`).join('');
  $$('#rwList [data-p]').forEach(x=>x.oninput=()=>RW[+x.dataset.p].pts=Math.max(1,+x.value||1));
  $$('#rwList [data-t]').forEach(x=>x.oninput=()=>RW[+x.dataset.t].t=x.value);
  $$('#rwList [data-d]').forEach(b=>b.onclick=()=>{RW.splice(+b.dataset.d,1);drawRw();});}
$('#rwAdd').onclick=()=>{RW.push({pts:(RW.length?RW[RW.length-1].pts:0)+5,t:'Nouvelle récompense',d:''});drawRw();};
$('#rwSave').onclick=async()=>{const r=await api('rewards_set',{rewards:JSON.stringify(RW)});if(r.ok){SHOP.rewards=r.rewards;renderRewards();toast('✓ Récompenses enregistrées');}else toast(r.error==='empty'?'Gardez au moins une récompense':errTxt(r));};

/* STATS */
/* ---- Bilan du mois + relance automatique (relance.php) ---- */
async function loadBilan(){const r=await api('bilan');if(!r.ok)return;const c=r.cur;
  $('#bilanT').textContent='Bilan de '+c.mois;
  $('#bilanG').innerHTML=[[c.visites,'passages',1],[c.nouveaux,'nouveaux clients'],[c.retours,'revenus grâce à la relance'],[c.avis,'avis Google ouverts']]
    .map(x=>`<div class="${x[2]?'hi':''}"><b>${x[0]}</b><span>${x[1]}</span></div>`).join('');
  $('#bilanL').textContent=r.wb.on?('💚 Relance auto active : clients absents depuis '+r.wb.days+' jours'+(r.wb.gift?' (+'+r.wb.gift+' pt'+(r.wb.gift>1?'s':'')+' cadeau)':'')+(r.wbPending?' · '+r.wbPending+' à relancer au prochain passage':'')+'.'):'Relance auto désactivée.';
}
async function openBilan(){
  const r=await api('bilan');if(!r.ok){toast('Erreur');return;}const w=r.wb,p=r.prev;
  sheet(`<h3>💚 Relance auto & bilan</h3>
  <p style="font-size:13px;color:var(--muted);margin:6px 0 4px">Un client qui ne revient plus reçoit automatiquement un message sur sa carte (et une notification s'il les a acceptées), avec un petit cadeau pour le faire revenir. Une seule fois par absence.</p>
  <label style="display:flex;gap:9px;align-items:center;margin-top:12px;font-size:13.5px;font-weight:600;cursor:pointer"><input type="checkbox" id="wbOn" style="width:18px;height:18px" ${w.on?'checked':''}> Relancer automatiquement les clients absents</label>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">Absents depuis</label>
  <select class="field" id="wbDays">${[21,30,45,60].map(n=>`<option value="${n}" ${w.days===n?'selected':''}>${n} jours</option>`).join('')}</select>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">Cadeau pour revenir</label>
  <select class="field" id="wbGift">${[0,1,2,3].map(n=>`<option value="${n}" ${w.gift===n?'selected':''}>${n?n+' point'+(n>1?'s':'')+' offert'+(n>1?'s':''):'Aucun (message seul)'}</option>`).join('')}</select>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">Message <span style="font-weight:400;color:var(--faint)">(facultatif — {prenom}, {commerce})</span></label>
  <textarea class="field" id="wbMsg" rows="2" maxlength="160" placeholder="Vous nous manquez{prenom} ! Repassez nous voir chez {commerce}.">${esc(w.msg||'')}</textarea>
  <div style="font-size:11.5px;color:var(--faint);margin-top:5px">Le cadeau est ajouté automatiquement à la fin du message.</div>
  <div style="border-top:1px solid var(--line);margin:16px 0 12px"></div>
  <label style="display:flex;gap:9px;align-items:center;font-size:13.5px;font-weight:600;cursor:pointer"><input type="checkbox" id="repOn" style="width:18px;height:18px" ${r.repOn?'checked':''}> 📊 Recevoir mon bilan chaque 1er du mois par e-mail</label>
  <div style="font-size:12.5px;color:var(--muted);margin-top:8px">Mois dernier (${esc(p.mois)}) : <b>${p.visites}</b> passages · <b>${p.nouveaux}</b> nouveaux · <b>${p.retours}</b> revenus grâce à la relance.</div>
  <button class="btn btn-p" id="wbOk" style="width:100%;margin-top:14px">Enregistrer</button>
  <button class="btn btn-g" id="repNow" style="width:100%;margin-top:8px">📧 Recevoir le bilan du mois maintenant</button>`);
  $('#wbOk').onclick=async()=>{const x=await api('settings_set',{wbOn:$('#wbOn').checked?'1':'0',wbDays:$('#wbDays').value,wbGift:$('#wbGift').value,wbMsg:$('#wbMsg').value.trim(),repOn:$('#repOn').checked?'1':'0'});
    if(x.ok){SHOP=x.shop;toast('✓ Enregistré');closeSheet();loadBilan();}else toast(errTxt(x));};
  $('#repNow').onclick=async()=>{const b=$('#repNow');b.disabled=true;const x=await api('bilan_mail',{});b.disabled=false;
    toast(x.ok?'📧 Bilan envoyé à '+x.to:(x.error==='rate'?'Déjà envoyé — réessayez dans une heure.':'Envoi impossible pour le moment.'));};
}
$('#bilanCfg').onclick=openBilan;
async function loadStats(){loadBilan();const r=await api('stats');if(!r.ok)return;
  $('#kActive').textContent=r.active;$('#kTotal').textContent=r.nClients;
  drawChart(r.series);
  const seg=[['Champions',r.seg.champions,'var(--or)'],['Fidèles',r.seg.fideles,'var(--em)'],['Nouveaux',r.seg.nouveaux,'var(--em-l)'],['Endormis',r.seg.endormis,'var(--warn)']];
  const tot=seg.reduce((a,b)=>a+b[1],0)||1;
  $('#segbar').innerHTML=seg.map(s=>`<i style="flex:${s[1]||0.001};background:${s[2]}"></i>`).join('');
  $('#seglist').innerHTML=seg.map(s=>`<div class="seg-i"><span class="d" style="background:${s[2]}"></span><span>${s[0]}</span><span class="c">${s[1]}</span></div>`).join('');
  $('#sleepers').innerHTML=r.sleepers.length?r.sleepers.map(s=>`<div class="slp" data-sid="${s.id}"><span class="av">${initials(s.name)}</span><div><div class="nm">${esc(s.name)}</div><div class="mt">${esc(s.tel)} · ${s.points} pts</div></div><span class="days">💤 ${s.days} j</span><button class="rel" data-rel="${s.id}">Relancer</button></div>`).join('')
    :'<div style="color:rgba(238,247,242,.6);font-size:13px;text-align:center;padding:14px">Aucun client endormi ✓</div>';
  $$('#sleepers [data-rel]').forEach(b=>b.onclick=async()=>{const x=await api('relance',{cid:b.dataset.rel});if(!x.ok){toast(x.error==='deja'?'Déjà relancé aujourd\'hui':errTxt(x));return;}const el=b.closest('.slp');el.classList.add('done');b.textContent='✓ Relancé';toast(x.push?'🔔 Message envoyé sur sa carte + notification':'💬 Message déposé sur sa carte (il le verra à sa prochaine ouverture)');});
  $('#top').innerHTML=r.top.map((c,i)=>`<div class="cli" style="cursor:default"><span class="av" style="background:${i<3?'var(--or)':'var(--me)'};color:${i<3?'#000000':'var(--em-d)'}">${i+1}</span><span style="flex:1"><span class="nm">${esc(c.name)}</span><br><span class="mt">${c.visits} visites</span></span><span class="pts"><b>${c.points}</b><span>PTS</span></span></div>`).join('');
}
function drawChart(s){const W=680,H=200,PL=36,PR=12,PT=12,PB=28,data=s.pts,n=data.length,max=Math.max(5,Math.ceil(Math.max(...data)/5)*5);
  const x=i=>PL+i*((W-PL-PR)/(n-1||1)),y=v=>(H-PB)-(v/max)*((H-PB)-PT);
  const gy=[0,.5,1].map(f=>({v:Math.round(max*f),yy:(H-PB)-f*((H-PB)-PT)}));
  const line=data.map((v,i)=>`${i?'L':'M'}${x(i).toFixed(1)} ${y(v).toFixed(1)}`).join(' ');
  const area=`M${x(0)} ${H-PB} `+data.map((v,i)=>`L${x(i).toFixed(1)} ${y(v).toFixed(1)}`).join(' ')+` L${x(n-1)} ${H-PB} Z`;
  $('#chart').innerHTML=`<svg viewBox="0 0 ${W} ${H}"><defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--em)" stop-opacity=".26"/><stop offset="1" stop-color="var(--em)" stop-opacity="0"/></linearGradient></defs>
    ${gy.map(g=>`<line x1="${PL}" x2="${W-PR}" y1="${g.yy}" y2="${g.yy}" stroke="var(--grid)"/><text x="${PL-8}" y="${g.yy+4}" text-anchor="end" font-size="11" fill="var(--faint)" font-family="var(--mono)">${g.v}</text>`).join('')}
    <path d="${area}" fill="url(#g)"/><path d="${line}" fill="none" stroke="var(--em)" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round"/>
    ${data.map((v,i)=>`<text x="${x(i)}" y="${H-10}" text-anchor="middle" font-size="10" fill="var(--faint)" font-family="var(--mono)">${s.xl[i]}</text>`).join('')}
    <circle cx="${x(n-1)}" cy="${y(data[n-1])}" r="4.5" fill="var(--em)" stroke="var(--card)" stroke-width="2.5"/></svg>`;}

/* Boutique sur Google (Réglages) : recherche via lieu.php (le serveur garde
   les résultats en session), puis place_set avec le seul placeId choisi. */
const PL_BOX='padding:11px 13px;border-radius:12px;background:var(--card);border:1.5px solid var(--line);font-size:13.5px';
function placeHtml(){
  if(SHOP.placeId)return `<div style="${PL_BOX};display:flex;gap:10px;align-items:center;border-color:var(--em)">
    <span style="flex:1;min-width:0"><b style="display:block">✓ Trouvée sur Google</b><span style="color:var(--muted);font-size:12.5px">${esc(SHOP.address||'')}</span></span>
    <button class="link" id="plChange" style="color:var(--em);font-weight:600">Modifier</button></div>`;
  return `<div style="display:flex;gap:8px"><input class="field" id="plQ" placeholder="Nom de la boutique + ville" value="${esc(SHOP.name+(SHOP.city?' '+SHOP.city:''))}" style="flex:1">
    <button class="btn btn-g" id="plGo" style="flex:none">Chercher</button></div>
    <div style="font-size:12px;color:var(--faint);margin-top:5px">Remplit l'adresse et le lien d'avis Google automatiquement.</div>
    <div id="plRes" style="display:flex;flex-direction:column;gap:6px;margin-top:8px"></div>`;
}
function placeWire(){
  const box=$('#sPlace'); if(!box)return;
  const ch=$('#plChange'); if(ch){ch.onclick=()=>{SHOP={...SHOP,placeId:''};box.innerHTML=placeHtml();placeWire();};return;}
  const go=async()=>{
    const q=$('#plQ').value.trim(); if(q.length<3)return;
    $('#plRes').innerHTML='<div style="font-size:13px;color:var(--muted)">Recherche…</div>';
    let r; try{r=await (await fetch(BASE+'/lieu.php?a=search',{method:'POST',headers:{'X-CSRF':CSRF,'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({q})})).json();}catch(e){r={ok:false};}
    if(!r.ok){$('#plRes').innerHTML='<div style="font-size:13px;color:var(--muted)">'+(r.error==='ratelimit'?'Trop de recherches, réessayez plus tard.':'Recherche indisponible.')+'</div>';return;}
    $('#plRes').innerHTML=r.places.length?r.places.map(p=>`<button class="plPick" data-id="${esc(p.id)}" style="${PL_BOX};text-align:left;color:var(--text)"><b style="display:block">${esc(p.name)}</b><span style="color:var(--muted);font-size:12.5px">${esc(p.address)}</span></button>`).join(''):'<div style="font-size:13px;color:var(--muted)">Aucun résultat. Ajoutez la ville ou la rue.</div>';
  };
  $('#plGo').onclick=go; $('#plQ').onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();go();}};
  $('#plRes').onclick=async e=>{
    const b=e.target.closest('.plPick'); if(!b)return;
    const r=await api('place_set',{placeId:b.dataset.id});
    if(r.ok){SHOP=r.shop;box.innerHTML=placeHtml();placeWire();const g=$('#sGrev');if(g)g.value=SHOP.googleReview||'';toast('✓ Boutique enregistrée');}
    else toast('Erreur, relancez la recherche');
  };
}

/* MENU (facultatif) : photos du menu papier et/ou carte écrite.
   Rien n'apparaît chez les clients tant que « Afficher » est décoché ou vide. */
let MENU=null;
const MNI='width:100%;padding:10px 12px;border-radius:10px;border:1.5px solid var(--line);background:var(--card);color:var(--text);font:inherit;font-size:14px';
async function openMenu(){
  const r=await api('menu_get'); if(!r.ok){toast('Erreur');return;}
  MENU=r.menu; if(!MENU.cats.length)MENU.cats=[];
  sheet(`<h3 style="font-size:18px">📖 Mon menu</h3>
    <div style="font-size:12.5px;color:var(--muted);margin:4px 0 12px">Facultatif. Vos clients le voient depuis leur carte (bouton « Voir le menu »). Prenez votre menu en photo, écrivez-le, ou les deux.</div>
    <label style="display:flex;gap:10px;align-items:center;padding:12px 14px;border-radius:12px;background:var(--card);border:1.5px solid var(--line);font-size:14px;font-weight:600;cursor:pointer">
      <input type="checkbox" id="mOn" style="width:18px;height:18px" ${MENU.on?'checked':''}> Afficher le menu à mes clients</label>
    <div style="font-size:12.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--em);margin:18px 0 8px">📷 Photos du menu <span style="color:var(--faint);font-weight:500">(6 max)</span></div>
    <div id="mPh"></div>
    <input type="file" id="mFile" accept="image/png,image/jpeg,image/webp" hidden>
    <div style="font-size:12.5px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--em);margin:20px 0 8px">✍️ Carte écrite</div>
    <div id="mCats"></div>
    <button class="btn btn-g" id="mAddCat" style="width:100%;margin-top:8px">+ Ajouter une catégorie</button>
    <button class="btn btn-p" id="mSave" style="width:100%;margin-top:14px">Enregistrer le menu</button>
    <a class="link" id="mView" href="${BASE}/menu.php?s=${SHOP.id}" target="_blank" rel="noopener" style="display:block;text-align:center;margin-top:12px;color:var(--em);font-size:13px">Voir comme un client ↗</a>`);
  menuPhotos(); menuCats();
  $('#mFile').onchange=menuUpload;
  $('#mAddCat').onclick=()=>{menuRead();MENU.cats.push({t:'',items:[{n:'',p:'',d:''}]});menuCats();};
  $('#mSave').onclick=async()=>{
    menuRead();
    const r=await api('menu_set',{on:$('#mOn').checked?'1':'0',cats:JSON.stringify(MENU.cats)});
    if(r.ok){MENU=r.menu;SHOP=r.shop||SHOP;toast(MENU.on&&!(MENU.photos.length||MENU.cats.length)?'Enregistré — ajoutez une photo ou un plat pour qu\'il s\'affiche':'✓ Menu enregistré');closeSheet();}
    else toast('Erreur');};
}
function menuPhotos(){
  const n=MENU.photos.length;
  $('#mPh').innerHTML=`<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px">
    ${MENU.photos.map((p,i)=>`<div style="position:relative;aspect-ratio:3/4;border-radius:12px;overflow:hidden;background:var(--card) url('${BASE}/menu.php?s=${SHOP.id}&f=${p}') center/cover;border:1.5px solid var(--line)">
      <button data-del="${p}" title="Supprimer" style="position:absolute;top:6px;right:6px;width:28px;height:28px;border-radius:50%;background:#000c;color:#fff;font-size:15px">✕</button>
      <div style="position:absolute;left:6px;bottom:6px;display:flex;gap:4px">${i?`<button data-mv="${p}" data-d="-1" style="width:28px;height:28px;border-radius:50%;background:#000c;color:#fff">‹</button>`:''}${i<n-1?`<button data-mv="${p}" data-d="1" style="width:28px;height:28px;border-radius:50%;background:#000c;color:#fff">›</button>`:''}</div></div>`).join('')}
    ${n<6?`<button id="mAddPh" style="aspect-ratio:3/4;border-radius:12px;border:1.5px dashed var(--line);background:none;color:var(--muted);font-size:13px;font-weight:600">＋<br>Photo</button>`:''}</div>
    <div id="mPhMsg" style="font-size:12px;color:var(--muted);margin-top:6px"></div>`;
  if($('#mAddPh'))$('#mAddPh').onclick=()=>$('#mFile').click();
  $('#mPh').querySelectorAll('[data-del]').forEach(b=>b.onclick=async()=>{
    if(!confirm('Supprimer cette photo du menu ?'))return;
    const r=await api('menu_photo_del',{pid:b.dataset.del}); if(r.ok){MENU.photos=r.menu.photos;SHOP=r.shop||SHOP;menuPhotos();}});
  $('#mPh').querySelectorAll('[data-mv]').forEach(b=>b.onclick=async()=>{
    const r=await api('menu_photo_move',{pid:b.dataset.mv,dir:b.dataset.d}); if(r.ok){MENU.photos=r.menu.photos;menuPhotos();}});
}
/* Réduit la photo dans le navigateur (≤ 1600 px, JPEG) avant l'envoi. */
async function menuUpload(e){
  const f=e.target.files[0]; e.target.value=''; if(!f)return;
  if(f.size>20*1024*1024){toast('Image trop lourde');return;}
  $('#mPhMsg').textContent='Envoi de la photo…';
  try{
    const url=URL.createObjectURL(f);
    const img=await new Promise((res,rej)=>{const i=new Image();i.onload=()=>res(i);i.onerror=rej;i.src=url;});
    const k=Math.min(1,1600/Math.max(img.naturalWidth,img.naturalHeight));
    const c=document.createElement('canvas');c.width=Math.round(img.naturalWidth*k);c.height=Math.round(img.naturalHeight*k);
    const x=c.getContext('2d');x.fillStyle='#fff';x.fillRect(0,0,c.width,c.height);x.drawImage(img,0,0,c.width,c.height);URL.revokeObjectURL(url);
    const r=await api('menu_photo_add',{img:c.toDataURL('image/jpeg',.85)});
    if(r.ok){MENU.photos=r.menu.photos;if(r.menu.on)$('#mOn').checked=true;SHOP=r.shop||SHOP;menuPhotos();toast('✓ Photo ajoutée');}
    else $('#mPhMsg').textContent=r.error==='max'?'6 photos maximum.':'Image refusée, essayez une autre photo.';
  }catch(_){$('#mPhMsg').textContent='Image illisible.';}
}
function menuCats(){
  $('#mCats').innerHTML=MENU.cats.map((c,ci)=>`<div data-ci="${ci}" style="padding:12px;border-radius:14px;background:var(--card);border:1.5px solid var(--line);margin-bottom:10px">
    <div style="display:flex;gap:8px;align-items:center"><input class="mcT" placeholder="Catégorie (ex. Entrées)" value="${esc(c.t)}" style="${MNI};font-weight:700">
      <button class="mcDel" title="Supprimer la catégorie" style="background:none;color:var(--muted);font-size:18px;padding:4px 6px">🗑</button></div>
    ${c.items.map((it,ii)=>`<div data-ii="${ii}" style="display:grid;grid-template-columns:1fr 84px 30px;gap:6px;margin-top:8px">
      <input class="miN" placeholder="Plat" value="${esc(it.n)}" style="${MNI}">
      <input class="miP" placeholder="Prix" value="${esc(it.p)}" inputmode="decimal" style="${MNI};text-align:right">
      <button class="miDel" title="Retirer" style="background:none;color:var(--muted);font-size:16px">✕</button>
      <input class="miD" placeholder="Description (facultatif)" value="${esc(it.d)}" style="${MNI};grid-column:1/3;font-size:13px;padding:8px 12px"></div>`).join('')}
    <button class="link mcAdd" style="color:var(--em);font-size:13px;font-weight:600;margin-top:8px">+ Ajouter un plat</button></div>`).join('')
    ||'<div style="font-size:13px;color:var(--faint)">Aucune catégorie. Ajoutez-en une, ou contentez-vous des photos.</div>';
  $('#mCats').querySelectorAll('[data-ci]').forEach(box=>{
    const ci=+box.dataset.ci;
    box.querySelector('.mcDel').onclick=()=>{menuRead();MENU.cats.splice(ci,1);menuCats();};
    box.querySelector('.mcAdd').onclick=()=>{menuRead();MENU.cats[ci].items.push({n:'',p:'',d:''});menuCats();const rows=$('#mCats').querySelectorAll(`[data-ci="${ci}"] [data-ii]`);rows[rows.length-1]?.querySelector('.miN').focus();};
    box.querySelectorAll('.miDel').forEach(b=>b.onclick=()=>{menuRead();MENU.cats[ci].items.splice(+b.parentNode.dataset.ii,1);menuCats();});
  });
}
function menuRead(){
  MENU.cats=[...document.querySelectorAll('#mCats [data-ci]')].map(box=>({t:box.querySelector('.mcT').value.trim(),
    items:[...box.querySelectorAll('[data-ii]')].map(r=>({n:r.querySelector('.miN').value.trim(),p:r.querySelector('.miP').value.trim(),d:r.querySelector('.miD').value.trim()}))}));
}

/* RÉGLAGES */
const COULEURS=<?= json_encode(array_map(fn($k, $c) => [$k, $c[0], $c[1], $c[2]], array_keys(CARTE_COULEURS), CARTE_COULEURS), JSON_UNESCAPED_UNICODE) ?>;
$('#btnSet').onclick=()=>{sheet(`<h3 style="font-size:18px">Réglages</h3>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">Nom du commerce</label>
  <input class="field" id="sName" value="${esc(SHOP.name)}">
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">Votre nom</label>
  <input class="field" id="sOwner" value="${esc(SHOP.owner||'')}" placeholder="Prénom Nom" maxlength="60">
  ${PLACES_ON?`<label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">📍 Ma boutique sur Google</label>
  <div id="sPlace">${placeHtml()}</div>`:''}
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">📲 Message de proximité <span style="font-weight:400;color:var(--faint)">(carte Google Wallet de vos clients)</span></label>
  <input class="field" id="sProx" maxlength="120" placeholder="Ex. Marhba ! Votre café vous attend ☕" value="${esc(SHOP.proxMsg||'')}">
  <div style="font-size:11.5px;color:var(--faint);margin-top:5px">Google peut afficher la carte quand le client passe près de votre boutique (adresse Google requise ci-dessus). Le moment exact est décidé par Google.</div>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">Objectif de points / jour</label>
  <input class="field" id="sGoal" type="number" min="1" value="${SHOP.goal}">
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">Lien avis Google <span style="font-weight:400;color:var(--faint)">(pour le proposer à vos clients)</span></label>
  <input class="field" id="sGrev" type="url" placeholder="https://g.page/r/…/review" value="${esc(SHOP.googleReview||'')}">
  <label style="display:flex;gap:9px;align-items:flex-start;margin-top:14px;font-size:12.5px;color:var(--muted);cursor:pointer">
    <input type="checkbox" id="sBdayGift" style="margin-top:2px;width:16px;height:16px" ${SHOP.birthdayGift?'checked':''}>
    <span>🎂 Offrir automatiquement 1 point le jour de l'anniversaire d'un client (si sa date de naissance est renseignée).</span></label>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">🎁 Cadeau de bienvenue <span style="font-weight:400;color:var(--faint)">(points offerts à l'inscription d'un client)</span></label>
  <select class="field" id="sWelcome">${[0,1,2,3].map(n=>`<option value="${n}" ${(SHOP.welcomeBonus||0)===n?'selected':''}>${n?n+' point'+(n>1?'s':'')+' offert'+(n>1?'s':''):'Aucun'}</option>`).join('')}</select>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">🤝 Parrainage client <span style="font-weight:400;color:var(--faint)">(points pour le client ET son ami, à la 1ʳᵉ visite de l'ami)</span></label>
  <select class="field" id="sRef">${[0,1,2,3].map(n=>`<option value="${n}" ${(SHOP.refBonus??1)===n?'selected':''}>${n?'+'+n+' point'+(n>1?'s':'')+' chacun':'Désactivé'}</option>`).join('')}</select>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">🏷️ Badge NFC <span style="font-weight:400;color:var(--faint)">(points maximum par client et par jour via le badge)</span></label>
  <select class="field" id="sNfcMax">${[1,2,3,5,0,-1].map(n=>`<option value="${n}" ${(SHOP.nfcDayMax??1)===n?'selected':''}>${n<0?'Badge désactivé (perdu ou volé)':n?n+' point'+(n>1?'s':'')+' par jour':'Sans limite (90 s entre deux points)'}</option>`).join('')}</select>
  <div style="font-size:12px;color:var(--faint);margin-top:6px;line-height:1.5">Téléphone du client : déverrouillé, sans Wallet ni appareil photo ouvert. iPhone : le haut du téléphone contre le badge, puis appuyer sur la notification. Android : NFC activé, le dos du téléphone contre le badge.</div>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:14px 0 8px" id="sCoulL">🎨 Couleur de la carte</label>
  <div id="sCoul" role="group" aria-labelledby="sCoulL" style="display:flex;flex-wrap:wrap;gap:10px">${COULEURS.map(c=>`<button type="button" data-c="${c[0]}" aria-label="${c[1]}" title="${c[1]}" aria-pressed="${(SHOP.couleur||'')===c[0]}" style="width:44px;height:44px;border-radius:50%;border:0;background:linear-gradient(140deg,${c[2]} 25%,${c[3]})"></button>`).join('')}</div>
  <div style="font-size:12px;color:var(--muted);margin-top:6px">Carte de vos clients, logo automatique et Google Wallet. Sans choix, la couleur suit votre type de commerce.</div>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:14px 0 6px">Logo du commerce</label>
  <div style="display:flex;align-items:center;gap:12px">
    <img id="sLogoImg" src="${BASE}/brand.php?s=${SHOP.id}&t=logo&v=${Date.now()}" alt=""
         style="width:58px;height:58px;border-radius:50%;background:var(--line);object-fit:cover">
    <div style="flex:1">
      <button class="btn btn-g" id="sLogoPick" style="width:100%">📷 Choisir un logo</button>
      <button class="link" id="sLogoDel" style="color:var(--muted);font-size:12px;margin-top:6px">Revenir au logo automatique</button>
    </div>
  </div>
  <input type="file" id="sLogoFile" accept="image/png,image/jpeg,image/webp" hidden>
  <div id="sLogoMsg" style="font-size:12px;color:var(--muted);margin-top:6px">Il apparaît sur la carte du client, l'affichette, Apple Wallet et Google Wallet.</div>
  <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:14px 0 6px">Photo de votre commerce <span style="font-weight:400;color:var(--faint)">(facultatif)</span></label>
  <div id="sPhBox" style="aspect-ratio:375/144;border-radius:14px;overflow:hidden;background:var(--line);position:relative"><img id="sPhImg" alt="Aperçu du bandeau de la carte" style="width:100%;height:100%;object-fit:cover;display:block;opacity:0"></div>
  <div id="sPhCad" hidden style="margin-top:8px"><label for="sPhY" style="font-size:12px;color:var(--muted)">Monter ou descendre la photo</label><input type="range" id="sPhY" min="0" max="100" value="50" style="width:100%;height:32px;accent-color:var(--em)">
    <div style="display:flex;gap:8px"><button class="btn btn-g" id="sPhNo" style="flex:1">Annuler</button><button class="btn btn-p" id="sPhOk" style="flex:1">Utiliser cette photo</button></div></div>
  <div id="sPhAct" style="margin-top:8px"><button class="btn btn-g" id="sPhPick" style="width:100%">🖼️ Choisir une photo</button>
    <button class="link" id="sPhDel" hidden style="color:var(--muted);font-size:12px;margin-top:6px">Revenir à la photo automatique</button></div>
  <input type="file" id="sPhFile" accept="image/*" hidden>
  <div id="sPhMsg" role="status" style="font-size:12px;color:var(--muted);margin-top:6px">Votre vitrine, votre salle ou un produit : elle décore la carte de vos clients dans Apple Wallet et Google Wallet.</div>
  <button class="btn btn-p" id="sOk" style="width:100%;margin-top:14px">Enregistrer</button>
  <button class="btn btn-g" id="sBilan" style="width:100%;margin-top:8px">💚 Relance auto & bilan mensuel</button>
  <button class="btn btn-g" id="sKit" style="width:100%;margin-top:8px">📦 Mon kit comptoir</button>
  <button class="btn btn-g" id="sMenu" style="width:100%;margin-top:8px">📖 Mon menu <span style="font-weight:400;color:var(--muted)">(facultatif)</span></button>
  <button class="btn btn-p" id="sParrain" style="width:100%;margin-top:8px">🤝 Parrainer un commerçant — 2 mois offerts</button>
  <button class="btn btn-g" id="sExport" style="width:100%;margin-top:8px">⬇️ Exporter mes clients (Excel)</button>
  <button class="btn btn-g" id="sDev" style="width:100%;margin-top:8px">📱 Appareils connectés</button>
  <button class="btn btn-g" id="sPass" style="width:100%;margin-top:8px">🔒 Changer mon mot de passe</button>
  <button class="btn btn-g" id="sPin" style="width:100%;margin-top:8px">🔢 Changer mon code à 4 chiffres</button>
  <button class="btn btn-g" id="sBio" style="width:100%;margin-top:8px">🔐 ${WA_READY?'Désactiver':'Ouvrir avec'} ${BIO}</button>
  <button class="btn btn-g" id="sTrash" style="width:100%;margin-top:8px">🗑 Corbeille (30 jours)</button>
  <button class="btn btn-g" id="sDedup" style="width:100%;margin-top:8px">🧹 Fusionner les doublons</button>
  <button class="btn btn-g" id="sOut" style="width:100%;margin-top:8px">Se déconnecter</button>
  <div style="text-align:center;margin-top:12px"><button class="link" id="sInstall" style="color:var(--em)">📲 Ajouter à l'écran d'accueil</button></div>`);
  $('#sCoul').onclick=e=>{const b=e.target.closest('button');if(!b)return;const on=b.getAttribute('aria-pressed')==='true';document.querySelectorAll('#sCoul button').forEach(x=>x.setAttribute('aria-pressed','false'));b.setAttribute('aria-pressed',String(!on));};
  $('#sOk').onclick=async()=>{const r=await api('settings_set',{name:$('#sName').value,couleur:$('#sCoul [aria-pressed=true]')?.dataset.c||'',owner:$('#sOwner').value.trim(),proxMsg:$('#sProx').value.trim(),welcomeBonus:$('#sWelcome').value,refBonus:$('#sRef').value,nfcDayMax:$('#sNfcMax').value,goal:$('#sGoal').value,googleReview:$('#sGrev').value.trim(),birthdayGift:$('#sBdayGift').checked?'1':'0'});
    if(r.ok){SHOP=r.shop;$('#hShop').textContent=SHOP.name;$('#hIc').textContent=initials(SHOP.name);toast('✓ Enregistré');closeSheet();}
    else toast(r.error==='googleReview'?'Lien Google invalide':errTxt(r));};
  if(PLACES_ON)placeWire();
  $('#sBilan').onclick=openBilan;
  $('#sKit').onclick=()=>{if(SHOP.kit){closeSheet();nav('home');renderKit();toast('Kit : '+(KIT_ST[SHOP.kit.st]||SHOP.kit.st));}else openKit();};
  /* Logo : lecture locale → envoi en base64 (aucune dépendance serveur). */
  $('#sLogoPick').onclick=()=>$('#sLogoFile').click();
  $('#sLogoFile').onchange=async e=>{
    const f=e.target.files[0];e.target.value='';if(!f)return;          // remis à zéro : on peut rechoisir le même fichier
    if(f.size>2*1024*1024){toast('Image trop lourde (2 Mo maximum)');return;}
    $('#sLogoMsg').textContent='Envoi du logo…';
    const img=await new Promise(res=>{const r=new FileReader();r.onload=()=>res(r.result);r.readAsDataURL(f);});
    const r=await api('logo_set',{img});
    if(r.ok){$('#sLogoImg').src=BASE+'/brand.php?s='+SHOP.id+'&t=logo&v='+Date.now();
      $('#sLogoMsg').textContent='✓ Logo enregistré — visible partout dans quelques secondes.';toast('✓ Logo mis à jour');}
    else $('#sLogoMsg').textContent=r.error==='size'?'Image trop lourde.':'Format non reconnu (PNG ou JPEG).';};
  $('#sLogoDel').onclick=async()=>{const r=await api('logo_set',{img:'none'});
    if(r.ok){$('#sLogoImg').src=BASE+'/brand.php?s='+SHOP.id+'&t=logo&v='+Date.now();
      $('#sLogoMsg').textContent='Logo automatique rétabli.';}};
  /* Photo de la carte : réduite ici (1600 px), cadrée à l'écran, puis envoyée. */
  {let brut='',avant='';const I=$('#sPhImg'),M=t=>{$('#sPhMsg').textContent=t;};
  const vue=r=>{brut='';avant=r.apercu||'';I.src=avant;I.style.opacity=avant?1:0;I.style.objectPosition='';$('#sPhCad').hidden=true;$('#sPhAct').hidden=false;$('#sPhDel').hidden=!r.photo;};
  api('photo_get').then(r=>{if(r.ok&&!brut&&$('#sPhImg')===I)vue(r);}).catch(()=>{});
  $('#sPhPick').onclick=()=>$('#sPhFile').click();
  $('#sPhY').oninput=e=>{I.style.objectPosition='50% '+e.target.value+'%';};
  $('#sPhFile').onchange=async e=>{
    const f=e.target.files[0];e.target.value='';if(!f)return;const u=URL.createObjectURL(f);
    try{const g=new Image();g.src=u;await g.decode();
      const k=Math.min(1,1600/Math.max(g.naturalWidth,g.naturalHeight)),c=document.createElement('canvas');
      c.width=Math.round(g.naturalWidth*k);c.height=Math.round(g.naturalHeight*k);
      const x=c.getContext('2d');x.fillStyle='#fff';x.fillRect(0,0,c.width,c.height);x.drawImage(g,0,0,c.width,c.height);
      brut=c.toDataURL('image/jpeg',.85);I.src=brut;I.style.opacity=1;$('#sPhY').value=50;I.style.objectPosition='50% 50%';
      $('#sPhCad').hidden=false;$('#sPhAct').hidden=true;M('Placez le plus beau en haut : les tampons s\'affichent en bas de la photo.');
    }catch(_){M('Image illisible. Essayez une autre photo (JPEG ou PNG).');}
    URL.revokeObjectURL(u);};
  $('#sPhNo').onclick=()=>{brut='';I.src=avant;I.style.objectPosition='';I.style.opacity=avant?1:0;$('#sPhCad').hidden=true;$('#sPhAct').hidden=false;M('');};
  const envoi=async(d,ok)=>{const B=[$('#sPhOk'),$('#sPhDel')];B.forEach(b=>b.disabled=true);M('Envoi…');
    try{const r=await api('photo_set',d);if(r.ok){vue(r);M(ok);toast(ok);}else M(r.error==='petite'?'Photo trop petite.':r.error==='size'?'Photo trop lourde.':'Photo refusée. Essayez-en une autre.');}
    catch(_){M('Pas de connexion. Réessayez.');}B.forEach(b=>b.disabled=false);};
  $('#sPhOk').onclick=()=>envoi({img:brut,y:$('#sPhY').value},'✓ Photo enregistrée');
  $('#sPhDel').onclick=()=>envoi({img:'none'},'✓ Photo automatique rétablie');}
  /* Export CSV : téléchargement via fetch (l'API exige un jeton CSRF). */
  $('#sMenu').onclick=openMenu;
  $('#sParrain').onclick=async()=>{
    const r=await api('parrain');
    if(!r.ok){toast('Erreur');return;}
    const h=(r.histo||[]).slice().reverse().map(x=>`<div style="display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--line);font-size:13px">
        <span>${esc(x.shop)}</span><span style="color:var(--em);font-weight:600">+${x.mois} mois</span></div>`).join('');
    sheet(`<h3 style="font-size:18px">🤝 Parrainez un commerçant</h3>
      <p style="font-size:13px;color:var(--muted);margin:8px 0 2px">Vous connaissez un commerce qui gagnerait à fidéliser ses clients&nbsp;?
      Envoyez-lui votre lien : <b>vous recevez 2 mois de Fidelo complet, et lui aussi.</b></p>
      <div style="display:flex;gap:10px;margin-top:14px">
        <div style="flex:1;background:var(--me);border-radius:14px;padding:12px;text-align:center">
          <div style="font-size:24px;font-weight:700;color:var(--em)">${r.filleuls}</div>
          <div style="font-size:11px;color:var(--muted)">commerce${r.filleuls>1?'s':''} parrainé${r.filleuls>1?'s':''}</div></div>
        <div style="flex:1;background:var(--me);border-radius:14px;padding:12px;text-align:center">
          <div style="font-size:24px;font-weight:700;color:var(--em)">${r.creditMois}</div>
          <div style="font-size:11px;color:var(--muted)">mois offerts</div></div>
      </div>
      <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:14px 0 6px">Votre lien de parrainage</label>
      <input class="field" id="paLien" readonly value="${esc(r.lien)}" style="font-size:12.5px">
      <div style="display:flex;gap:8px;margin-top:8px">
        <button class="btn btn-p" id="paCopy" style="flex:1">📋 Copier le lien</button>
        <button class="btn btn-g" id="paWa" style="flex:1">💬 WhatsApp</button>
      </div>
      <div style="font-size:12px;color:var(--faint);margin-top:10px">Votre code : <b class="mono">${esc(r.code)}</b></div>
      ${h?`<div style="font-size:12.5px;font-weight:600;color:var(--muted);margin:16px 2px 4px">Vos parrainages</div>${h}`:''}`);
    $('#paCopy').onclick=async()=>{
      try{await navigator.clipboard.writeText(r.lien);toast('✓ Lien copié');}
      catch(e){$('#paLien').select();document.execCommand('copy');toast('✓ Lien copié');}};
    $('#paWa').onclick=()=>{
      const t=encodeURIComponent("Salut ! J'utilise Fidelo pour la carte de fidélité de mon commerce, mes clients reviennent plus souvent. Avec ce lien on gagne 2 mois gratuits tous les deux : "+r.lien);
      window.open('https://wa.me/?text='+t,'_blank');};
  };

  $('#sTrash').onclick=async()=>{
    const r=await api('trash');
    if(!r.ok){toast('Erreur');return;}
    const fmt=t=>new Date(t*1000).toLocaleDateString('fr-FR',{day:'2-digit',month:'short'});
    const rows=r.trash.length?r.trash.map(c=>`
      <div style="display:flex;align-items:center;gap:10px;padding:11px 0;border-bottom:1px solid var(--line)">
        <div style="flex:1;min-width:0"><div style="font-weight:600;font-size:13.5px">${esc(c.name)}</div>
          <div style="font-size:11.5px;color:var(--faint)">${esc(c.tel||'—')} · ${c.points} pts · supprimé le ${fmt(c.at)}</div></div>
        <button class="btn btn-g trr" data-id="${c.id}" style="padding:7px 11px;font-size:12px">Restaurer</button>
      </div>`).join('') : '<div style="font-size:13px;color:var(--muted);padding:14px 0">La corbeille est vide.</div>';
    sheet(`<h3 style="font-size:18px">🗑 Corbeille</h3>
      <p style="font-size:12.5px;color:var(--muted);margin:6px 0 4px">Les clients supprimés restent récupérables 30 jours.</p>${rows}`);
    $$('.trr').forEach(b=>b.onclick=async()=>{
      const x=await api('trash_restore',{cid:b.dataset.id});
      if(x.ok){toast('✓ '+x.client.name+' restauré ('+x.client.points+' pts)');closeSheet();loadHome();
        if($('.screen[data-s=clients]').classList.contains('on'))loadClients();}
      else if(x.error==='quota')showUpgrade(x.message);
      else toast(errTxt(x));});
  };

  $('#sExport').onclick=async()=>{
    toast('Préparation du fichier…');
    try{
      const r=await fetch(BASE+'/api.php',{method:'POST',
        headers:{'X-CSRF':CSRF,'Content-Type':'application/x-www-form-urlencoded'},
        body:new URLSearchParams({a:'export'})});
      if(!r.ok){toast('Export impossible');return;}
      const blob=await r.blob();
      const url=URL.createObjectURL(blob), a=document.createElement('a');
      a.href=url; a.download='clients-'+(SHOP.name||'fidelo').replace(/[^a-z0-9]+/gi,'-')+'.csv';
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(()=>URL.revokeObjectURL(url),4000);
      toast('✓ Fichier téléchargé');
    }catch(e){toast('Export impossible');}
  };

  /* Appareils de confiance : voir et couper les accès par code. */
  const openDevices=async()=>{
    const r=await api('devices');
    if(!r.ok){toast('Erreur');return;}
    const fmt=t=>t?new Date(t*1000).toLocaleDateString('fr-FR',{day:'2-digit',month:'short',year:'numeric'}):'—';
    const rows=r.devices.length?r.devices.map(d=>`
      <div style="display:flex;align-items:center;gap:10px;padding:11px 0;border-bottom:1px solid var(--line)">
        <span style="font-size:18px">${d.face?'🔐':'📱'}</span>
        <div style="flex:1;min-width:0">
          <div style="font-weight:600;font-size:13.5px">${d.me?'Cet appareil':'Appareil '+d.k.slice(0,6)}
            ${d.face?'<span style="color:var(--em);font-size:11px"> · visage activé</span>':''}</div>
          <div style="font-size:11.5px;color:var(--faint)">connecté le ${fmt(d.at)} · expire le ${fmt(d.expire)}</div>
        </div>
        ${d.me?'<span style="font-size:11px;color:var(--faint)">actuel</span>'
              :`<button class="btn btn-g dvr" data-k="${d.k}" style="padding:7px 11px;font-size:12px">Couper</button>`}
      </div>`).join('') : '<div style="font-size:13px;color:var(--muted);padding:14px 0">Aucun appareil enregistré.</div>';
    sheet(`<h3 style="font-size:18px">📱 Appareils connectés</h3>
      <p style="font-size:12.5px;color:var(--muted);margin:6px 0 4px">Ces appareils ouvrent votre espace avec le code à 4 chiffres. Coupez ceux que vous ne reconnaissez pas.</p>
      ${rows}
      ${r.devices.length>1?'<button class="btn btn-g" id="dvAll" style="width:100%;margin-top:12px;color:#ff5a4f">Couper tous les autres appareils</button>':''}`);
    $$('.dvr').forEach(b=>b.onclick=async()=>{
      const x=await api('device_revoke',{k:b.dataset.k});
      if(x.ok){toast('✓ Appareil déconnecté');openDevices();}else toast(errTxt(x));});
    const all=$('#dvAll');
    if(all)all.onclick=async()=>{
      if(!confirm('Déconnecter tous les autres appareils ? Ils devront se reconnecter avec le mot de passe.'))return;
      const x=await api('device_revoke',{k:'all'});
      if(x.ok){toast('✓ Les autres appareils sont déconnectés');openDevices();}else toast(errTxt(x));};
  };
  $('#sDev').onclick=openDevices;
  $('#sBio').onclick=async()=>{
    if(!WA_READY)return offerFace(true);
    const r=await api('wa_off');if(r.ok){WA_READY=false;localStorage.setItem('fidelo_bio_non','1');closeSheet();toast('✓ Désactivé : votre code reste valable');}else toast(errTxt(r));};

  $('#sPass').onclick=()=>{sheet(`<h3 style="font-size:18px">🔒 Changer mon mot de passe</h3>
    <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:12px 0 6px">Mot de passe actuel</label>
    <input class="field" id="pwOld" type="password" autocomplete="current-password">
    <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Nouveau mot de passe (8 caractères minimum)</label>
    <input class="field" id="pwNew" type="password" autocomplete="new-password">
    <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Confirmer</label>
    <input class="field" id="pwNew2" type="password" autocomplete="new-password">
    <label style="display:flex;gap:9px;align-items:flex-start;margin-top:12px;font-size:12.5px;color:var(--muted);cursor:pointer">
      <input type="checkbox" id="pwRev" style="margin-top:2px;width:16px;height:16px">
      <span>Déconnecter aussi tous les autres appareils (à cocher si vous pensez que quelqu'un d'autre a eu accès à votre espace).</span></label>
    <div id="pwMsg" style="font-size:12.5px;color:#ff5a4f;margin-top:8px"></div>
    <button class="btn btn-p" id="pwOk" style="width:100%;margin-top:12px">Enregistrer</button>`);
    $('#pwOk').onclick=async()=>{
      const a=$('#pwOld').value,b=$('#pwNew').value,c2=$('#pwNew2').value;
      if(b.length<8){$('#pwMsg').textContent='8 caractères minimum.';return;}
      if(b!==c2){$('#pwMsg').textContent='Les deux mots de passe ne correspondent pas.';return;}
      const r=await api('pass_set',{old:a,new:b,revoke:$('#pwRev').checked?'1':''});
      if(r.ok){toast(r.revoked?('✓ Modifié — '+r.revoked+' appareil(s) déconnecté(s)'):'✓ Mot de passe modifié');closeSheet();}
      else $('#pwMsg').textContent=r.error==='old'?'Mot de passe actuel incorrect.'
        :r.error==='same'?'Choisissez un mot de passe différent.'
        :r.error==='short'?'Ce mot de passe est trop courant ou trop court (8 caractères minimum). Choisissez-en un autre.'
        :r.error==='ratelimit'?'Trop de tentatives, réessayez dans 15 minutes.':errTxt(r);};};

  $('#sPin').onclick=()=>{sheet(`<h3 style="font-size:18px">🔢 Changer mon code</h3>
    <p style="font-size:12.5px;color:var(--muted);margin:6px 0 10px">Ce code ouvre l'espace sur les appareils de confiance.</p>
    <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Mot de passe (pour confirmer)</label>
    <input class="field" id="pnPass" type="password" autocomplete="current-password">
    <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Nouveau code à 4 chiffres</label>
    <input class="field" id="pnPin" inputmode="numeric" maxlength="4" placeholder="••••" style="letter-spacing:.5em;text-align:center;font-size:22px">
    <div id="pnMsg" style="font-size:12.5px;color:#ff5a4f;margin-top:8px"></div>
    <button class="btn btn-p" id="pnOk" style="width:100%;margin-top:12px">Enregistrer</button>`);
    $('#pnPin').oninput=e=>e.target.value=e.target.value.replace(/\D/g,'');
    $('#pnOk').onclick=async()=>{
      const pin=$('#pnPin').value;
      if(pin.length!==4){$('#pnMsg').textContent='Il faut exactement 4 chiffres.';return;}
      const r=await api('pin_set',{pass:$('#pnPass').value,pin});
      if(r.ok){toast('✓ Code modifié');closeSheet();}
      else $('#pnMsg').textContent=r.error==='pass'?'Mot de passe incorrect.'
        :r.error==='weak'?'Ce code est trop courant (1234, 0000…). Choisissez-en un autre.'
        :r.error==='ratelimit'?'Trop de tentatives, réessayez dans 15 minutes.':'Erreur.';};};

  $('#sOut').onclick=async()=>{await api('logout');location.reload();};
  $('#sDedup').onclick=async()=>{if(!confirm('Fusionner les clients ayant le même numéro de téléphone ? (points additionnés)'))return;
    const r=await api('dedup');if(r.ok){toast(r.merged?('✓ '+r.merged+' doublon(s) fusionné(s)'):'Aucun doublon trouvé');if(r.merged){closeSheet();loadHome();}}else toast(errTxt(r));};
  $('#sInstall').onclick=doInstall;};

/* Message groupé — accessible depuis l'onglet Clients */
/* Modèles prêts (feuille de route : « il me reste de la marchandise »…) */
const BC_TPL=[["📦 Il me reste…", "Il me reste de la marchandise !", "Il me reste quelques produits du jour : -50 % jusqu’à 19 h. Premiers arrivés, premiers servis !"], ["✨ Nouveauté", "Nouveau chez nous", "Découvrez notre nouveauté cette semaine — venez la goûter / l’essayer en boutique !"], ["🎁 Offre du jour", "Offre du jour", "Aujourd’hui seulement : 1 point en double sur votre carte. On vous attend !"], ["⏰ Horaires", "Information horaires", "Attention : nous serons fermés exceptionnellement ce jour. Merci de votre fidélité !"], ["💚 Vous nous manquez", "Vous nous manquez !", "Ça fait un moment ! Repassez nous voir cette semaine, une petite surprise vous attend."]];
const BC_SEG_LABEL={all:'Tous les clients',champions:'🏆 Champions',fideles:'❤️ Fidèles',nouveaux:'🌱 Nouveaux',endormis:'💤 Endormis'};
function openBroadcast(){
  sheet(`<h3 style="font-size:18px">📣 Message groupé</h3>
    <p style="font-size:12.5px;color:var(--muted);margin:6px 0 10px">Le message s'affiche sur la carte des clients ciblés, et part en notification à ceux qui les ont activées.</p>
    <label style="display:block;font-size:12.5px;font-weight:600;color:var(--muted);margin:10px 0 6px">Destinataires</label>
    <select class="field" id="bcSeg">
      <option value="all">Tous les clients</option>
      <option value="champions">🏆 Champions (20 pts et +)</option>
      <option value="fideles">❤️ Fidèles (10 à 19 pts)</option>
      <option value="nouveaux">🌱 Nouveaux (moins de 10 pts)</option>
      <option value="endormis">💤 Endormis (inactifs 14 j et +)</option>
    </select>
    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:10px">${BC_TPL.map((t,i)=>`<button type="button" class="btn btn-g" data-tpl="${i}" style="padding:7px 11px;font-size:12.5px;min-height:0">${t[0]}</button>`).join('')}</div>
    <input class="field" id="bcT" placeholder="Titre (ex. Offre du jour)" maxlength="60" style="margin-top:8px">
    <textarea class="field" id="bcB" placeholder="Votre message…" maxlength="160" style="min-height:80px;margin-top:8px;resize:vertical"></textarea>
    <button class="btn btn-p" id="bcOk" style="width:100%;margin-top:12px">Envoyer</button>
    <button class="btn btn-g" id="bcHist" style="width:100%;margin-top:8px">🕓 Historique des messages envoyés</button>`);
  $$('[data-tpl]').forEach(b=>b.onclick=()=>{const t=BC_TPL[+b.dataset.tpl];$('#bcT').value=t[1];$('#bcB').value=t[2].slice(0,160);});
  $('#bcOk').onclick=async()=>{
    const title=$('#bcT').value.trim(),body=$('#bcB').value.trim(),segment=$('#bcSeg').value;
    if(!body){$('#bcB').focus();return;}
    $('#bcOk').disabled=true;$('#bcOk').textContent='Envoi…';
    const form=new URLSearchParams({title,body,segment});
    const r=await fetch(BASE+'/push.php?a=broadcast',{method:'POST',headers:{'X-CSRF':CSRF,'Content-Type':'application/x-www-form-urlencoded'},body:form}).then(x=>x.json()).catch(()=>({ok:false,error:'net'}));
    if(r.ok){
      let t='📣 Message affiché sur '+r.clients+' carte'+(r.clients>1?'s':'');
      if(r.sent)t+=' · '+r.sent+' notification'+(r.sent>1?'s':'')+' envoyée'+(r.sent>1?'s':'');
      toast(t);closeSheet();
    } else {toast(r.error==='net'?'Pas de connexion — réessayez':(r.error==='empty'?'Écrivez un message':r.error==='expired'?r.message:'Erreur d\'envoi'));$('#bcOk').disabled=false;$('#bcOk').textContent='Envoyer';}
  };
  $('#bcHist').onclick=openBroadcastHistory;
}
function openBroadcastHistory(){
  sheet(`<h3 style="font-size:18px">🕓 Historique des messages</h3><div id="bcHList" style="margin-top:10px;font-size:13px;color:var(--muted)">Chargement…</div>`);
  api('broadcast_history').then(r=>{
    if(!r.ok||!r.items.length){$('#bcHList').textContent='Aucun message envoyé pour le moment.';return;}
    $('#bcHList').innerHTML=r.items.map(m=>{
      const d=new Date(m.at*1000).toLocaleDateString('fr-FR',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'});
      return `<div style="padding:10px 0;border-bottom:1px solid var(--line)">
        <div style="font-weight:600;color:var(--text)">${esc(m.title)}</div>
        <div style="font-size:12.5px;margin:2px 0">${esc(m.body)}</div>
        <div style="font-size:11.5px;color:var(--faint)">${esc(BC_SEG_LABEL[m.segment]||m.segment)} · ${m.clients} carte${m.clients>1?'s':''}${m.sent?(' · '+m.sent+' notif.'):''} · ${d}</div>
      </div>`;
    }).join('');
  });
}

$('#cBroadcast').onclick=openBroadcast;

/* PWA install */
let deferred=null;addEventListener('beforeinstallprompt',e=>{e.preventDefault();deferred=e;});
function doInstall(){if(/android/i.test(navigator.userAgent)){window.open('https://play.google.com/store/apps/details?id=site.fidelo.merchant&hl=fr','_blank','noopener');return;}
  if(deferred){deferred.prompt();deferred=null;return;}
  const ua=navigator.userAgent,iOS=/iphone|ipad|ipod/i.test(ua),mac=/macintosh/i.test(ua)&&!('ontouchend'in document);
  toast(iOS?'Appuyez sur Partager ⬆︎ en bas, puis « Sur l\'écran d\'accueil »'
    :mac?'Menu Fichier de Safari → « Ajouter au Dock »'
    :'Menu du navigateur ⋮ → « Ajouter à l\'écran d\'accueil »');}
// bouton d'installation dans l'en-tête (masqué si déjà installé)
{const ib=document.getElementById('btnInstall');
 if(ib){ if(matchMedia('(display-mode: standalone)').matches||navigator.standalone){ib.style.display='none';} else {ib.onclick=doInstall;} }}
if('serviceWorker'in navigator){navigator.serviceWorker.register(BASE+'/sw.js').catch(()=>{});}
</script></body></html>
