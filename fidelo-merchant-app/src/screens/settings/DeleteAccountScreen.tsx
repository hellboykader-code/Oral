import React, { useState } from 'react';
import { Alert, Linking, Text, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Field, Icon, Label, Message, NavBar, Screen, Sub, Title } from '../../components/ui';
import { colors, fonts, spacing } from '../../theme/theme';

const WEB_URL = `${api.BASE_URL}/supprimer-compte.php`;

const LOST = [
  'Votre commerce et ses réglages',
  'Tous vos clients, leurs points et leur historique',
  'Les cartes de fidélité de vos clients (elles cesseront de fonctionner)',
  'Votre logo, vos messages et vos appareils connectés',
];

/* Suppression définitive du compte depuis l'application (exigence Google
   Play). Équivalent web : fidelo.site/supprimer-compte.php */
export default function DeleteAccountScreen() {
  const { shop, afterAccountDeleted } = useAuth();
  const [pass, setPass] = useState('');
  const [confirm, setConfirm] = useState('');
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  // abonnement pris dans l'app iPhone : seul le client peut le résilier (règle Apple)
  const apple = shop?.billing === 'apple' && (shop?.plan === 'mensuel' || shop?.plan === 'annuel');

  const ready = pass.length > 0 && confirm.trim().toUpperCase() === 'SUPPRIMER';

  const run = async () => {
    setLoading(true);
    setErr(null);
    const r = await api.deleteAccount(pass);
    setLoading(false);
    if (r.ok) {
      Alert.alert('Compte supprimé', 'Votre commerce et toutes ses données ont été effacés. Merci d’avoir utilisé Fidelo.', [
        { text: 'OK', onPress: () => void afterAccountDeleted() },
      ]);
      return;
    }
    if (r.error === 'bad') setErr('Mot de passe incorrect.');
    else if (r.error === 'billing') setErr('L’abonnement en cours n’a pas pu être résilié automatiquement. Contactez le support, nous le ferons pour vous.');
    else setErr(api.errorText(r));
  };

  const ask = () =>
    Alert.alert('Supprimer définitivement ?', `« ${shop?.name ?? 'Votre commerce'} » et tous ses clients seront effacés. Cette action est irréversible.`, [
      { text: 'Annuler', style: 'cancel' },
      { text: 'Supprimer', style: 'destructive', onPress: () => void run() },
    ]);

  return (
    <Screen scroll dock={<Button title="Supprimer mon compte" variant="danger" icon="trash-outline" onPress={ask} loading={loading} disabled={!ready} />}>
      <NavBar />
      <Title>Supprimer mon compte</Title>
      <Sub>La suppression est immédiate et définitive.{apple ? '' : ' Un abonnement en cours est résilié automatiquement.'}</Sub>
      {apple ? (
        <View style={{ marginHorizontal: spacing(6), marginTop: spacing(4), backgroundColor: colors.card, borderRadius: 26, padding: spacing(5) }}>
          <Text style={{ fontFamily: fonts.medium, fontSize: 15, lineHeight: 21, color: colors.text }}>
            Résiliez d’abord votre abonnement auprès d’Apple : la suppression du compte n’arrête pas les prélèvements.
          </Text>
          <Text
            onPress={() => Linking.openURL('https://apps.apple.com/account/subscriptions')}
            style={{ fontFamily: fonts.bold, fontSize: 15, color: colors.accent, marginTop: spacing(3) }}
          >
            Ouvrir mes abonnements Apple
          </Text>
        </View>
      ) : null}

      <Label>Ce qui sera effacé</Label>
      <View style={{ marginHorizontal: spacing(6), backgroundColor: colors.card, borderRadius: 26, padding: spacing(5), gap: spacing(3) }}>
        {LOST.map((t) => (
          <View key={t} style={{ flexDirection: 'row', gap: spacing(3), alignItems: 'flex-start' }}>
            <Icon name="close-circle" size={20} color={colors.danger} />
            <Text style={{ flex: 1, fontFamily: fonts.regular, fontSize: 15, lineHeight: 21, color: colors.text }}>{t}</Text>
          </View>
        ))}
        <Text style={{ fontFamily: fonts.regular, fontSize: 13, lineHeight: 19, color: colors.muted, marginTop: spacing(1) }}>
          Les sauvegardes techniques sont purgées sous 30 jours. Les factures sont conservées 10 ans (obligation légale).
        </Text>
      </View>

      <Label>Confirmation</Label>
      <Field label="Mot de passe" value={pass} onChangeText={setPass} secureTextEntry autoCapitalize="none" />
      <Field label="Tapez SUPPRIMER" value={confirm} onChangeText={setConfirm} autoCapitalize="characters" autoCorrect={false} placeholder="SUPPRIMER" />
      <Message text={err} />

      <Text onPress={() => Linking.openURL(WEB_URL)} style={{ fontFamily: fonts.regular, fontSize: 13.5, color: colors.muted, marginHorizontal: spacing(6), marginTop: spacing(6), lineHeight: 20 }}>
        Vous pouvez aussi supprimer votre compte depuis le web : <Text style={{ color: colors.text, textDecorationLine: 'underline' }}>fidelo.site/supprimer-compte.php</Text>
      </Text>
    </Screen>
  );
}
