import React, { useState } from 'react';
import { Linking, Share, Text, View } from 'react-native';
import * as api from '../api/client';
import { Button, Field, Label, Message, NavBar, Screen, Sub, Title } from '../components/ui';
import { colors, fonts, spacing } from '../theme/theme';

export default function BlankCardsScreen() {
  const [n, setN] = useState('10');
  const [cards, setCards] = useState<{ id: string; card: string }[]>([]);
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const generate = async () => {
    const count = Math.max(1, Math.min(200, parseInt(n, 10) || 0));
    setLoading(true);
    setErr(null);
    const r = await api.createBlankBatch(count);
    setLoading(false);
    if (r.ok) {
      setCards(r.cards);
      if (r.cards.length) void Linking.openURL(`${api.BASE_URL}/cartesvierges.php?ids=${encodeURIComponent(r.cards.map((c) => c.card).join(','))}`);
    }
    else setErr(api.errorText(r));
  };

  const printSheet = () => Linking.openURL(`${api.BASE_URL}/cartesvierges.php?ids=${encodeURIComponent(cards.map((c) => c.card).join(','))}`);

  const shareList = async () => {
    await Share.share({ message: cards.map((c) => `FIDELO:${c.card}`).join('\n') });
  };

  return (
    <Screen
      scroll
      dock={
        <>
          <Button title="Générer les cartes" onPress={generate} loading={loading} />
          {cards.length > 0 && <Button title="Imprimer la planche" icon="print-outline" variant="secondary" onPress={printSheet} />}
          {cards.length > 0 && <Button title="Partager les codes" icon="share-outline" variant="ghost" onPress={shareList} />}
        </>
      }
    >
      <NavBar />
      <Title>Cartes vierges</Title>
      <Sub>Préparez un lot de cartes à remettre à vos futurs clients. Au premier scan, vous saisissez simplement leur prénom.</Sub>
      <View style={{ marginTop: spacing(6) }}>
        <Field
          label="Nombre de cartes"
          hint="Entre 1 et 200. La planche à imprimer (format carte bancaire) s’ouvre automatiquement."
          value={n}
          onChangeText={(v) => setN(v.replace(/\D/g, '').slice(0, 3))}
          keyboardType="number-pad"
        />
      </View>
      <Message text={err} />
      {cards.length > 0 && (
        <>
          <Label>{cards.length} carte{cards.length > 1 ? 's' : ''} prête{cards.length > 1 ? 's' : ''}</Label>
          <View style={{ paddingHorizontal: spacing(6) }}>
            {cards.map((c) => (
              <Text key={c.id} selectable style={{ fontFamily: fonts.medium, fontSize: 14, color: colors.muted, paddingVertical: 6, borderBottomWidth: 1, borderBottomColor: colors.line }}>
                FIDELO:{c.card}
              </Text>
            ))}
          </View>
        </>
      )}
    </Screen>
  );
}
