<?php
/* ==================================================================
   Fidelo — « Mot de passe oublié » (commerçant).
   1. saisie de l'e-mail → lien envoyé par e-mail (même réponse que le
      compte existe ou non) ;
   2. lien → nouveau mot de passe.
   Le lien vaut 15 minutes et ne sert qu'une fois ; seule son empreinte
   est stockée. Changer le mot de passe déconnecte tous les appareils.
   ================================================================== */
require __DIR__ . '/lib.php'; fidelo_session();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');       // le jeton du lien ne part vers aucun autre site
const RESET_TTL = 900;
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$csrf = csrf_token();
$err = ''; $etape = 'demande';

/* Adresse du lien : jamais tirée de la requête (sauf serveur de test local). */
$site = PHP_SAPI === 'cli-server' ? 'http://' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1') : EDITEUR['site'];

/* Commerce désigné par un jeton encore valable, ou null. */
function reset_shop(array $db, string $token): ?array {
  if (!preg_match('/^([A-Za-z0-9_-]{2,40})\.([a-f0-9]{64})$/', $token, $m)) return null;
  $s = shop_ref($db, $m[1]);
  if (!$s || empty($s['pwReset']['h']) || (int)($s['pwReset']['exp'] ?? 0) < now()) return null;
  return hash_equals((string)$s['pwReset']['h'], hash('sha256', $m[2])) ? $s : null;
}

$jeton = (string)($_POST['t'] ?? ($_GET['t'] ?? ''));
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$LOCK = db_lock();
$db = db_load();

if ($post && !hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['_csrf'] ?? ''))) {
  $err = 'Session expirée, réessayez.'; $post = false;
}

if ($jeton !== '') {
  $s = reset_shop($db, $jeton);
  if (!$s) { $etape = 'perime'; }
  else {
    $etape = 'nouveau';
    if ($post) {
      $p1 = (string)($_POST['pass'] ?? ''); $p2 = (string)($_POST['pass2'] ?? '');
      if ($p1 !== $p2) $err = 'Les deux mots de passe ne correspondent pas.';
      elseif (pass_weak($p1)) $err = 'Mot de passe : 8 caractères minimum, et pas une suite facile (12345678, motdepasse…).';
      else {
        $ref = &shop_ref($db, $s['id']);
        $ref['passHash'] = password_hash($p1, PASSWORD_DEFAULT);
        unset($ref['pwReset']);                 // lien à usage unique
        $ref['devices'] = [];                   // appareils de confiance (code PIN) révoqués
        shop_sessions_kill($ref);               // sessions déjà ouvertes fermées
        $mail = mb_strtolower(trim((string)$ref['email']));
        rate_reset($db, 'loginacc:' . $mail);
        rate_reset($db, 'loginpair:' . $mail . '|' . client_ip());
        db_save($db);
        $etape = 'fait';
      }
    }
  }
} elseif ($post) {
  $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
  if (trim((string)($_POST['website'] ?? '')) !== '') $err = 'Erreur, réessayez.';   // piège à robots
  elseif (!email_ok($email)) $err = 'E-mail invalide.';
  elseif (!rate_hit($db, 'oubli:' . client_ip(), 5, 3600)) { $err = 'Trop de demandes, réessayez dans une heure.'; db_save($db); }
  else {
    $liens = [];
    /* 3 e-mails par heure et par adresse : on ne peut pas inonder une boîte. */
    if (rate_hit($db, 'oublimail:' . $email, 3, 3600)) {
      foreach (shops_by_email($db, $email) as $cand) {
        $secret = bin2hex(random_bytes(32));
        $ref = &shop_ref($db, $cand['id']);
        $ref['pwReset'] = ['h' => hash('sha256', $secret), 'exp' => now() + RESET_TTL];
        $liens[] = $ref['name'] . " :\r\n" . $site . $base . '/motdepasse.php?t=' . $cand['id'] . '.' . $secret;
        unset($ref);
      }
    }
    db_save($db);
    if ($liens) {
      $from = EDITEUR['email'];
      $corps = "Bonjour,\r\n\r\nPour choisir un nouveau mot de passe Fidelo, ouvrez ce lien (valable 15 minutes, une seule fois) :\r\n\r\n"
             . implode("\r\n\r\n", $liens)
             . "\r\n\r\nSi vous n'avez rien demandé, ignorez cet e-mail : votre mot de passe ne change pas.\r\n\r\nFidelo";
      $h = "From: Fidelo <$from>\r\nReply-To: $from\r\nContent-Type: text/plain; charset=UTF-8\r\n";
      @mail($email, '=?UTF-8?B?' . base64_encode('Votre mot de passe Fidelo') . '?=', $corps, $h, '-f' . $from);
    }
    $etape = 'envoye';
  }
}
?>
<!doctype html><html lang="fr"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" href="<?= e($base) ?>/favicon.ico" sizes="any"><link rel="icon" type="image/svg+xml" href="<?= e($base) ?>/logo.svg">
<title>Mot de passe oublié — Fidelo</title><meta name="theme-color" content="#000000">
<style>
*{box-sizing:border-box}body{margin:0;background:#000;color:#fff;font-family:"Outfit",system-ui,sans-serif;-webkit-font-smoothing:antialiased}
.wrap{max-width:420px;margin:0 auto;padding:12vh 22px 60px}
h1{font-size:28px;margin:0 0 8px;letter-spacing:-.02em}p{color:#a9b4ae;line-height:1.55;font-size:15px}
label{display:block;font-size:13px;font-weight:600;margin:14px 0 6px}
input{width:100%;padding:13px 14px;border-radius:12px;border:1.5px solid #2a2a2a;background:#111;color:#fff;font-size:15px}
input:focus{outline:none;border-color:#00d64f}
button{width:100%;margin-top:18px;padding:15px;border:0;border-radius:13px;background:#00d64f;color:#000;font-weight:700;font-size:15px;font-family:inherit;cursor:pointer}
.err{border:1px solid #ff5a4f;color:#ff5a4f;padding:11px 13px;border-radius:12px;font-size:14px}
a{color:#00d64f;font-weight:600;text-decoration:none}.hp{position:absolute;left:-9999px}
</style></head><body><div class="wrap" role="main">
<h1>Mot de passe oublié</h1>
<?php if ($err): ?><div class="err"><?= e($err) ?></div><?php endif; ?>

<?php if ($etape === 'demande'): ?>
  <p>Indiquez l'e-mail de votre compte commerçant : vous recevrez un lien pour choisir un nouveau mot de passe.</p>
  <form method="post" action="motdepasse.php">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <input class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
    <label for="em">E-mail</label><input id="em" type="email" name="email" required autocomplete="username">
    <button type="submit">Recevoir le lien</button>
  </form>
<?php elseif ($etape === 'envoye'): ?>
  <p>Si un compte existe avec cette adresse, un e-mail vient de partir. Le lien est valable <b>15 minutes</b>. Pensez à regarder dans les courriers indésirables.</p>
<?php elseif ($etape === 'nouveau'): ?>
  <p>Choisissez votre nouveau mot de passe. Tous vos appareils seront déconnectés.</p>
  <form method="post" action="motdepasse.php">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="t" value="<?= e($jeton) ?>">
    <label for="p1">Nouveau mot de passe</label><input id="p1" type="password" name="pass" required minlength="8" autocomplete="new-password">
    <label for="p2">Confirmez</label><input id="p2" type="password" name="pass2" required minlength="8" autocomplete="new-password">
    <button type="submit">Enregistrer</button>
  </form>
<?php elseif ($etape === 'fait'): ?>
  <p>✓ Mot de passe modifié. Connectez-vous avec le nouveau.</p>
<?php else: ?>
  <p>Ce lien n'est plus valable (15 minutes, une seule utilisation). <a href="motdepasse.php">Demander un nouveau lien</a>.</p>
<?php endif; ?>

<p style="margin-top:28px"><a href="<?= e($base) ?>/index.php">← Retour à la connexion</a></p>
</div></body></html>
