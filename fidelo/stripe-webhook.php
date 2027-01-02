<?php
/* ==================================================================
   Fidelo — Webhook Stripe (paiement confirmé / échoué / annulé).
   Endpoint PUBLIC (Stripe l'appelle sans cookie) : l'authenticité
   vient UNIQUEMENT de la signature HMAC (st_verify_sig), jamais d'une
   session. Répond toujours 200 dès que l'évènement est traité ou
   ignoré à raison, pour éviter les répétitions inutiles de Stripe.
   URL à saisir dans Stripe → Developers → Webhooks :
     https://votre-domaine/stripe-webhook.php
   Évènements à cocher : checkout.session.completed,
   customer.subscription.updated, customer.subscription.deleted.
   ================================================================== */
require __DIR__ . '/lib.php';
require __DIR__ . '/stripe.php';
require __DIR__ . '/kit.php';

header('Content-Type: application/json; charset=utf-8');

$payload = file_get_contents('php://input') ?: '';
$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

$LOCK = db_lock();
$db = db_load();
$whsec = st_conf($db)['whsec'];

if ($whsec === '' || !st_verify_sig($payload, $sigHeader, $whsec)) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'signature']);
  exit;
}

$event = json_decode($payload, true);
if (!is_array($event) || empty($event['id']) || empty($event['type'])) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'payload']);
  exit;
}

/* Évènement déjà traité (Stripe retente tant qu'il ne reçoit pas 200) : on
   répond 200 sans rien rejouer. */
if (st_event_seen($db, $event['id'])) {
  db_save($db);
  echo json_encode(['ok' => true, 'dup' => true]);
  exit;
}

$obj = $event['data']['object'] ?? [];
$type = $event['type'];

$kitMail = null;
if (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true) && ($obj['metadata']['kind'] ?? '') === 'kit') {
  /* Kit comptoir : enregistre la commande (idempotent par session). */
  $shopId = $obj['client_reference_id'] ?? ($obj['metadata']['shop_id'] ?? '');
  $s = &shop_ref($db, (string)$shopId);
  if ($s) {
    $k = kit_from_session($s, $obj);
    if ($k) $kitMail = [$s['name'] ?? '', $s['email'] ?? '', $k];
  }
} elseif (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)
          && ($obj['payment_status'] ?? '') !== 'unpaid') {
  /* « completed » arrive aussi quand l'argent n'est PAS encore là (virement,
     prélèvement) : on attend alors « async_payment_succeeded ». */
  $shopId = $obj['client_reference_id'] ?? ($obj['metadata']['shop_id'] ?? '');
  $plan   = $obj['metadata']['plan'] ?? '';
  if ($shopId !== '' && in_array($plan, ['mensuel', 'annuel', 'avie'], true)) {
    $s = &shop_ref($db, $shopId);
    if ($s) {
      $avant = $s;
      $s['plan'] = $plan; $s['status'] = 'active'; $s['billing'] = 'stripe'; unset($s['impayeDepuis']);
      if (!empty($obj['customer']) && is_string($obj['customer'])) $s['stripeCustomer'] = $obj['customer'];
      /* Passage à vie depuis un abonnement : on résilie l'ancien abonnement
         pour ne jamais prélever deux fois (best-effort, journalisé si échec). */
      if ($plan === 'avie' && in_array($avant['plan'] ?? '', ['mensuel', 'annuel'], true)
          && !st_cancel_shop($db, $avant)) error_log('fidelo stripe: résiliation impossible ' . $shopId);
    }
  }
} elseif ($type === 'customer.subscription.updated') {
  $shopId = $obj['metadata']['shop_id'] ?? '';
  $st = $obj['status'] ?? '';
  if ($shopId !== '') {
    $s = &shop_ref($db, $shopId);
    /* Stripe ne garantit pas l'ordre des évènements. Un « active » reçu après la
       fin de l'abonnement redonnait le statut « Actif » sans formule payée (accès
       jamais suspendu) ; un impayé de l'ancien abonnement bloquait un commerce
       passé à vie. On ne touche donc qu'à un abonnement Stripe en cours. */
    if ($s && in_array($s['plan'] ?? '', ['mensuel', 'annuel'], true) && !in_array($s['billing'] ?? 'stripe', ['gplay', 'apple'], true)) {
      if (in_array($st, ['past_due', 'unpaid'], true)) {
        if (($s['status'] ?? '') !== 'impaye') $s['impayeDepuis'] = now();
        $s['status'] = 'impaye';
      } elseif ($st === 'active') {
        $s['status'] = 'active'; unset($s['impayeDepuis']);
      }
    }
  }
} elseif ($type === 'customer.subscription.deleted') {
  $shopId = $obj['metadata']['shop_id'] ?? '';
  if ($shopId !== '') {
    $s = &shop_ref($db, $shopId);
    /* L'abonnement s'arrête. Le mois offert ne revient pas ; les clients
       déjà inscrits restent intacts (voir quota_restant() dans lib.php). */
    /* …sauf si le commerce est passé à vie entre-temps, ou paie via Google Play. */
    if ($s && ($s['plan'] ?? '') !== 'avie' && ($s['billing'] ?? 'stripe') === 'stripe') {
      /* Retour réel à Découverte : statut « trial » (et NON « annule », qui
         verrouillerait toute la console du commerçant via require_shop). Le
         commerçant garde l'accès à ses clients, peut exporter ses données et
         se réabonner ; son mois offert étant passé, l'espace est en lecture
         seule jusqu'au paiement (voir shop_readonly / offre_fin). */
      $s['plan'] = 'decouverte'; $s['status'] = 'trial'; $s['billing'] = ''; unset($s['impayeDepuis']);
    }
  }
}

db_save($db);
echo json_encode(['ok' => true]);
/* Prévenir le propriétaire d'une nouvelle commande de kit (après l'écriture). */
if ($kitMail) {
  [$nm, $em, $k] = $kitMail;
  kit_mail(EDITEUR['inbox'], '📦 Nouveau kit Fidelo à ' . ($k['dl'] === 'retrait' ? 'préparer (retrait)' : 'expédier'),
    "Commerce : $nm ($em)\nCommande : {$k['id']} — " . number_format($k['amt'] / 100, 2, ',', ' ') . " €\n"
    . "Mode : " . ($k['dl'] === 'retrait' ? 'retrait à Créteil' : 'livraison') . "\n"
    . "Nom : {$k['name']}\nTéléphone : {$k['tel']}\nAdresse : " . ($k['adr'] ?: '—') . "\n\n"
    . "À traiter dans la console → 📦 Kits.");
}
