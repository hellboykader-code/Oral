import { useFocusEffect } from '@react-navigation/native';
import React, { useCallback, useState } from 'react';
import { Text, View } from 'react-native';
import * as api from '../api/client';
import { Empty, NavBar, Pill, Row, Screen, Sub, Title } from '../components/ui';
import { colors, fonts, spacing } from '../theme/theme';

const SEG_LABEL: Record<string, string> = { all: 'Tous', champions: 'Champions', fideles: 'Fidèles', nouveaux: 'Nouveaux', endormis: 'Endormis' };

export default function BroadcastHistoryScreen() {
  const [items, setItems] = useState<api.BroadcastItem[]>([]);
  const [loaded, setLoaded] = useState(false);

  useFocusEffect(
    useCallback(() => {
      void (async () => {
        const r = await api.getBroadcastHistory();
        setLoaded(true);
        if (r.ok) setItems(r.items);
      })();
    }, [])
  );

  const totalClients = items.reduce((s, h) => s + h.clients, 0);

  return (
    <Screen scroll>
      <NavBar />
      <Title>Historique</Title>
      <Sub>Vos derniers messages groupés.</Sub>
      <View style={{ flexDirection: 'row', gap: spacing(10), paddingHorizontal: spacing(6), paddingTop: spacing(6), paddingBottom: spacing(2) }}>
        <View>
          <Text style={{ fontFamily: fonts.bold, fontSize: 48, lineHeight: 50, letterSpacing: -2, color: colors.text }}>{items.length}</Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 14, color: colors.muted }}>envois</Text>
        </View>
        <View>
          <Text style={{ fontFamily: fonts.bold, fontSize: 48, lineHeight: 50, letterSpacing: -2, color: colors.accent }}>{totalClients}</Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 14, color: colors.muted }}>clients touchés</Text>
        </View>
      </View>
      {loaded && items.length === 0 && <Empty text="Aucun envoi pour l’instant." />}
      {items.map((h, i) => (
        <Row
          key={`${h.at}-${i}`}
          title={h.title}
          sub={`${SEG_LABEL[h.segment] ?? 'Tous'} · ${h.clients} client${h.clients > 1 ? 's' : ''} · ${new Date(h.at * 1000).toLocaleDateString('fr-FR')}`}
          last={i === items.length - 1}
          right={<Pill text={`${h.sent} notif.`} tone={h.sent > 0 ? 'accent' : 'dark'} />}
        />
      ))}
    </Screen>
  );
}
