<?php
/* Fidelo — suppression de compte commerçant depuis le web.
   Exigence Google Play : un lien public permettant de demander la
   suppression du compte créé dans l'application, sans devoir la réinstaller.
   Même logique que l'action API account_delete (lib.php / stripe.php). */
require __DIR__ . '/lib.php'; require __DIR__ . '/stripe.php'; require __DIR__ . '/compte.php'; require __DIR__ . '/gwallet.php'; require __DIR__ . '/playbilling.php';
fidelo_session();
header('Cache-Control: no-store, private');
$LOCK = db_lock();
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$csrf = csrf_token();
$err = '';
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $db = db_load();
  if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['_csrf'] ?? ''))) {
    $err = 'Session expirée, réessayez.';
  } elseif (trim((string)($_POST['website'] ?? '')) !== '') {
    $err = 'Erreur, réessayez.';                                   // piège à robots
  } elseif (!rate_hit($db, 'delweb:' . client_ip(), 5, 3600)) {
    $err = 'Trop de tentatives, réessayez dans une heure.';
    db_save($db);
  } elseif (trim((string)($_POST['confirm'] ?? '')) !== 'SUPPRIMER') {
    $err = 'Tapez SUPPRIMER en majuscules pour confirmer.';
    db_save($db);
  } else {
    $s = shop_by_email($db, (string)($_POST['email'] ?? ''));
    if (!rate_hit($db, 'loginacc:' . mb_strtolower(trim((string)($_POST['email'] ?? ''))), 20, 900)) {
      $err = 'Trop de tentatives, réessayez dans un quart d\'heure.';
      db_save($db);
    } elseif (!shop_pass_ok($db, $s, (string)($_POST['pass'] ?? ''))) {
      $err = 'E-mail ou mot de passe incorrect.';
      db_save($db);
    } elseif (!st_cancel_shop($db, $s) || !gp_cancel_shop($db, $s)) {
      $err = "Impossible de résilier votre abonnement automatiquement. Écrivez-nous à kaderhb33@gmail.com : rien n'a été supprimé.";
      db_save($db);
    } else {
      shop_delete_account($db, $s['id']);
      if (($_SESSION['shop_id'] ?? '') === $s['id']) auth_logout();
      $done = true;
    }
  }
}
?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any"><link rel="apple-touch-icon" href="<?= e($base) ?>/apple-touch-icon.png">
<title>Supprimer mon compte — Fidelo</title>
<style>
@font-face{font-family:'Outfit';src:url(fonts/outfit-400.woff2) format('woff2');font-weight:400}@font-face{font-family:'Outfit';src:url(fonts/outfit-700.woff2) format('woff2');font-weight:700}@font-face{font-family:'Outfit';src:url(fonts/outfit-800.woff2) format('woff2');font-weight:800}
:root{color-scheme:dark;--bg:#000;--card:#111;--ink:#fff;--muted:#8b8b8b;--line:#2a2a2a;--acc:#00d64f;--bad:#ff5a4f;--ok:#00d64f}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.55 "Outfit",system-ui,sans-serif}
main{width:min(560px,92%);margin:48px auto}
.card{background:var(--card);border:1px solid var(--line);border-radius:22px;padding:28px}
h1{font-size:30px;line-height:1.1;margin:0 0 10px;letter-spacing:-.03em;font-weight:800}
p{margin:0 0 14px;color:var(--muted)}ul{margin:0 0 18px;padding-left:20px;color:var(--muted)}li{margin-bottom:4px}
label{display:block;font-weight:600;font-size:14px;margin:14px 0 6px}
input{width:100%;padding:13px 14px;border:1.5px solid var(--line);border-radius:12px;font:inherit;background:#000;color:#fff}
input:focus{outline:none;border-color:var(--acc)}
button{width:100%;margin-top:22px;padding:15px;border:0;border-radius:999px;background:var(--bad);color:#000;font:700 16px "Outfit",system-ui,sans-serif;cursor:pointer}
.err{background:#2a1210;color:var(--bad);border-radius:12px;padding:12px 14px;margin-bottom:6px;font-weight:600}
.ok{color:var(--ok);font-weight:700}.hp{position:absolute;left:-9999px}
.foot{text-align:center;font-size:14px;margin-top:20px;color:var(--muted)}a{color:var(--acc)}
</style></head><body><main>
<div class="card">
<?php if ($done): ?>
  <h1>Compte supprimé</h1>
  <p class="ok">Votre compte Fidelo et toutes les données associées ont été supprimés.</p>
  <p>Vos clients, leurs cartes et leurs points ont été effacés. Les copies de sauvegarde techniques disparaissent automatiquement sous 30 jours. Si vous aviez un abonnement, il a été résilié et ne sera plus prélevé. Exception : un abonnement pris sur iPhone se résilie dans Réglages → votre nom → Abonnements (Apple ne nous permet pas de le faire à votre place).</p>
<?php else: ?>
  <h1>Supprimer mon compte Fidelo</h1>
  <p>Cette page permet de supprimer définitivement votre compte commerçant, que vous l’ayez créé sur le site ou dans l’application Fidelo. Vous pouvez aussi le faire dans l’application : <strong>Réglages → Supprimer mon compte</strong>.</p>
  <p>La suppression efface immédiatement :</p>
  <ul>
    <li>votre compte (nom du commerce, e-mail, mot de passe, code) ;</li>
    <li>la liste de vos clients, leurs cartes, leurs points et l’historique des passages ;</li>
    <li>votre logo, vos récompenses et vos messages ;</li>
    <li>votre abonnement éventuel, qui est résilié. Exception : un abonnement pris sur iPhone se résilie dans Réglages → votre nom → Abonnements (Apple ne nous permet pas de le faire à votre place).</li>
  </ul>
  <p>Les sauvegardes techniques sont effacées automatiquement sous 30 jours. Les factures déjà émises sont conservées 10 ans, comme l’exige la loi. <strong>Cette action est irréversible.</strong></p>
  <?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <input class="hp" type="text" name="website" tabindex="-1" aria-hidden="true">
    <label for="email">E-mail du compte</label>
    <input id="email" name="email" type="email" required value="<?= e($_POST['email'] ?? '') ?>">
    <label for="pass">Mot de passe</label>
    <input id="pass" name="pass" type="password" required>
    <label for="confirm">Tapez SUPPRIMER pour confirmer</label>
    <input id="confirm" name="confirm" type="text" required autocapitalize="characters" placeholder="SUPPRIMER">
    <button type="submit">Supprimer définitivement mon compte</button>
  </form>
<?php endif; ?>
</div>
<p class="foot">Mot de passe oublié ou besoin d’aide ? <a href="mailto:kaderhb33@gmail.com">kaderhb33@gmail.com</a> · <a href="<?= e($base) ?>/confidentialite.php">Confidentialité</a></p>
</main></body></html>
