import { useFocusEffect, useNavigation } from '@react-navigation/native';
import React, { useCallback, useState } from 'react';
import { Alert, Linking, Text, View } from 'react-native';
import * as api from '../api/client';
import { useAuth } from '../context/AuthContext';
import { Label, Row, Screen } from '../components/ui';
import { Logo } from '../components/Logo';
import { APP_VERSION } from '../config/app';
import { SupportSheet } from '../components/Support';
import { joinQrParams } from '../config/links';
import type { RootStackNavigation } from '../navigation/types';
import { colors, fonts, radius, spacing } from '../theme/theme';

const PLAN_LABEL: Record<string, string> = { decouverte: 'Mois offert', mensuel: 'Mensuel', annuel: 'Annuel', avie: 'À vie' };

export default function MoreScreen() {
  const navigation = useNavigation<RootStackNavigation>();
  const { shop, doLogout } = useAuth();
  const [support, setSupport] = useState(false);
  const [nClients, setNClients] = useState<number | null>(null);

  useFocusEffect(
    useCallback(() => {
      void (async () => {
        const r = await api.home();
        if (r.ok) setNClients(r.nClients);
      })();
    }, [])
  );

  const plan = (shop?.plan as string) ?? 'decouverte';
  const essai = !!shop?.essai;
  const freeMax = (shop?.freeMax as number) ?? 20;
  const limited = plan === 'decouverte' && !essai;
  const planSub = essai
    ? `Jours offerts en illimité${typeof shop?.trialDays === 'number' ? ` · ${shop.trialDays} j restants` : ''}`
    : limited
      ? `${PLAN_LABEL[plan]} · ${nClients ?? '–'} / ${freeMax} clients`
      : `Formule ${PLAN_LABEL[plan] ?? plan} · clients illimités`;
  const ratio = limited && nClients !== null ? Math.min(1, nClients / freeMax) : 1;

  const logout = () =>
    Alert.alert('Se déconnecter ?', 'Vous pourrez revenir avec votre code à 4 chiffres.', [
      { text: 'Annuler', style: 'cancel' },
      { text: 'Se déconnecter', style: 'destructive', onPress: () => doLogout() },
    ]);

  return (
    <Screen scroll tabBar>
      <Text style={{ fontFamily: fonts.bold, fontSize: 44, lineHeight: 46, letterSpacing: -1.8, color: colors.text, paddingHorizontal: spacing(6), paddingTop: spacing(3.5) }}>Réglages</Text>

      <View style={{ marginHorizontal: spacing(6), marginTop: spacing(4), backgroundColor: colors.card, borderRadius: radius.lg, padding: spacing(4), flexDirection: 'row', gap: spacing(3.5), alignItems: 'center' }}>
        <Logo size={56} />
        <View style={{ flex: 1 }}>
          <Text style={{ fontFamily: fonts.bold, fontSize: 21, letterSpacing: -0.6, color: colors.text }} numberOfLines={1}>
            {shop?.name}
          </Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 14, color: colors.muted, marginTop: 2 }} numberOfLines={1}>
            {planSub}
          </Text>
          <View style={{ height: 6, borderRadius: 3, backgroundColor: '#222', marginTop: spacing(2) }}>
            <View style={{ width: `${ratio * 100}%`, height: '100%', borderRadius: 3, backgroundColor: colors.accent }} />
          </View>
        </View>
      </View>

      <Row icon="cube-outline" title="Kit comptoir" sub={shop?.kit ? 'Suivre ma commande' : '1 badge + 1 carte NFC · 19 €'} onPress={() => navigation.navigate('Kit')} />
      <Row icon="star-outline" title="Nos offres" sub="Formules et abonnement" onPress={() => navigation.navigate('Offers')} last />

      <Label>Mon commerce</Label>
      <Row icon="storefront-outline" title="Infos du commerce" sub="Nom, ville, objectif, avis Google" onPress={() => navigation.navigate('ShopInfo')} />
      <Row icon="radio-outline" title="Badge NFC" sub="Limite par jour, badge perdu, aide" onPress={() => navigation.navigate('Nfc')} />
      <Row icon="image-outline" title="Logo" sub="Affiché sur la carte de vos clients" onPress={() => navigation.navigate('Logo')} />
      <Row icon="images-outline" title="Photo de la carte" sub="Votre commerce sur la carte Wallet" onPress={() => navigation.navigate('CardPhoto')} />
      <Row icon="book-outline" title="Mon menu" sub="Facultatif — photos ou carte écrite" onPress={() => navigation.navigate('Menu')} />
      <Row icon="scan-circle-outline" title="QR d’inscription" sub="Vos clients scannent et reçoivent leur carte" onPress={() => { const p = joinQrParams(shop); if (p) navigation.navigate('QrShare', p); }} />
      <Row icon="qr-code-outline" title="Cartes vierges" sub="Préparer des cartes à remettre" onPress={() => navigation.navigate('BlankCards')} />
      <Row icon="trash-outline" title="Corbeille" sub="Clients supprimés (30 jours)" onPress={() => navigation.navigate('Trash')} last />

      <Label>Fidélité</Label>
      <Row icon="gift-outline" title="Récompenses" sub="Le catalogue de vos cadeaux" onPress={() => navigation.navigate('Rewards')} />
      <Row icon="stats-chart-outline" title="Statistiques" sub="Passages, segments, meilleurs clients, export" onPress={() => navigation.navigate('Stats')} />
      <Row icon="heart-outline" title="Relance auto & bilan" sub="Faire revenir les clients absents · bilan du mois" onPress={() => navigation.navigate('Bilan')} />
      <Row icon="person-add-outline" title="Parrainage" sub="Invitez d’autres commerçants" onPress={() => navigation.navigate('Parrainage')} last />

      <Label>Compte</Label>
      <Row icon="shield-checkmark-outline" title="Mot de passe & code" onPress={() => navigation.navigate('Security')} />
      <Row icon="phone-portrait-outline" title="Appareils connectés" onPress={() => navigation.navigate('Devices')} />
      <Row icon="log-out-outline" title="Se déconnecter" onPress={logout} chevron={false} last />

      <Label>Aide</Label>
      <Row icon="headset-outline" title="Contacter le support" sub="Téléphone, WhatsApp ou e-mail" onPress={() => setSupport(true)} />
      <Row icon="document-text-outline" title="Politique de confidentialité" onPress={() => Linking.openURL(`${api.BASE_URL}/confidentialite.php`)} />
      <Row icon="reader-outline" title="Mentions légales" onPress={() => Linking.openURL(`${api.BASE_URL}/mentions-legales.php`)} last />

      <Label>Zone sensible</Label>
      <Row icon="trash-bin-outline" title="Supprimer mon compte" sub="Efface définitivement le commerce et ses clients" danger onPress={() => navigation.navigate('DeleteAccount')} last />

      <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.faint, textAlign: 'center', marginTop: spacing(8) }}>Fidelo {APP_VERSION}</Text>

      <SupportSheet visible={support} onClose={() => setSupport(false)} shopName={shop?.name} />
    </Screen>
  );
}
