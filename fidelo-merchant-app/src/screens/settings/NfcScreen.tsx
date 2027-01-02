import React, { useState } from 'react';
import { Platform, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Chip, Label, Message, NavBar, Row, Screen, Sub, Title } from '../../components/ui';
import { spacing } from '../../theme/theme';

/* Mêmes valeurs que nfcDayMax (badge.php) : 0 = sans limite, -1 = badge coupé. */
const LIMITES: [number, string][] = [
  [1, '1 / jour'],
  [2, '2 / jour'],
  [3, '3 / jour'],
  [5, '5 / jour'],
  [0, 'Sans limite'],
  [-1, 'Désactivé'],
];

/* Règle Apple 2.3.10 : pas de nom d'une autre plateforme dans l'app iPhone. */
const IOS = Platform.OS === 'ios';

export default function NfcScreen() {
  const { shop, refresh } = useAuth();
  const [max, setMax] = useState((shop?.nfcDayMax as number) ?? 1);
  const [saving, setSaving] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const save = async () => {
    setSaving(true);
    setMsg(null);
    const r = await api.setSettings({ nfcDayMax: max });
    setSaving(false);
    if (r.ok) {
      setMsg({ ok: true, text: max < 0 ? 'Badge désactivé : il n’ajoute plus de point.' : 'Modifications enregistrées.' });
      await refresh();
    } else setMsg({ ok: false, text: api.errorText(r) });
  };

  return (
    <Screen scroll dock={<Button title="Enregistrer" onPress={save} loading={saving} />}>
      <NavBar />
      <Title>Badge NFC</Title>
      <Sub>Approchez le badge « Point » du téléphone de votre client : son point s’ajoute sur sa carte.</Sub>
      <Label style={{ marginTop: spacing(7) }}>Points maximum par client et par jour</Label>
      <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2), paddingHorizontal: spacing(6), marginTop: spacing(2) }}>
        {LIMITES.map(([v, l]) => (
          <Chip key={v} label={l} selected={max === v} onPress={() => setMax(v)} />
        ))}
      </View>
      <Sub>Badge perdu ou volé ? Choisissez « Désactivé », puis contactez-nous pour le remplacer.</Sub>
      <Message text={msg?.text} ok={msg?.ok} />
      <Label style={{ marginTop: spacing(7) }}>Le téléphone du client</Label>
      <Row icon="lock-open-outline" title="Déverrouillé" sub="Sans Wallet ni appareil photo ouvert" />
      <Row icon="logo-apple" title="iPhone" sub="Le haut du téléphone contre le badge, puis toucher la notification" />
      <Row icon={IOS ? 'phone-portrait-outline' : 'logo-android'} title={IOS ? 'Autre téléphone' : 'Android'} sub="NFC activé, le dos du téléphone contre le badge" last />
      <Sub style={{ marginTop: spacing(5) }}>Rien ne se passe ? Scannez la carte du client avec l’onglet Scanner.</Sub>
    </Screen>
  );
}
