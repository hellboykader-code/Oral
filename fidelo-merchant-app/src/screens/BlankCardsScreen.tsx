import React, { useState } from 'react';
import { FlatList, Share, Text, View } from 'react-native';
import * as api from '../api/client';
import { Button, Field, Screen } from '../components/ui';
import { colors, spacing } from '../theme/theme';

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
    } else {
      setErr(r.error === 'quota' ? r.message ?? 'Quota atteint.' : 'Erreur — réessayez.');
    }
  };

  const shareList = async () => {
    const text = cards.map((c) => `FIDELO:${c.card}`).join('\n');
    await Share.share({ message: text });
  };

  return (
    <Screen>
      <Text style={{ fontSize: 20, fontWeight: '700', color: colors.ink, marginBottom: spacing(2) }}>
        Cartes vierges
      </Text>
      <Text style={{ fontSize: 13, color: colors.muted, marginBottom: spacing(4) }}>
        Génère un lot de cartes QR prêtes à imprimer, à remettre à vos futurs clients. Pour
        l’impression des QR eux-mêmes, utilisez l’espace commerçant sur fidelo.site (cartesvierges.php).
      </Text>

      <View style={{ flexDirection: 'row', gap: spacing(3), alignItems: 'flex-start' }}>
        <Field
          label="Nombre de cartes (1 à 200)"
          value={n}
          onChangeText={setN}
          keyboardType="number-pad"
          containerStyle={{ flex: 1 }}
        />
      </View>
      {err && <Text style={{ color: colors.danger, fontSize: 13, marginBottom: spacing(2) }}>{err}</Text>}
      <Button title="Générer" onPress={generate} loading={loading} />

      {cards.length > 0 && (
        <>
          <View style={{ height: spacing(4) }} />
          <Button title="Partager la liste des codes" variant="secondary" onPress={shareList} />
          <Text style={{ fontSize: 13, fontWeight: '700', color: colors.ink, marginTop: spacing(4), marginBottom: spacing(2) }}>
            {cards.length} carte(s) générée(s)
          </Text>
          <FlatList
            data={cards}
            keyExtractor={(c) => c.id}
            renderItem={({ item }) => (
              <Text style={{ fontFamily: 'monospace', color: colors.muted, paddingVertical: 4 }}>
                FIDELO:{item.card}
              </Text>
            )}
          />
        </>
      )}
    </Screen>
  );
}
