import { isUserCancelledError, useIAP, type Purchase } from 'expo-iap';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Alert, Linking, Platform, Text, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Card, Message, NavBar, Pill, Screen, Sub, Title } from '../../components/ui';
import { colors, fonts, spacing } from '../../theme/theme';

/* « Nos offres » : formules Fidelo achetées via Google Play (Android) ou
   l'App Store (iPhone). L'achat n'est JAMAIS validé par l'app seule : la
   preuve d'achat part au serveur (gplay_verify / apple_verify), qui vérifie
   produit + compte, puis active la formule. Ensuite seulement on termine
   la transaction (finishTransaction).
   ⚠️ iPhone : aucun nom d'une autre plateforme à l'écran (règle Apple 2.3.10).
   Un commerce déjà abonné par carte sur fidelo.site ne voit pas d'achat
   (une seule source de paiement, jamais deux prélèvements). */
const IOS = Platform.OS === 'ios';
const STORE = IOS ? 'l’App Store' : 'Google Play';
const COMPTE = IOS ? 'compte Apple' : 'compte Google Play';
const EULA = 'https://www.apple.com/legal/internet-services/itunes/dev/stdeula/';
const GERER = IOS ? 'https://apps.apple.com/account/subscriptions' : 'https://play.google.com/store/account/subscriptions';
const SUBS = ['fidelo_mensuel', 'fidelo_annuel'];
const ONE = ['fidelo_avie'];
const OFFRES: { id: string; plan: string; title: string; unit: string; desc: string; best?: boolean }[] = [
  { id: 'fidelo_mensuel', plan: 'mensuel', title: 'Mensuel', unit: '/ mois', desc: 'Sans engagement, résiliable à tout moment.' },
  { id: 'fidelo_annuel', plan: 'annuel', title: 'Annuel', unit: '/ an', desc: 'Plus de 3 mois offerts par rapport au mensuel.', best: true },
  { id: 'fidelo_avie', plan: 'avie', title: 'À vie', unit: 'une seule fois', desc: 'Payé une fois, illimité pour toujours.' },
];
const PLAN_NOM: Record<string, string> = { decouverte: 'Mois offert', mensuel: 'Mensuel', annuel: 'Annuel', avie: 'À vie' };
const ERREURS: Record<string, string> = {
  account: `Cet achat a été fait pour un autre commerce avec ce ${COMPTE}.`,
  used: 'Cet achat est déjà rattaché à un autre commerce.',
  pending: `Paiement en attente de validation par ${STORE}. La formule s’activera dès sa confirmation.`,
  inactive: 'Cet achat n’est plus actif.',
  stripe: 'Votre abonnement est déjà payé par carte bancaire.',
  gplay_off: 'Paiement pas encore disponible. Contactez le support.',
  check: 'Achat non vérifié pour le moment. Réessayez dans un instant.',
};

export default function OffersScreen() {
  const { shop, refresh } = useAuth();
  const [busy, setBusy] = useState<string | null>(null);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);
  /* load = on attend la boutique ; fin = réponse reçue (ou délai dépassé) */
  const [charge, setCharge] = useState<'load' | 'fin'>('load');
  const [essai, setEssai] = useState(0);
  const finishRef = useRef<((p: Purchase) => Promise<void>) | null>(null);
  const repris = useRef(new Set<string>());
  const demande = useRef(false); // « Restaurer » touché : ses erreurs doivent se voir

  const plan = (shop?.plan as string) || 'decouverte';
  const billing = (shop?.billing as string) || '';
  const viaStripe = billing === 'stripe' && plan !== 'decouverte';
  const viaStore = billing === (IOS ? 'apple' : 'gplay') && plan !== 'decouverte';
  // formule prise dans l'autre application (Android ↔ iPhone) : rien à vendre ici
  const ailleurs = billing === (IOS ? 'gplay' : 'apple') && plan !== 'decouverte';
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
      const r = IOS ? await api.appleVerify(token) : await api.gplayVerify(p.productId, token);
      if (r.ok) {
        await finishRef.current?.(p).catch(() => undefined);
        await refresh();
        setMsg({ ok: true, text: 'Merci ! Votre formule ' + (OFFRES.find((o) => o.id === p.productId)?.title ?? '') + ' est active. 💚' });
        // Apple interdit au serveur de résilier : sans ce rappel, le client paierait encore l'abonnement
        if (r.resilier)
          Alert.alert('Pensez à résilier', 'Votre formule « À vie » est active. Résiliez votre ancien abonnement dans les réglages Apple pour ne plus être prélevé.', [
            { text: 'Plus tard', style: 'cancel' },
            { text: 'Résilier', onPress: () => void Linking.openURL(GERER) },
          ]);
      } else if (!reprise || demande.current || r.error === 'pending') {
        // à la reprise, l'achat d'un autre commerce du même compte Google reste silencieux
        setMsg({ ok: false, text: ERREURS[r.error ?? ''] ?? api.errorText(r) });
      }
      setBusy(null);
    },
    [refresh]
  );

  const { connected, products, subscriptions, availablePurchases, fetchProducts, getAvailablePurchases, restorePurchases, reconnect, requestPurchase, finishTransaction } = useIAP({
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
    let vivant = true;
    // boutique absente ou muette : on ne laisse pas tourner l'attente sans fin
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
    if (viaStripe || ailleurs || plan === 'avie' || busy) return;
    const p = availablePurchases.find(
      (x) => !!x.purchaseToken && !repris.current.has(x.purchaseToken) && (abo ? ONE : [...SUBS, ...ONE]).includes(x.productId)
    );
    if (!p?.purchaseToken) return;
    repris.current.add(p.purchaseToken);
    void onPurchase(p, true);
  }, [availablePurchases, viaStripe, ailleurs, plan, abo, busy, onPurchase]);

  /* Bouton exigé par Apple : nouvel iPhone, réinstallation, autre appareil.
     On oublie les achats déjà tentés pour que la reprise ci-dessus les revoie. */
  const restaurer = async () => {
    setMsg(null);
    setBusy('restaurer');
    repris.current.clear();
    demande.current = true;
    try {
      await restorePurchases();
      setMsg({ ok: true, text: 'Recherche terminée. Un achat encore valable s’active automatiquement.' });
    } catch {
      setMsg({ ok: false, text: 'Restauration impossible pour le moment. Réessayez.' });
    }
    setBusy(null);
  };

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
      if (IOS) {
        // jeton propre au commerce : rattache l'achat au bon compte Fidelo
        const apple = { sku: id, appAccountToken: shop.apAcct as string };
        await requestPurchase(SUBS.includes(id) ? { type: 'subs', request: { apple } } : { type: 'in-app', request: { apple } });
      } else if (SUBS.includes(id)) {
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
      if (!isUserCancelledError(e)) setMsg({ ok: false, text: `Impossible d’ouvrir le paiement ${STORE}.` });
    }
  };

  /* Déjà abonné (mensuel/annuel) : seul le passage « à vie » s'achète ici ;
     changer de rythme se fait depuis la boutique (Google Play ou réglages Apple). */
  const peut = (id: string) => !viaStripe && !ailleurs && plan !== 'avie' && (!abo || id === 'fidelo_avie') && OFFRES.find((o) => o.id === id)?.plan !== plan;

  return (
    <Screen scroll>
      <NavBar />
      <Title>Nos offres</Title>
      <Sub>Clients illimités, cartes dans le téléphone de vos clients, messages, menu, parrainage, badges NFC.</Sub>

      <Card style={{ marginHorizontal: spacing(6), marginTop: spacing(5) }}>
        <Text style={{ color: colors.muted, fontFamily: fonts.medium, fontSize: 12, letterSpacing: 1 }}>FORMULE ACTUELLE</Text>
        <Text style={{ color: colors.text, fontFamily: fonts.bold, fontSize: 20, marginTop: 4 }}>{PLAN_NOM[plan] ?? plan}</Text>
        {etat ? <Text style={{ color: colors.muted, fontFamily: fonts.regular, fontSize: 14, lineHeight: 20, marginTop: 6 }}>{etat}</Text> : null}
        {viaStripe ? (
          <Text style={{ color: colors.muted, fontFamily: fonts.regular, fontSize: 14, marginTop: 6 }}>
            Votre abonnement est payé par carte bancaire.
          </Text>
        ) : null}
        {viaStore && abo ? (
          <Text style={{ color: colors.muted, fontFamily: fonts.regular, fontSize: 14, marginTop: 6 }}>
            {IOS ? 'Modification ou résiliation dans Réglages → votre nom → Abonnements.' : 'Abonnement Google Play : modification ou résiliation depuis le Play Store.'}
          </Text>
        ) : null}
        {ailleurs ? (
          <Text style={{ color: colors.muted, fontFamily: fonts.regular, fontSize: 14, marginTop: 6 }}>
            Cette formule a été prise sur un autre appareil. Elle se gère depuis celui-ci.
          </Text>
        ) : null}
      </Card>

      {OFFRES.map((o) => {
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
        })}

      {charge === 'fin' && OFFRES.some((o) => !prix(o.id)) ? (
        <>
          <Sub style={{ marginTop: spacing(5) }}>{IOS ? 'L’App Store' : 'Google Play'} n’a pas encore communiqué tous les prix.</Sub>
          <Button title="Réessayer" variant="secondary" style={{ marginHorizontal: spacing(6), marginTop: spacing(3) }} onPress={reessayer} />
        </>
      ) : null}
      {viaStore && abo ? (
        <Button
          title={IOS ? 'Gérer mon abonnement' : 'Gérer sur Google Play'}
          variant="secondary"
          style={{ marginHorizontal: spacing(6), marginTop: spacing(5) }}
          onPress={() => Linking.openURL(GERER)}
        />
      ) : null}
      {IOS && !viaStripe && !ailleurs ? (
        <Button
          title="Restaurer mes achats"
          variant="secondary"
          style={{ marginHorizontal: spacing(6), marginTop: spacing(4) }}
          loading={busy === 'restaurer'}
          disabled={busy !== null && busy !== 'restaurer'}
          onPress={restaurer}
        />
      ) : null}
      <Message text={msg?.text} ok={msg?.ok} />
      <Sub style={{ marginTop: spacing(4) }}>
        {IOS
          ? 'Le paiement est prélevé sur votre compte Apple à la confirmation. L’abonnement mensuel ou annuel se renouvelle automatiquement au même prix, sauf résiliation au moins 24 heures avant la fin de la période, dans Réglages → votre nom → Abonnements.'
          : 'Paiement sécurisé par Google Play. Les abonnements se renouvellent automatiquement et se résilient à tout moment depuis le Play Store.'}
      </Sub>
      <Sub style={{ marginTop: spacing(3), marginBottom: spacing(8) }}>
        <Text style={{ color: colors.text, textDecorationLine: 'underline' }} onPress={() => Linking.openURL(`${api.BASE_URL}/confidentialite.php`)}>
          Politique de confidentialité
        </Text>
        {'  ·  '}
        {IOS ? (
          <>
            <Text style={{ color: colors.text, textDecorationLine: 'underline' }} onPress={() => Linking.openURL(EULA)}>
              Conditions d’utilisation
            </Text>
            {'  ·  '}
          </>
        ) : null}
        <Text style={{ color: colors.text, textDecorationLine: 'underline' }} onPress={() => Linking.openURL(`${api.BASE_URL}/mentions-legales.php`)}>
          Mentions légales
        </Text>
      </Sub>
    </Screen>
  );
}
