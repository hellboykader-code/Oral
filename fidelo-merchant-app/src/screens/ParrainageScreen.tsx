import * as Clipboard from 'expo-clipboard';
import React, { useCallback, useState } from 'react';
import { useFocusEffect } from '@react-navigation/native';
import { ActivityIndicator, Share, Text, View } from 'react-native';
import * as api from '../api/client';
import { BigNumber, Button, Card, Label, NavBar, Screen, Sub, Title } from '../components/ui';
import { colors, fonts, spacing } from '../theme/theme';

export default function ParrainageScreen() {
  const [data, setData] = useState<api.ParrainResult | null>(null);
  const [copied, setCopied] = useState(false);

  useFocusEffect(
    useCallback(() => {
      void (async () => {
        const r = await api.getParrainage();
        if (r.ok) setData(r);
      })();
    }, [])
  );

  const copy = async () => {
    if (!data) return;
    await Clipboard.setStringAsync(data.lien);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  const share = async () => {
    if (!data) return;
    await Share.share({ message: `Je fidélise mes clients avec Fidelo. Inscris ton commerce avec mon lien : ${data.lien}` });
  };

  return (
    <Screen
      scroll
      dock={
        data ? (
          <>
            <Button title="Partager mon lien" icon="share-outline" onPress={share} />
            <Button title={copied ? 'Lien copié' : 'Copier le lien'} icon={copied ? 'checkmark' : 'copy-outline'} variant="secondary" onPress={copy} />
          </>
        ) : null
      }
    >
      <NavBar />
      <Title>Parrainage</Title>
      <Sub>Invitez d’autres commerçants. Chaque commerce parrainé vous fait gagner des mois offerts.</Sub>
      {!data ? (
        <ActivityIndicator color={colors.accent} style={{ marginTop: spacing(10) }} />
      ) : (
        <>
          <View style={{ flexDirection: 'row', gap: spacing(3), paddingHorizontal: spacing(6), marginTop: spacing(6) }}>
            {[
              { v: data.filleuls, l: 'FILLEULS' },
              { v: data.creditMois, l: 'MOIS GAGNÉS' },
            ].map((s) => (
              <View key={s.l} style={{ flex: 1, backgroundColor: colors.card, borderRadius: 26, padding: spacing(4) }}>
                <BigNumber value={s.v} size={56} color={s.l === 'MOIS GAGNÉS' ? colors.accent : colors.text} />
                <Text style={{ fontFamily: fonts.semibold, fontSize: 12, letterSpacing: 1, color: colors.muted, marginTop: 4 }}>{s.l}</Text>
              </View>
            ))}
          </View>
          <Label>Votre lien</Label>
          <Card>
            <Text selectable style={{ fontFamily: fonts.medium, fontSize: 15, color: colors.text }} numberOfLines={3}>
              {data.lien}
            </Text>
          </Card>
        </>
      )}
    </Screen>
  );
}
