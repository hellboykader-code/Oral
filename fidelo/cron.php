<?php
/* ==================================================================
   Fidelo — tâche planifiée quotidienne (cPanel → Tâches Cron).
   Relance automatique des clients endormis + rapport mensuel e-mail,
   pour TOUS les commerces (même ceux dont le commerçant ne se connecte
   pas). Idempotent : sans danger si lancé plusieurs fois par jour.

   Commande cPanel (1 fois par jour, ex. 10 h) :
     php /home/<compte>/public_html/cron.php
   Ou par URL (si le PHP en ligne de commande n'est pas disponible) :
     https://fidelo.site/cron.php?k=<ADMIN_KEY>
   ================================================================== */
require __DIR__ . '/lib.php';
require __DIR__ . '/gwallet.php';
require __DIR__ . '/relance.php';
require __DIR__ . '/appstore.php';
require __DIR__ . '/instagram.php';

$cli = PHP_SAPI === 'cli';
if (!$cli) {
  $k = (string)($_GET['k'] ?? '');
  $dbk = db_load();
  $okk = rate_hit($dbk, 'cronkey:' . client_ip(), 20, 900); db_save($dbk);
  if (!$okk) { http_response_code(429); exit('429'); }
  if (ADMIN_KEY === '' || $k === '' || !hash_equals(ADMIN_KEY, $k)) { http_response_code(403); exit('403'); }
  header('Content-Type: text/plain; charset=utf-8');
}
@set_time_limit(300);

$t = now();
$ids = array_map(fn($s) => $s['id'], db_load()['shops'] ?? []);
$tot = ['commerces' => 0, 'relances' => 0, 'rapports' => 0];
foreach ($ids as $sid) {
  $L = db_lock($sid);
  try {
    $db = db_load($sid);
    $sa = &shop_ref($db, $sid);
    if ($sa && as_expire($sa)) db_save($db);
    unset($sa);
    $r = daily_auto($db, $sid, $t);
    $tot['commerces']++; $tot['relances'] += $r['relances']; $tot['rapports'] += $r['rapport'] ? 1 : 0;
  } catch (Throwable $e) { error_log('Fidelo cron ' . $sid . ' : ' . $e->getMessage()); }
  if ($L) flock($L, LOCK_UN);
}
echo date('Y-m-d H:i') . ' — ' . json_encode($tot) . "\n";
if (function_exists('aw_purge')) aw_purge();
/* Instagram en dernier : un Reel peut prendre quelques minutes. */
try { echo ig_quotidien() . "\n"; }
catch (Throwable $e) { error_log('Fidelo cron instagram : ' . $e->getMessage()); }
