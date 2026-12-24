<?php
/* ==================================================================
   Fidelo — Kit comptoir (1 badge NFC + 1 carte de comptoir NFC), 19 €.
   Bien PHYSIQUE : payé par Stripe Checkout (paiement unique), y compris
   depuis l'application mobile (les biens physiques sont hors facturation
   Google Play / Apple). Deux modes : livraison offerte en France, ou
   retrait chez l'éditeur. La commande n'est enregistrée QUE par le
   webhook Stripe signé (kit_from_session), jamais par le navigateur.
   Nécessite lib.php + stripe.php.
   ================================================================== */

const KIT_PRIX = 1900;   // centimes TTC (TVA non applicable, art. 293 B du CGI)
const KIT_NOM  = 'Kit comptoir Fidelo';
const KIT_DESC = '1 badge NFC + 1 carte de comptoir NFC avec votre QR code';
const KIT_ST   = ['paye' => 'Payé — en préparation', 'expedie' => 'Expédié', 'pret' => 'Prêt à retirer',
                  'remis' => 'Reçu', 'annule' => 'Annulé'];

function kit_retrait_txt(): string {
  return EDITEUR['societe'] . ' — ' . EDITEUR['adresse'] . ', ' . EDITEUR['cp_ville'] . ' (sur rendez-vous : ' . EDITEUR['tel'] . ')';
}

/* Dernière commande valable (non annulée) du commerce, ou null. */
function kit_last(array $s): ?array {
  $l = $s['kits'] ?? [];
  for ($i = count($l) - 1; $i >= 0; $i--) if (($l[$i]['st'] ?? '') !== 'annule') return $l[$i];
  return null;
}

/* Session Stripe Checkout pour le kit. $dl = livraison | retrait. */
function kit_checkout_url(array $db, array $shop, string $dl): array {
  if (!in_array($dl, ['livraison', 'retrait'], true)) return ['ok' => false, 'error' => 'dl'];
  $origin = (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
  $base = $origin . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
  $meta = ['kind' => 'kit', 'shop_id' => $shop['id'], 'delivery' => $dl];
  $params = [
    'mode' => 'payment',
    'line_items' => [[
      'price_data' => ['currency' => 'eur', 'unit_amount' => KIT_PRIX,
        'product_data' => ['name' => KIT_NOM, 'description' => KIT_DESC]],
      'quantity' => 1,
    ]],
    'success_url' => $base . '/index.php?kit=ok',
    'cancel_url'  => $base . '/index.php?kit=0',
    'client_reference_id' => $shop['id'],
    'customer_email' => $shop['email'],
    'metadata' => $meta,
    'payment_intent_data' => ['metadata' => $meta, 'description' => KIT_NOM],
    'phone_number_collection' => ['enabled' => 'true'],
    'invoice_creation' => ['enabled' => 'true'],
    'locale' => 'fr',
  ];
  if ($dl === 'livraison') {
    $params['shipping_address_collection'] = ['allowed_countries' => ['FR']];
    $params['shipping_options'] = [['shipping_rate_data' => [
      'display_name' => 'Livraison offerte (La Poste)', 'type' => 'fixed_amount',
      'fixed_amount' => ['amount' => 0, 'currency' => 'eur']]]];
  } else {
    $params['custom_text'] = ['submit' => ['message' => 'Retrait : ' . kit_retrait_txt()]];
  }
  $r = st_api($db, 'POST', '/checkout/sessions', $params);
  if ($r['code'] < 200 || $r['code'] >= 300) return ['ok' => false, 'error' => $r['body']['error']['message'] ?? 'checkout'];
  return ['ok' => true, 'url' => $r['body']['url']];
}

/* Webhook checkout.session.completed d'un kit → commande sur le commerce.
   Idempotent par id de session. Retourne la commande créée (ou null). */
function kit_from_session(array &$s, array $obj): ?array {
  if (($obj['payment_status'] ?? '') !== 'paid') return null;
  $sess = (string)($obj['id'] ?? '');
  foreach ($s['kits'] ?? [] as $k) if ($sess !== '' && ($k['sess'] ?? '') === $sess) return null;
  $cd = $obj['customer_details'] ?? [];
  $sh = $obj['collected_information']['shipping_details'] ?? ($obj['shipping_details'] ?? null);
  $adr = is_array($sh) ? ($sh['address'] ?? []) : [];
  $cut = fn($v, $n) => mb_substr(trim((string)$v), 0, $n);
  $k = [
    'id'   => strtoupper(bin2hex(random_bytes(3))),
    'sess' => $sess,
    'at'   => now(),
    'st'   => 'paye',
    'dl'   => ($obj['metadata']['delivery'] ?? '') === 'retrait' ? 'retrait' : 'livraison',
    'amt'  => (int)($obj['amount_total'] ?? KIT_PRIX),
    'name' => $cut(is_array($sh) && !empty($sh['name']) ? $sh['name'] : ($cd['name'] ?? ''), 80),
    'tel'  => $cut($cd['phone'] ?? '', 30),
    'mail' => $cut($cd['email'] ?? '', 120),
    'adr'  => $adr ? $cut(implode(', ', array_filter([$adr['line1'] ?? '', $adr['line2'] ?? '',
                trim(($adr['postal_code'] ?? '') . ' ' . ($adr['city'] ?? '')), $adr['country'] ?? ''])), 240) : '',
  ];
  $s['kits'][] = $k;
  if (count($s['kits']) > 10) $s['kits'] = array_slice($s['kits'], -10);
  return $k;
}

/* E-mail simple (best-effort, comme le bilan mensuel). */
function kit_mail(string $to, string $subject, string $text): bool {
  if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
  $from = EDITEUR['email'];
  $h = "From: Fidelo <$from>\r\nReply-To: $from\r\nContent-Type: text/plain; charset=UTF-8\r\n";
  return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text, $h, '-f' . $from);
}
