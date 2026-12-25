<?php
/* ==================================================================
   Fidelo — publication automatique sur Instagram.
   API Instagram « Unified login » (jeton d'utilisateur système Meta,
   graph.facebook.com). Bibliothèque seule : appelée par console.php
   (réglages) et cron.php (1 image par jour, 1 Reel tous les 3 jours).

   File d'attente : dossier ig/ (médias publics, Meta doit pouvoir les
   télécharger) + ig/file.json (ordre de publication, légendes) :
     [{"id":"p01","type":"image","fichier":"p01.jpg","legende":"…"},
      {"id":"r01","type":"reel","fichier":"r01.mp4","legende":"…"}]
   Le jeton reste dans data/db.json : jamais renvoyé au navigateur,
   jamais dans une adresse ni un journal (en-tête Authorization).
   ================================================================== */

if (!defined('IG_API'))   define('IG_API', 'https://graph.facebook.com/v27.0');
if (!defined('IG_MEDIA')) define('IG_MEDIA', 'https://fidelo.site/ig/');
const IG_JOURS_REEL = 3;
const IG_ECHECS_MAX = 3;   // au-delà, l'élément est mis de côté pour ne pas bloquer la file

function ig_conf(array $db): array { return $db['settings']['ig'] ?? []; }

/* Écrit seulement nos clés, sur une base relue à l'instant. */
function ig_patch(array $patch): void {
  $db = db_load();
  $db['settings']['ig'] = array_merge($db['settings']['ig'] ?? [], $patch);
  db_save($db);
}

/* Appel Graph : [code HTTP, réponse décodée]. */
function ig_api(string $token, string $method, string $path, array $params = []): array {
  $url = IG_API . $path;
  if ($method === 'GET' && $params) $url .= '?' . http_build_query($params);
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 60,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
  ]);
  if ($method === 'POST') {
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
  }
  $raw  = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  $j = is_string($raw) ? json_decode($raw, true) : null;
  return [$code, is_array($j) ? $j : []];
}

/* Message d'erreur de Meta, sans jamais recopier le jeton. */
function ig_erreur(int $code, array $j, string $token): string {
  if ($code === 0) return 'Meta injoignable depuis le serveur.';
  $m = (string)($j['error']['error_user_msg'] ?? $j['error']['message'] ?? ('Erreur HTTP ' . $code));
  if ($token !== '') $m = str_replace($token, '…', $m);
  return mb_substr($m, 0, 300);
}

/* Compte Instagram rattaché au jeton. */
function ig_compte(string $token): array {
  [$code, $j] = ig_api($token, 'GET', '/me/assigned_instagram_accounts', ['fields' => 'id,username']);
  $a = $j['data'][0] ?? null;
  if ($code !== 200) return ['ok' => false, 'hint' => ig_erreur($code, $j, $token)];
  if (!$a) return ['ok' => false, 'hint' => 'Aucun compte Instagram rattaché à ce jeton (Meta Business : assignez le compte à l’utilisateur système).'];
  return ['ok' => true, 'id' => (string)$a['id'], 'username' => (string)($a['username'] ?? '')];
}

/* File d'attente lue depuis ig/file.json (fichiers présents seulement). */
function ig_file(): array {
  $f = FIDELO_ROOT . '/ig/file.json';
  $l = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
  return array_values(array_filter(is_array($l) ? $l : [], function ($p) {
    return !empty($p['id']) && in_array($p['type'] ?? '', ['image', 'reel'], true)
      && preg_match('/^[A-Za-z0-9._-]+\.(jpg|jpeg|mp4)$/', (string)($p['fichier'] ?? ''))
      && is_file(FIDELO_ROOT . '/ig/' . $p['fichier']);
  }));
}

function ig_suivant(array $conf, string $type): ?array {
  foreach (ig_file() as $p)
    if ($p['type'] === $type && empty($conf['fait'][$p['id']])
        && ($conf['echecs'][$p['id']] ?? 0) < IG_ECHECS_MAX) return $p;
  return null;
}

function ig_restants(array $conf): array {
  $n = ['image' => 0, 'reel' => 0];
  foreach (ig_file() as $p)
    if (empty($conf['fait'][$p['id']]) && ($conf['echecs'][$p['id']] ?? 0) < IG_ECHECS_MAX) $n[$p['type']]++;
  return $n;
}

/* Publie un élément : conteneur → attente du traitement → publication. */
function ig_publier(array $conf, array $p): array {
  $token = (string)$conf['token'];
  $uid   = (string)$conf['user_id'];
  $url   = IG_MEDIA . rawurlencode($p['fichier']);
  $params = ['caption' => (string)($p['legende'] ?? '')];
  if ($p['type'] === 'reel') { $params['media_type'] = 'REELS'; $params['video_url'] = $url; }
  else $params['image_url'] = $url;

  [$code, $j] = ig_api($token, 'POST', "/$uid/media", $params);
  if ($code !== 200 || empty($j['id'])) return ['ok' => false, 'hint' => ig_erreur($code, $j, $token)];
  $cid = (string)$j['id'];

  /* Meta télécharge puis traite le média (quelques minutes pour un Reel). */
  $statut = '';
  for ($i = 0; $i < 16; $i++) {
    [$code, $j] = ig_api($token, 'GET', "/$cid", ['fields' => 'status_code']);
    $statut = (string)($j['status_code'] ?? '');
    if ($statut === 'FINISHED' || $statut === 'ERROR' || $statut === 'EXPIRED') break;
    sleep($p['type'] === 'reel' ? 15 : 3);
  }
  if ($statut !== 'FINISHED') return ['ok' => false, 'hint' => 'Traitement du média non terminé (' . ($statut ?: 'sans réponse') . ').'];

  [$code, $j] = ig_api($token, 'POST', "/$uid/media_publish", ['creation_id' => $cid]);
  if ($code === 200 && !empty($j['id'])) return ['ok' => true];
  /* Réponse perdue : la publication a pu passer — ne jamais republier à l'aveugle. */
  return ['ok' => false, 'douteux' => $code === 0, 'hint' => ig_erreur($code, $j, $token)];
}

/* Publie le prochain élément d'un type et note le résultat. */
function ig_publier_suivant(string $type): array {
  $conf = ig_conf(db_load());
  if (empty($conf['token']) || empty($conf['user_id'])) return ['ok' => false, 'hint' => 'Aucun jeton enregistré.'];
  $p = ig_suivant($conf, $type);
  if (!$p) return ['ok' => false, 'hint' => $type === 'reel' ? 'Aucun Reel en attente.' : 'Aucune image en attente.'];
  $r = ig_publier($conf, $p);
  $conf = ig_conf(db_load());
  if ($r['ok'] || !empty($r['douteux'])) {
    $fait = $conf['fait'] ?? [];
    $fait[$p['id']] = now();
    ig_patch(['fait' => $fait, ($type === 'reel' ? 'jour_reel' : 'jour_image') => date('Y-m-d')]);
  } else {
    $echecs = $conf['echecs'] ?? [];
    $echecs[$p['id']] = ($echecs[$p['id']] ?? 0) + 1;
    ig_patch(['echecs' => $echecs]);
  }
  ig_patch(['erreur' => $r['ok'] ? '' : date('d/m H:i') . ' — ' . $p['id'] . ' : ' . $r['hint']]);
  return $r + ['id' => $p['id']];
}

/* Tâche quotidienne. Sans danger si lancée plusieurs fois par jour. */
function ig_quotidien(): string {
  $verrou = @fopen(DATA_DIR . '/.lock-instagram', 'c');
  if ($verrou && !flock($verrou, LOCK_EX | LOCK_NB)) return 'instagram : déjà en cours';
  $conf = ig_conf(db_load());
  if (empty($conf['actif']) || empty($conf['token'])) return 'instagram : inactif';
  $auj = date('Y-m-d');
  $res = [];
  if (($conf['jour_image'] ?? '') !== $auj) {
    $r = ig_publier_suivant('image');
    $res[] = 'image ' . ($r['ok'] ? 'publiée' : 'non publiée');
  }
  $dernier = (string)($conf['jour_reel'] ?? '');
  if ($dernier === '' || (strtotime($auj) - strtotime($dernier)) >= IG_JOURS_REEL * 86400 - 3600) {
    $r = ig_publier_suivant('reel');
    $res[] = 'reel ' . ($r['ok'] ? 'publié' : 'non publié');
  }
  /* Prévenir avant que la file soit vide (une fois par jour au plus). */
  $db = db_load();
  $conf = ig_conf($db);
  $n = ig_restants($conf);
  $to = (string)($db['settings']['adminEmail'] ?? '') ?: (string)(EDITEUR['inbox'] ?? '');
  if ($n['image'] <= 5 && ($conf['alerte'] ?? '') !== $auj && $to !== '' && function_exists('mail_texte')) {
    mail_texte($to, 'Fidelo : plus que ' . $n['image'] . ' publication(s) Instagram en attente',
      'Images en attente : ' . $n['image'] . "\nReels en attente : " . $n['reel'] . "\n");
    ig_patch(['alerte' => $auj]);
  }
  return 'instagram : ' . ($res ? implode(', ', $res) : 'rien à faire');
}
