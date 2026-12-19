import { useFocusEffect, useNavigation } from '@react-navigation/native';
import React, { useCallback, useState } from 'react';
import { FlatList, Pressable, Text, View } from 'react-native';
import * as api from '../api/client';
import { Card, Field, Heading, Screen } from '../components/ui';
import { colors, fonts, spacing } from '../theme/theme';
import type { RootStackNavigation } from '../navigation/types';

export default function ClientsScreen() {
  const navigation = useNavigation<RootStackNavigation>();
  const [q, setQ] = useState('');
  const [clients, setClients] = useState<api.Client[]>([]);
  const [loading, setLoading] = useState(false);

  const load = useCallback(async (query: string) => {
    setLoading(true);
    const r = await api.listClients(query);
    setLoading(false);
    if (r.ok) setClients(r.clients);
  }, []);

  useFocusEffect(
    useCallback(() => {
      load(q);
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [])
  );

  return (
    <Screen>
      <Heading size="lg" style={{ marginBottom: spacing(4) }}>Clients</Heading>
      <Field
        placeholder="🔎 Nom, numéro, téléphone…"
        value={q}
        onChangeText={(v) => {
          setQ(v);
          load(v);
        }}
      />
      <Pressable
        onPress={() => navigation.navigate('ClientDetail', { mode: 'create' })}
        style={{ marginBottom: spacing(3) }}
      >
        <Text style={{ fontFamily: fonts.textBold, color: colors.terracotta, fontSize: 14 }}>
          ➕ Nouveau client
        </Text>
      </Pressable>

      <FlatList
        data={clients}
        keyExtractor={(c) => c.id}
        refreshing={loading}
        onRefresh={() => load(q)}
        ListEmptyComponent={
          <Text style={{ fontFamily: fonts.text, color: colors.faint, textAlign: 'center', marginTop: 40 }}>
            Aucun client.
          </Text>
        }
        renderItem={({ item }) => (
          <Pressable onPress={() => navigation.navigate('ClientDetail', { mode: 'view', cid: item.id })}>
            <Card style={{ marginBottom: spacing(2.5), flexDirection: 'row', alignItems: 'center' }}>
              <View style={{ flex: 1 }}>
                <Text style={{ fontFamily: fonts.textBold, color: colors.ink }}>{item.name}</Text>
                <Text style={{ fontFamily: fonts.text, fontSize: 12, color: colors.muted, marginTop: 2 }}>
                  {item.tel && item.tel !== '—' ? item.tel + ' · ' : ''}
                  {item.visits} visite{item.visits > 1 ? 's' : ''}
                </Text>
              </View>
              <Text style={{ fontFamily: fonts.serif, fontSize: 20, color: colors.terracotta }}>
                {item.points}
              </Text>
            </Card>
          </Pressable>
        )}
      />
    </Screen>
  );
}
