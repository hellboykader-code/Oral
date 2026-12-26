<?php
/* ==================================================================
   Fidelo — « publie maintenant » pour l'assistant du propriétaire.
   Clé dédiée, à droits réduits : lire l'état de la file Instagram et
   publier le prochain élément. Rien d'autre (ni console, ni données).
   Le serveur ne garde que l'empreinte SHA-256 de la clé, dans
   ig/agent.json (l'extension .json est bloquée par le .htaccess).
   Pour couper l'accès : supprimer ig/agent.json.
   ================================================================== */
require __DIR__ . '/lib.php';
require __DIR__ . '/instagram.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_out(['ok'=>false,'error'=>'method'], 405);

$db = db_load();
$passe = rate_hit($db, 'igagent:' . client_ip(), 20, 3600); db_save($db);
if (!$passe) json_out(['ok'=>false,'error'=>'ratelimit'], 429);

$f = __DIR__ . '/ig/agent.json';
$attendu = is_file($f) ? (string)(json_decode((string)file_get_contents($f), true)['sha256'] ?? '') : '';
$cle = (string)($_SERVER['HTTP_X_FIDELO_AGENT'] ?? '');
if (strlen($attendu) !== 64 || $cle === '' || !hash_equals($attendu, hash('sha256', $cle)))
  json_out(['ok'=>false,'error'=>'cle'], 403);

$a = is_string($_POST['a'] ?? null) ? $_POST['a'] : 'etat';
$type = ($_POST['type'] ?? '') === 'reel' ? 'reel' : 'image';

if ($a === 'publier') {
  /* Même verrou que la tâche planifiée : jamais deux publications à la fois. */
  $verrou = @fopen(DATA_DIR . '/.lock-instagram', 'c');
  if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) json_out(['ok'=>false,'hint'=>'Une publication est déjà en cours.']);
  $db = db_load();
  $passe = rate_hit($db, 'igagent-publier', 6, 86400); db_save($db);
  if (!$passe) json_out(['ok'=>false,'hint'=>'Limite atteinte : 6 publications à la demande par jour.'], 429);
  @set_time_limit(300);
  ignore_user_abort(true);
  json_out(ig_publier_suivant($type));
}

$conf = ig_conf(db_load());
$p = ig_suivant($conf, $type);
json_out([
  'ok'       => true,
  'pret'     => !empty($conf['token']),
  'compte'   => (string)($conf['username'] ?? ''),
  'auto'     => !empty($conf['actif']),
  'attente'  => ig_restants($conf),
  'suivant'  => $p ? ['id'=>$p['id'], 'fichier'=>$p['fichier'], 'legende'=>$p['legende'] ?? ''] : null,
  'erreur'   => (string)($conf['erreur'] ?? ''),
]);
