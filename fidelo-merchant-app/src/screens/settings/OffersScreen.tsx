import { isUserCancelledError, useIAP, type Purchase } from 'expo-iap';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Linking, Platform, Text, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Card, Message, NavBar, Pill, Screen, Sub, Title } from '../../components/ui';
import { colors, fonts, spacing } from '../../theme/theme';

/* « Nos offres » : formules Fidelo achetées via Google Play Billing.
   L'achat n'est JAMAIS validé par l'app seule : le jeton d'achat part au
   serveur (api.php?a=gplay_verify), qui interroge Google Play, vérifie
   produit + compte, puis active la formule. Ensuite seulement on termine
   la transaction (finishTransaction = accusé de réception côté Google).
   Un commerce déjà abonné par carte sur fidelo.site ne voit pas d'achat
   (une seule source de paiement, jamais deux prélèvements). */
const SUBS = ['fidelo_mensuel', 'fidelo_annuel'];
const ONE = ['fidelo_avie'];
const OFFRES: { id: string; plan: string; title: string; unit: string; desc: string; best?: boolean }[] = [
  { id: 'fidelo_mensuel', plan: 'mensuel', title: 'Mensuel', unit: '/ mois', desc: 'Sans engagement, résiliable à tout moment.' },
  { id: 'fidelo_annuel', plan: 'annuel', title: 'Annuel', unit: '/ an', desc: 'Plus de 3 mois offerts par rapport au mensuel.', best: true },
  { id: 'fidelo_avie', plan: 'avie', title: 'À vie', unit: 'une seule fois', desc: 'Payé une fois, illimité pour toujours.' },
];
const PLAN_NOM: Record<string, string> = { decouverte: 'Mois offert', mensuel: 'Mensuel', annuel: 'Annuel', avie: 'À vie' };
const ERREURS: Record<string, string> = {
  account: 'Cet achat appartient à un autre compte Google Play.',
  used: 'Cet achat est déjà rattaché à un autre commerce.',
  pending: 'Paiement en attente de validation par Google Play. La formule s’activera dès sa confirmation.',
  inactive: 'Cet achat n’est plus actif.',
  stripe: 'Votre abonnement est déjà géré par carte bancaire sur fidelo.site.',
  gplay_off: 'Paiement Google Play pas encore disponible. Contactez le support.',
  check: 'Google Play ne répond pas pour le moment. Réessayez dans un instant.',
};

export default function OffersScreen() {
  const { shop, refresh } = useAuth();
  const [busy, setBusy] = useState<string | null>(null);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);
  /* load = on attend Google Play ; fin = réponse reçue (ou délai dépassé) */
  const [charge, setCharge] = useState<'load' | 'fin'>('load');
  const [essai, setEssai] = useState(0);
  const finishRef = useRef<((p: Purchase) => Promise<void>) | null>(null);
  const repris = useRef(new Set<string>());

  const plan = (shop?.plan as string) || 'decouverte';
  const billing = (shop?.billing as string) || '';
  const viaStripe = billing === 'stripe' && plan !== 'decouverte';
  const viaPlay = billing === 'gplay' && plan !== 'decouverte';
  const abo = plan === 'mensuel' || plan === 'annuel';
  const fin = (shop?.quotaFin as number) || 0;
  const jour = fin ? new Date(fin * 1000).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' }) : '';
  const etat =
    shop?.alert === 'quota_off'
      ? 'Votre mois offert est terminé : le compte est en pause. Vos clients et leurs points sont conservés, tout reprend dès que vous choisissez une formule.'
      : plan === 'decouverte' && jour
        ? `Jusqu’au ${jour}${shop?.essai ? '' : ', 20 clients au maximum'}. Ensuite, choisissez une formule pour continuer.`
        : '';

  const onPurchase = useCallback(
    async (p: Purchase, reprise = false) => {
      const token = p.purchaseToken;
      if (!token) return;
      repris.current.add(token);
      setBusy(p.productId);
      const r = await api.gplayVerify(p.productId, token);
      if (r.ok) {
        await finishRef.current?.(p).catch(() => undefined);
        await refresh();
        setMsg({ ok: true, text: 'Merci ! Votre formule ' + (OFFRES.find((o) => o.id === p.productId)?.title ?? '') + ' est active. 💚' });
      } else if (!reprise || r.error === 'pending') {
        // à la reprise, l'achat d'un autre commerce du même compte Google reste silencieux
        setMsg({ ok: false, text: ERREURS[r.error ?? ''] ?? api.errorText(r) });
      }
      setBusy(null);
    },
    [refresh]
  );

  const { connected, products, subscriptions, availablePurchases, fetchProducts, getAvailablePurchases, reconnect, requestPurchase, finishTransaction } = useIAP({
    onPurchaseSuccess: (p) => {
      void onPurchase(p);
    },
    onPurchaseError: (e) => {
      setBusy(null);
      if (!isUserCancelledError(e)) setMsg({ ok: false, text: 'Paiement interrompu. Aucun montant n’a été débité.' });
    },
  });

  useEffect(() => {
    finishRef.current = (p: Purchase) => finishTransaction({ purchase: p, isConsumable: false });
  }, [finishTransaction]);

  useEffect(() => {
    if (Platform.OS !== 'android') return;
    let vivant = true;
    // Play Store absent ou muet : on ne laisse pas tourner l'attente sans fin
    const t = setTimeout(() => vivant && setCharge('fin'), 12000);
    if (connected) {
      void Promise.allSettled([fetchProducts({ skus: SUBS, type: 'subs' }), fetchProducts({ skus: ONE, type: 'in-app' })]).then(() => {
        if (vivant) setCharge('fin');
      });
      getAvailablePurchases().catch(() => undefined);
    }
    return () => {
      vivant = false;
      clearTimeout(t);
    };
  }, [connected, essai, fetchProducts, getAvailablePurchases]);

  const reessayer = () => {
    setCharge('load');
    setEssai((n) => n + 1);
    if (!connected) void reconnect();
  };

  /* Achat payé mais jamais confirmé (réseau coupé, app fermée, paiement validé
     plus tard) : on le renvoie au serveur, une fois par ouverture. Sinon Google
     le rembourserait sous 3 jours et la formule ne s'activerait pas. */
  useEffect(() => {
    if (viaStripe || plan === 'avie' || busy) return;
    const p = availablePurchases.find(
      (x) => !!x.purchaseToken && !repris.current.has(x.purchaseToken) && (abo ? ONE : [...SUBS, ...ONE]).includes(x.productId)
    );
    if (!p?.purchaseToken) return;
    repris.current.add(p.purchaseToken);
    void onPurchase(p, true);
  }, [availablePurchases, viaStripe, plan, abo, busy, onPurchase]);

  const prix = (id: string): string | null => {
    const s = subscriptions.find((x) => x.id === id);
    if (s) return s.displayPrice;
    const p = products.find((x) => x.id === id);
    return p ? p.displayPrice : null;
  };

  const acheter = async (id: string) => {
    if (!shop) return;
    setMsg(null);
    setBusy(id);
    const acct = shop.gpAcct as string;
    try {
      if (SUBS.includes(id)) {
        const sub = subscriptions.find((x) => x.id === id);
        const offerToken = sub?.subscriptionOffers?.[0]?.offerTokenAndroid ?? '';
        await requestPurchase({
          type: 'subs',
          request: { google: { skus: [id], obfuscatedAccountId: acct, subscriptionOffers: offerToken ? [{ sku: id, offerToken }] : [] } },
        });
      } else {
        await requestPurchase({ type: 'in-app', request: { google: { skus: [id], obfuscatedAccountId: acct } } });
      }
    } catch (e) {
      setBusy(null);
      if (!isUserCancelledError(e)) setMsg({ ok: false, text: 'Impossible d’ouvrir le paiement Google Play.' });
    }
  };

  /* Déjà abonné (mensuel/annuel) : seul le passage « à vie » s'achète ici ;
     changer de rythme se fait depuis le Play Store. */
  const peut = (id: string) => !viaStripe && plan !== 'avie' && (!abo || id === 'fidelo_avie') && OFFRES.find((o) => o.id === id)?.plan !== plan;

  return (
    <Screen scroll>
      <NavBar />
      <Title>Nos offres</Title>
      <Sub>Clients illimités, cartes Google Wallet, messages, menu, parrainage, badges NFC.</Sub>

      <Card style={{ marginHorizontal: spacing(6), marginTop: spacing(5) }}>
        <Text style={{ color: colors.muted, fontFamily: fonts.medium, fontSize: 12, letterSpacing: 1 }}>FORMULE ACTUELLE</Text>
        <Text style={{ color: colors.text, fontFamily: fonts.bold, fontSize: 20, marginTop: 4 }}>{PLAN_NOM[plan] ?? plan}</Text>
        {etat ? <Text style={{ color: colors.muted, fontFamily: fonts.regular, fontSize: 14, lineHeight: 20, marginTop: 6 }}>{etat}</Text> : null}
        {viaStripe ? (
          <Text style={{ color: colors.muted, fontFamily: fonts.regular, fontSize: 14, marginTop: 6 }}>
            Votre abonnement est géré par carte bancaire sur fidelo.site.
          </Text>
        ) : null}
        {viaPlay ? (
          <Text style={{ color: colors.muted, fontFamily: fonts.regular, fontSize: 14, marginTop: 6 }}>
            Abonnement Google Play — modification ou résiliation depuis le Play Store.
          </Text>
        ) : null}
      </Card>

      {Platform.OS !== 'android' ? (
        <Sub style={{ marginTop: spacing(6) }}>Les formules s’achètent depuis l’application Android.</Sub>
      ) : (
        OFFRES.map((o) => {
          const cur = o.plan === plan;
          const p = prix(o.id);
          const can = peut(o.id);
          return (
            <Card key={o.id} style={{ marginHorizontal: spacing(6), marginTop: spacing(4), borderWidth: o.best || cur ? 1.5 : 0, borderColor: colors.accent }}>
              <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
                <Text style={{ color: colors.text, fontFamily: fonts.bold, fontSize: 18 }}>{o.title}</Text>
                {cur ? <Pill text="Votre formule" /> : o.best ? <Pill text="Le plus avantageux" /> : null}
              </View>
              <View style={{ flexDirection: 'row', alignItems: 'baseline', marginTop: 6 }}>
                {p ? (
                  <Text style={{ color: colors.text, fontFamily: fonts.bold, fontSize: 28 }}>{p}</Text>
                ) : charge === 'load' ? (
                  <ActivityIndicator color={colors.muted} />
                ) : (
                  <Text style={{ color: colors.muted, fontFamily: fonts.medium, fontSize: 16 }}>Prix indisponible</Text>
                )}
                <Text style={{ color: colors.muted, fontFamily: fonts.regular, fontSize: 14, marginLeft: 6 }}>{o.unit}</Text>
              </View>
              <Text style={{ color: colors.muted, fontFamily: fonts.regular, fontSize: 14, marginTop: 4 }}>{o.desc}</Text>
              {can ? (
                <Button
                  title={o.id === 'fidelo_avie' && abo ? 'Passer à vie' : 'Choisir ' + o.title}
                  variant={o.best ? 'primary' : 'secondary'}
                  size="md"
                  style={{ marginTop: spacing(4) }}
                  loading={busy === o.id}
                  disabled={!p || (busy !== null && busy !== o.id)}
                  onPress={() => acheter(o.id)}
                />
              ) : null}
            </Card>
          );
        })
      )}

      {Platform.OS === 'android' && charge === 'fin' && OFFRES.some((o) => !prix(o.id)) ? (
        <>
          <Sub style={{ marginTop: spacing(5) }}>Google Play n’a pas encore communiqué tous les prix.</Sub>
          <Button title="Réessayer" variant="secondary" style={{ marginHorizontal: spacing(6), marginTop: spacing(3) }} onPress={reessayer} />
        </>
      ) : null}
      {viaPlay && Platform.OS === 'android' ? (
        <Button
          title="Gérer sur Google Play"
          variant="secondary"
          style={{ marginHorizontal: spacing(6), marginTop: spacing(5) }}
          onPress={() => Linking.openURL('https://play.google.com/store/account/subscriptions')}
        />
      ) : null}
      <Message text={msg?.text} ok={msg?.ok} />
      <Sub style={{ marginTop: spacing(4) }}>Paiement sécurisé par Google Play. Les abonnements se renouvellent automatiquement et se résilient à tout moment depuis le Play Store.</Sub>
      <Sub style={{ marginTop: spacing(3), marginBottom: spacing(8) }}>
        <Text style={{ color: colors.text, textDecorationLine: 'underline' }} onPress={() => Linking.openURL(`${api.BASE_URL}/confidentialite.php`)}>
          Politique de confidentialité
        </Text>
        {'  ·  '}
        <Text style={{ color: colors.text, textDecorationLine: 'underline' }} onPress={() => Linking.openURL(`${api.BASE_URL}/mentions-legales.php`)}>
          Mentions légales
        </Text>
      </Sub>
    </Screen>
  );
}
