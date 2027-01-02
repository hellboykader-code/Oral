<?php
/* Fidelo — suppression définitive d'un compte commerçant.
   Fichier séparé de lib.php pour que la mise en ligne n'écrase jamais
   lib.php du serveur (qui porte la clé ADMIN_KEY réglée à la main). */

/* ================================================================
   SUPPRESSION DE COMPTE COMMERÇANT (exigence Google Play + RGPD)
   Efface définitivement : fiche du commerce (index), fichier de ses
   clients (shard), ses cartes dans l'index global, son logo/bandeau.
   Les sauvegardes quotidiennes (data/backups) tournent sur 30 jours :
   les données y disparaissent d'elles-mêmes à l'issue de ce délai.
   L'abonnement Stripe éventuel doit être résilié AVANT (stripe.php).
   ================================================================ */
function shop_delete_account(array &$db, string $id): int {
  $nCli = 0;
  foreach ($db['shops'] as $o) if ($o['id'] === $id) { $nCli = (int)($o['nClients'] ?? count(real_clients($o['clients'] ?? []))); break; }
  $db['shops'] = array_values(array_filter($db['shops'], fn($o) => $o['id'] !== $id));
  db_save($db);
  $cartes = array_keys(array_filter(cards_load(), fn($s) => $s === $id));
  cards_sync($id, []);                                          // retire ses cartes de l'index global
  @unlink(shard_file($id));                                     // clients + historique
  @unlink(stats_file($id));                                     // compteurs mensuels
  $BL = db_lock('badges');                                      // badges NFC du commerce (et leurs clés)
  $bg = jread(DATA_DIR . '/badges.json');
  if (is_array($bg)) {
    $reste = array_filter($bg, fn($b) => ($b['shop'] ?? '') !== $id);
    if (count($reste) !== count($bg)) jwrite(DATA_DIR . '/badges.json', $reste);
  }
  if ($BL) flock($BL, LOCK_UN);
  foreach (glob(DATA_DIR . '/brand/' . preg_replace('/[^A-Za-z0-9_-]/', '', $id) . '-*') ?: [] as $f) @unlink($f);
  @unlink(DATA_DIR . '/.lock-' . preg_replace('/[^A-Za-z0-9_-]/', '', $id));
  if (function_exists('aw_purge')) aw_purge(array_map('strval', $cartes));   // iPhone inscrits aux mises à jour
  return $nCli;
}
