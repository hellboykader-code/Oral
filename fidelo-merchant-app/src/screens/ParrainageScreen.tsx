import * as Clipboard from 'expo-clipboard';
import React, { useCallback, useState } from 'react';
import { useFocusEffect } from '@react-navigation/native';
import { Share, Text, View } from 'react-native';
import * as api from '../api/client';
import { Button, Card, Screen } from '../components/ui';
import { colors, spacing } from '../theme/theme';

export default function ParrainageScreen() {
  const [data, setData] = useState<api.ParrainResult | null>(null);
  const [copied, setCopied] = useState(false);

  const load = useCallback(async () => {
    const r = await api.getParrainage();
    if (r.ok) setData(r);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load])
  );

  const copy = async () => {
    if (!data) return;
    await Clipboard.setStringAsync(data.lien);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  const share = async () => {
    if (!data) return;
    await Share.share({
      message: `Rejoins Fidelo avec mon lien, on gagne tous les deux 2 mois offerts : ${data.lien}`,
    });
  };

  if (!data) return <Screen />;

  return (
    <Screen>
      <Text style={{ fontSize: 20, fontWeight: '700', color: colors.ink, marginBottom: spacing(2) }}>
        Parrainage
      </Text>
      <Text style={{ fontSize: 13, color: colors.muted, marginBottom: spacing(5) }}>
        Partagez votre lien : vous et le commerçant parrainé gagnez chacun 2 mois offerts.
      </Text>

      <View style={{ flexDirection: 'row', gap: spacing(3), marginBottom: spacing(5) }}>
        <Card style={{ flex: 1, alignItems: 'center' }}>
          <Text style={{ fontSize: 26, fontWeight: '700', color: colors.terracotta }}>{data.filleuls}</Text>
          <Text style={{ fontSize: 11, color: colors.muted, fontWeight: '700' }}>FILLEULS</Text>
        </Card>
        <Card style={{ flex: 1, alignItems: 'center' }}>
          <Text style={{ fontSize: 26, fontWeight: '700', color: colors.green }}>{data.creditMois}</Text>
          <Text style={{ fontSize: 11, color: colors.muted, fontWeight: '700' }}>MOIS GAGNÉS</Text>
        </Card>
      </View>

      <Card style={{ marginBottom: spacing(4) }}>
        <Text style={{ fontSize: 11, fontWeight: '700', color: colors.muted, marginBottom: 6 }}>VOTRE LIEN</Text>
        <Text style={{ color: colors.ink, fontSize: 13 }} numberOfLines={2}>
          {data.lien}
        </Text>
      </Card>

      <Button title={copied ? '✓ Copié' : 'Copier le lien'} variant="secondary" onPress={copy} />
      <View style={{ height: spacing(2.5) }} />
      <Button title="Partager" onPress={share} />
    </Screen>
  );
}
