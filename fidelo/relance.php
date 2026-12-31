<?php
/* ==================================================================
   Fidelo — Relance automatique des clients endormis + rapport mensuel.
   Fichier de FONCTIONS (aucun point d'entrée) : appelé par api.php
   (au 1er chargement du jour de l'espace commerçant) et par cron.php
   (tâche planifiée quotidienne, pour les commerçants qui ne se
   connectent pas). Les deux chemins sont idempotents.

   Relance : un client venu au moins une fois, absent depuis N jours
   (30 par défaut), reçoit UNE fois par absence un message sur sa carte
   + une notification (s'il les a acceptées) + un petit cadeau en points
   (réglable 0-3). Il ne sera relancé à nouveau qu'après être revenu
   puis reparti N jours. Le retour est compté (stats_roll, lib.php).
   ================================================================== */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/pushlib.php';

const WB_DAYS = [21, 30, 45, 60];
const WB_MAX_RUN = 150;          // clients relancés au plus par passage (le reste au suivant)

function winback_cfg(array $s): array {
  $d = (int)($s['wbDays'] ?? 30);
  return [
    'on'   => ($s['wbOn'] ?? true) !== false,
    'days' => in_array($d, WB_DAYS, true) ? $d : 30,
    'gift' => max(0, min(3, (int)($s['wbGift'] ?? 1))),
    'msg'  => trim((string)($s['wbMsg'] ?? '')),
  ];
}
function winback_text(array $s, array $cfg, string $prenom): string {
  $t = $cfg['msg'] !== '' ? $cfg['msg']
     : 'Vous nous manquez{prenom} ! Repassez nous voir chez {commerce}.';
  $t = str_replace(['{prenom}', '{commerce}'], [$prenom !== '' ? ' ' . $prenom : '', $s['name'] ?? ''], $t);
  if ($cfg['gift'] > 0) $t .= ' ' . ($cfg['gift'] > 1 ? $cfg['gift'] . ' points vous attendent' : '1 point vous attend') . ' sur votre carte 🎁';
  return mb_substr(trim(preg_replace('/\s+/u', ' ', $t)), 0, 220);
}

/* Clients à relancer (indices dans $s['clients']). */
function winback_targets(array $s, int $t): array {
  $cfg = winback_cfg($s);
  if (!$cfg['on']) return [];
  $lim = $t - $cfg['days'] * 86400; $out = [];
  foreach (($s['clients'] ?? []) as $i => $c) {
    if (!empty($c['blank']) || !empty($c['corbeille'])) continue;
    if ((int)($c['visits'] ?? 0) < 1) continue;                 // jamais venu : pas un « endormi »
    $last = (int)($c['last'] ?? 0);
    if ($last <= 0 || $last > $lim) continue;
    if ((int)($c['wbAt'] ?? 0) >= $last) continue;              // déjà relancé pour CETTE absence
    if ($last < $t - 365 * 86400) continue;                     // parti depuis plus d'un an : on n'insiste pas
    $out[] = $i;
    if (count($out) >= WB_MAX_RUN) break;
  }
  return $out;
}

/* Applique la relance dans $db (déjà chargé/hydraté pour $sid) ; le push
   réseau part APRÈS la réponse HTTP (register_shutdown_function). */
function winback_process(array &$db, string $sid, int $t): int {
  $ref = &shop_ref($db, $sid);
  if (!$ref) return 0;
  $cfg = winback_cfg($ref);
  $idx = winback_targets($ref, $t);
  if (!$idx) return 0;
  $push = []; $gw = [];
  foreach ($idx as $i) {
    $c = &$ref['clients'][$i];
    $prenom = explode(' ', trim((string)($c['name'] ?? '')))[0] ?? '';
    $txt = winback_text($ref, $cfg, $prenom);
    if ($cfg['gift'] > 0) $c['points'] = (int)($c['points'] ?? 0) + $cfg['gift'];
    $c['wbAt'] = $t; unset($c['wbBackAt']);
    $c['msg'] = ['title' => 'Vous nous manquez 💚', 'body' => $txt, 'at' => $t];
    $c['notif'] = ['title' => $ref['name'] ?? 'Fidelo', 'body' => $txt, 'url' => '/carte.php?c=' . ($c['card'] ?? ''), 'at' => $t];
    $ref['events'][] = ['at' => $t, 'type' => 'winback', 'cid' => $c['id'], 'pts' => $cfg['gift']];
    if (!empty($c['push'])) $push[] = $c['card'];
    if (function_exists('aw_sync_later')) aw_sync_later($sid, (string)($c['card'] ?? ''));
    if (!empty($c['gw']) && $cfg['gift'] > 0) $gw[] = (string)$c['card'];
    unset($c);
  }
  db_save($db);
  if ($push) winback_push_later($sid, $push);
  if ($gw && function_exists('gw_sync_later')) foreach ($gw as $card) gw_sync_later($sid, $card);
  return count($idx);
}

function winback_push_later(string $sid, array $cards): void {
  register_shutdown_function(function () use ($sid, $cards) {
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
    try { winback_push_now($sid, $cards); } catch (Throwable $e) { /* jamais bloquant */ }
  });
}
/* Lecture seule : PAS de verrou ni d'écriture ici (la requête appelante tient
   encore le verrou du commerce pendant les fonctions d'arrêt → un 2e flock
   bloquerait). Les abonnements expirés sont purgés par push_to_card plus tard. */
function winback_push_now(string $sid, array $cards): int {
  $db = db_load($sid); $ref = shop_ref($db, $sid);
  if (!$ref || empty($db['settings']['vapidPem'])) return 0;
  $want = array_flip($cards); $sent = 0;
  foreach ($ref['clients'] as $c) {
    if (!isset($want[$c['card'] ?? ''])) continue;
    foreach (($c['push'] ?? []) as $sub) {
      $code = push_one($db, $sub);
      if ($code >= 200 && $code < 300) $sent++;
    }
  }
  return $sent;
}

/* ---------------- Rapport mensuel ---------------- */

const MOIS_FR = ['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
function mois_fr(string $ym): string { [$y, $m] = explode('-', $ym); return MOIS_FR[(int)$m - 1] . ' ' . $y; }

/* Chiffres d'un mois (AAAA-MM) pour un commerce hydraté. */
function report_stats(array $s, string $ym): array {
  $m0 = strtotime($ym . '-01 00:00:00'); $m1 = strtotime('+1 month', $m0);
  $st = stats_read($s['id'])['months'][$ym] ?? [];
  $cl = real_clients(array_filter($s['clients'] ?? [], fn($c) => empty($c['corbeille'])));
  $new = 0; $actifs = 0; $fideles = 0;
  foreach ($cl as $c) {
    $cr = (int)($c['created'] ?? 0); $last = (int)($c['last'] ?? 0);
    if ($cr >= $m0 && $cr < $m1) $new++;
    if ($last >= $m0) { $actifs++; if ($cr < $m0) $fideles++; }   // venus pendant/après le mois
  }
  $prevYm = date('Y-m', strtotime('-1 month', $m0));
  $prev = stats_read($s['id'])['months'][$prevYm] ?? [];
  return [
    'ym' => $ym, 'mois' => mois_fr($ym),
    'visites'  => (int)($st['point'] ?? 0),
    'visitesPrev' => (int)($prev['point'] ?? 0),
    'nouveaux' => $new,
    'fideles'  => $fideles,
    'actifs'   => $actifs,
    'cadeaux'  => (int)($st['redeem'] ?? 0),
    'avis'     => (int)($st['avis'] ?? 0),
    'relances' => (int)($st['winback'] ?? 0),
    'retours'  => (int)($st['wbBack'] ?? 0),
    'anniv'    => (int)($st['bday'] ?? 0),
    'total'    => count($cl),
  ];
}

function report_html(array $s, array $r): string {
  $v = $r['visites']; $p = $r['visitesPrev'];
  $evo = $p > 0 ? (int)round(($v - $p) * 100 / $p) : null;
  $evoTxt = $evo === null ? '' : ($evo >= 0 ? '▲ +' . $evo . ' % vs mois précédent' : '▼ ' . $evo . ' % vs mois précédent');
  $tile = fn($n, $l, $big = false) => '<td style="padding:6px;width:50%"><div style="background:' . ($big ? '#00d64f' : '#1b1b1b') . ';border-radius:16px;padding:16px 18px">'
    . '<div style="font-size:' . ($big ? 40 : 30) . 'px;font-weight:800;color:' . ($big ? '#000' : '#fff') . ';line-height:1">' . e($n) . '</div>'
    . '<div style="font-size:13px;color:' . ($big ? '#000' : '#9a9a9a') . ';margin-top:6px">' . e($l) . '</div></div></td>';
  $base = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'fidelo.site');
  $lignes = [];
  if ($r['retours'] > 0) $lignes[] = '💚 <b>' . $r['retours'] . ' client' . ($r['retours'] > 1 ? 's sont revenus' : ' est revenu') . '</b> grâce à la relance automatique (' . $r['relances'] . ' relancé' . ($r['relances'] > 1 ? 's' : '') . ').';
  elseif ($r['relances'] > 0) $lignes[] = '💌 ' . $r['relances'] . ' client' . ($r['relances'] > 1 ? 's absents ont été relancés' : ' absent a été relancé') . ' automatiquement.';
  if ($r['avis'] > 0) $lignes[] = '⭐ <b>' . $r['avis'] . '</b> client' . ($r['avis'] > 1 ? 's ont ouvert' : ' a ouvert') . ' votre page d\'avis Google depuis ' . ($r['avis'] > 1 ? 'leur' : 'sa') . ' carte.';
  if ($r['cadeaux'] > 0) $lignes[] = '🎁 ' . $r['cadeaux'] . ' récompense' . ($r['cadeaux'] > 1 ? 's remises' : ' remise') . ' — autant de clients qui reviendront.';
  if ($r['anniv'] > 0) $lignes[] = '🎂 ' . $r['anniv'] . ' cadeau' . ($r['anniv'] > 1 ? 'x' : '') . ' d\'anniversaire envoyé' . ($r['anniv'] > 1 ? 's' : '') . ' automatiquement.';
  if (!$lignes) $lignes[] = '💡 Astuce : affichez votre QR code bien en vue près de la caisse — chaque client inscrit est un client qui revient.';
  return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
    . '<body style="margin:0;background:#000;font-family:Helvetica,Arial,sans-serif;color:#fff">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#000"><tr><td align="center" style="padding:24px 12px">'
    . '<table role="presentation" width="100%" style="max-width:520px" cellpadding="0" cellspacing="0">'
    . '<tr><td style="padding:0 6px 18px"><span style="display:inline-block;width:30px;height:30px;border-radius:50%;background:#00d64f;color:#000;font-weight:900;text-align:center;line-height:30px;vertical-align:middle">F</span>'
    . ' <b style="font-size:18px;vertical-align:middle">Fidelo</b></td></tr>'
    . '<tr><td style="padding:0 6px"><div style="font-size:14px;color:#9a9a9a">Votre bilan de ' . e($r['mois']) . '</div>'
    . '<div style="font-size:26px;font-weight:800;margin:4px 0 2px">' . e($s['name'] ?? '') . '</div>'
    . ($evoTxt ? '<div style="font-size:13px;color:' . ($evo >= 0 ? '#00d64f' : '#ff7a6e') . '">' . e($evoTxt) . '</div>' : '') . '</td></tr>'
    . '<tr><td style="padding-top:14px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">'
    . '<tr>' . $tile($v, 'passages enregistrés', true) . $tile($r['nouveaux'], 'nouveaux clients') . '</tr>'
    . '<tr>' . $tile($r['fideles'], 'clients fidèles revenus') . $tile($r['total'], 'clients au total') . '</tr>'
    . '</table></td></tr>'
    . '<tr><td style="padding:14px 6px 0"><div style="background:#111;border:1px solid #2a2a2a;border-radius:16px;padding:16px 18px;font-size:14.5px;line-height:1.55;color:#ddd">'
    . implode('<br>', $lignes) . '</div></td></tr>'
    . '<tr><td align="center" style="padding:22px 6px 8px"><a href="' . e($base) . '/" style="display:inline-block;background:#00d64f;color:#000;text-decoration:none;font-weight:800;padding:14px 26px;border-radius:999px">Ouvrir mon espace Fidelo</a></td></tr>'
    . '<tr><td style="padding:16px 6px;font-size:11.5px;color:#777;line-height:1.5;text-align:center">Rapport envoyé automatiquement le 1er de chaque mois. '
    . 'Désactivable dans Réglages → Relance auto & bilan mensuel.<br>' . e(EDITEUR['marque']) . ' · ' . e(EDITEUR['societe']) . '</td></tr>'
    . '</table></td></tr></table></body></html>';
}

function report_send(array $s, string $ym, ?string $to = null): bool {
  $to = $to ?: (string)($s['email'] ?? '');
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
  $r = report_stats($s, $ym);
  $subject = '📊 ' . ($s['name'] ?? 'Votre commerce') . ' — votre bilan de ' . $r['mois'];
  $from = EDITEUR['email'];
  $headers = "From: Fidelo <$from>\r\nReply-To: $from\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n";
  return (bool)@mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', report_html($s, $r), $headers, '-f' . $from);
}

/* Envoi automatique du bilan du mois PRÉCÉDENT, une seule fois (repSent). */
function report_due(array &$db, string $sid, int $t): bool {
  $ref = &shop_ref($db, $sid);
  if (!$ref || ($ref['repOn'] ?? true) === false) return false;
  $prev = date('Y-m', strtotime(date('Y-m-01', $t) . ' -1 month'));
  if (($ref['repSent'] ?? '') === $prev) return false;
  if ((int)($ref['createdAt'] ?? 0) >= strtotime(date('Y-m-01', $t))) { $ref['repSent'] = $prev; db_save($db); return false; } // inscrit ce mois-ci : rien à raconter
  $ref['repSent'] = $prev; db_save($db);   // posé AVANT l'envoi : jamais deux e-mails
  return report_send($ref, $prev);
}

/* Mois offert : 3 e-mails au commerçant, chacun une seule fois — au 20e client,
   7 jours avant la fin du mois, puis à la suspension. */
function quota_rappel(array &$db, string $sid, int $t): int {
  $ref = &shop_ref($db, $sid);
  if (!$ref) return 0;
  $fin = quota_fin($ref);
  if ($fin <= 0) { unset($ref['moisMail']); return 0; }
  $n = count(real_clients($ref['clients'] ?? []));
  $etape = $t >= $fin ? 3 : ($t >= $fin - 7 * 86400 ? 2 : ($n >= PLAN_FREE_MAX && !essai_actif($ref) ? 1 : 0));
  if ((int)($ref['moisMail'] ?? 0) >= $etape) return 0;
  $ref['moisMail'] = $etape;                    // posé AVANT l'envoi : jamais deux e-mails
  db_save($db);
  $j = max(1, (int)ceil(($fin - $t) / 86400)); $le = date('d/m/Y', $fin);
  $sujet = [1 => 'Bravo, déjà ' . PLAN_FREE_MAX . ' clients avec Fidelo',
            2 => 'Votre mois offert se termine dans ' . $j . ' jour' . ($j > 1 ? 's' : ''),
            3 => 'Votre compte Fidelo est suspendu'][$etape];
  $garde = "Rien n'est effacé : vos clients et leurs points sont conservés";
  $corps = [
    1 => "Votre commerce a atteint " . PLAN_FREE_MAX . " clients, le maximum pendant le mois offert.\n\nPour inscrire d'autres clients, choisissez une formule. Vos clients actuels continuent de cumuler leurs points jusqu'au $le, fin de votre mois offert.",
    2 => "Votre mois offert se termine le $le.\n\nPour continuer, choisissez une formule avant cette date. Sinon votre compte sera suspendu : plus d'ajout de points ni de clients. $garde.",
    3 => "Votre mois offert est terminé et aucune formule n'a été choisie : votre compte est suspendu.\n\nVous ne pouvez plus ajouter de points ni de clients. $garde, et tout repart dès le paiement."][$etape];
  mail_texte((string)($ref['email'] ?? ''), $sujet, "Bonjour,\n\n$corps\n\nMensuel : " . TARIFS['mensuel'] . " €/mois — Annuel : " . TARIFS['annuel'] . " €/an — À vie : " . TARIFS['avie'] . " € une seule fois.\n"
    . "Choisir ma formule : " . EDITEUR['site'] . "/index.php (bouton étoile « Nos offres »)\n\n"
    . "Une question ? Répondez à cet e-mail ou appelez le " . EDITEUR['tel'] . ".\n\n— L'équipe " . EDITEUR['marque'] . "\n");
  return $etape;
}
/* e-mail texte (cron.php ne charge pas kit.php) */
function mail_texte(string $to, string $sujet, string $texte): bool {
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
  $from = EDITEUR['email'];
  return (bool)@mail($to, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $texte,
    "From: Fidelo <$from>\r\nReply-To: $from\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n", '-f' . $from);
}

/* Passage quotidien pour un commerce (api.php home + cron.php). */
function daily_auto(array &$db, string $sid, int $t, bool $force = false): array {
  $n = 0; $rep = false;
  $ref = &shop_ref($db, $sid);
  if (!$ref) return ['relances' => 0, 'rapport' => false];
  $day = date('Y-m-d', $t);
  if (!$force && ($ref['autoDay'] ?? '') === $day) return ['relances' => 0, 'rapport' => false, 'deja' => true];
  $ref['autoDay'] = $day; unset($ref);
  db_save($db);
  try { quota_rappel($db, $sid, $t); } catch (Throwable $e) { error_log('Fidelo quota : ' . $e->getMessage()); }
  $s0 = shop_ref($db, $sid);
  if ($s0 && shop_readonly($db, $s0)) return ['relances' => 0, 'rapport' => false];   // compte suspendu : plus de cadeaux automatiques
  /* Anniversaires : avec le badge NFC, un commerçant peut passer des jours sans ouvrir
     son espace. Une seule fois par an et par client (bdayLastYear). */
  try { $ref = &shop_ref($db, $sid); $nb = bday_gifts_process($ref, $t); unset($ref); if ($nb) db_save($db); }
  catch (Throwable $e) { error_log('Fidelo anniversaires : ' . $e->getMessage()); }
  try { $n = winback_process($db, $sid, $t); } catch (Throwable $e) { error_log('Fidelo relance : ' . $e->getMessage()); }
  try { $rep = report_due($db, $sid, $t); } catch (Throwable $e) { error_log('Fidelo rapport : ' . $e->getMessage()); }
  return ['relances' => $n, 'rapport' => $rep];
}
