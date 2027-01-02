<?php
/* ==================================================================
   Fidelo — « Trouver ma boutique sur Google » (Google Places API, New).
   Fichier séparé : moteur de recherche + petit point d'entrée JSON.

   - La clé Google est réglée par le propriétaire dans console.php
     (bouton « 📍 Google Places »), stockée dans db.json → settings.places,
     jamais envoyée au navigateur ni écrite dans un fichier.
   - Les résultats d'une recherche sont gardés EN SESSION : à
     l'enregistrement, le serveur ne fait confiance qu'à un placeId qu'il a
     lui-même reçu de Google (impossible d'injecter une fausse adresse ou de
     fausses coordonnées depuis le navigateur).
   - Inclus par inscription.php et api.php (fonctions places_*), et
     appelable directement : lieu.php?a=status | a=search (POST q, X-CSRF).
   ================================================================== */
if (!function_exists('db_load')) require __DIR__ . '/lib.php';

function places_key(array $db): string { return (string)($db['settings']['places']['key'] ?? ''); }
function places_on(array $db): bool { return places_key($db) !== ''; }

/* Recherche texte (nom + ville/adresse). Retourne [] si rien / erreur.
   Champs demandés au strict minimum (id, nom, adresse, position). */
function places_search(array $db, string $q, ?int &$code = null, ?string &$gerr = null): array {
  $key = places_key($db); $code = 0; $gerr = '';
  if ($key === '' || mb_strlen($q) < 3) return [];
  $ch = curl_init('https://places.googleapis.com/v1/places:searchText');
  curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8,
    CURLOPT_HTTPHEADER => [
      'Content-Type: application/json',
      'X-Goog-Api-Key: ' . $key,
      'X-Goog-FieldMask: places.id,places.displayName,places.formattedAddress,places.location',
    ],
    CURLOPT_POSTFIELDS => json_encode(['textQuery' => mb_substr($q, 0, 120),
      'languageCode' => 'fr', 'regionCode' => 'FR', 'pageSize' => 6]),
  ]);
  $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  if ($code !== 200 || !$raw) {
    /* Raison exacte renvoyée par Google (SERVICE_DISABLED, API_KEY_SERVICE_BLOCKED,
       BILLING_DISABLED…) — sert au diagnostic de la console, jamais montrée au public. */
    $j = json_decode((string)$raw, true);
    $reason = '';
    foreach (($j['error']['details'] ?? []) as $d) if (!empty($d['reason'])) { $reason = (string)$d['reason']; break; }
    $gerr = trim($reason . ' ' . mb_substr((string)($j['error']['message'] ?? ''), 0, 300));
    return [];
  }
  $out = [];
  foreach ((json_decode($raw, true)['places'] ?? []) as $p) {
    $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($p['id'] ?? ''));
    if ($id === '') continue;
    $out[] = ['id' => $id, 'name' => (string)($p['displayName']['text'] ?? ''),
              'address' => (string)($p['formattedAddress'] ?? ''),
              'lat' => (float)($p['location']['latitude'] ?? 0), 'lng' => (float)($p['location']['longitude'] ?? 0)];
  }
  return $out;
}

/* Mémorise les résultats en session (30 derniers lieux vus). */
function places_remember(array $list): void {
  fidelo_session();
  $mem = $_SESSION['places'] ?? [];
  foreach ($list as $p) { unset($mem[$p['id']]); $mem[$p['id']] = $p; }
  $_SESSION['places'] = array_slice($mem, -30, null, true);
}
/* Lieu choisi : uniquement s'il vient d'une recherche faite dans CETTE session. */
function places_pick(string $id): ?array {
  fidelo_session();
  $id = preg_replace('/[^A-Za-z0-9_-]/', '', $id);
  return $id !== '' ? ($_SESSION['places'][$id] ?? null) : null;
}

/* ---------------- point d'entrée direct ---------------- */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  fidelo_session();
  $a = $_GET['a'] ?? ($_POST['a'] ?? '');
  $db = db_load();
  if ($a === 'status') json_out(['ok' => true, 'on' => places_on($db)]);
  if ($a === 'search') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'method'], 405);
    csrf_check();
    if (!places_on($db)) json_out(['ok' => false, 'error' => 'off'], 503);
    /* Anti-abus : chaque recherche coûte un appel Google sur la clé du
       propriétaire. Verrou court (compteur seulement), relâché AVANT l'appel
       réseau pour ne jamais bloquer les autres commerces pendant ce temps. */
    $LOCK = db_lock(); $db = db_load();
    $ok = rate_hit($db, 'places:' . client_ip(), 25, 3600);
    db_save($db);
    if ($LOCK) { flock($LOCK, LOCK_UN); fclose($LOCK); }
    if (!$ok) json_out(['ok' => false, 'error' => 'ratelimit'], 429);
    $list = places_search($db, trim((string)($_POST['q'] ?? '')), $code);
    if (!$list && $code !== 200) json_out(['ok' => false, 'error' => 'google', 'code' => $code], 502);
    places_remember($list);
    json_out(['ok' => true, 'places' => array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'], 'address' => $p['address']], $list)]);
  }
  json_out(['ok' => false, 'error' => 'unknown_action'], 400);
}
