import { useFocusEffect } from '@react-navigation/native';
import React, { useCallback, useState } from 'react';
import { FlatList, RefreshControl, Text, View } from 'react-native';
import * as api from '../api/client';
import { Card, Screen } from '../components/ui';
import { colors, spacing } from '../theme/theme';
import { useAuth } from '../context/AuthContext';

function timeAgo(ts: number): string {
  const s = Math.floor(Date.now() / 1000) - ts;
  if (s < 60) return 'à l\'instant';
  if (s < 3600) return `il y a ${Math.floor(s / 60)} min`;
  if (s < 86400) return `il y a ${Math.floor(s / 3600)} h`;
  return `il y a ${Math.floor(s / 86400)} j`;
}

export default function DashboardScreen() {
  const { shop } = useAuth();
  const [data, setData] = useState<api.HomeResult | null>(null);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    const r = await api.home();
    if (r.ok) setData(r);
  }, []);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load])
  );

  const onRefresh = async () => {
    setRefreshing(true);
    await load();
    setRefreshing(false);
  };

  return (
    <Screen>
      <Text style={{ fontSize: 24, fontWeight: '700', color: colors.ink, marginBottom: 2 }}>
        {shop?.name ?? 'Fidelo'}
      </Text>
      <Text style={{ fontSize: 13, color: colors.muted, marginBottom: spacing(5) }}>
        Aujourd’hui
      </Text>

      <FlatList
        data={data?.feed ?? []}
        keyExtractor={(c) => c.id}
        refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={colors.terracotta} />}
        ListHeaderComponent={
          <View style={{ flexDirection: 'row', gap: spacing(3), marginBottom: spacing(5) }}>
            <Card style={{ flex: 1 }}>
              <Text style={{ fontSize: 11, fontWeight: '700', color: colors.muted }}>POINTS</Text>
              <Text style={{ fontSize: 28, fontWeight: '700', color: colors.terracotta, marginTop: 2 }}>
                {data?.today.pts ?? '–'}
              </Text>
            </Card>
            <Card style={{ flex: 1 }}>
              <Text style={{ fontSize: 11, fontWeight: '700', color: colors.muted }}>CADEAUX</Text>
              <Text style={{ fontSize: 28, fontWeight: '700', color: colors.green, marginTop: 2 }}>
                {data?.today.rw ?? '–'}
              </Text>
            </Card>
            <Card style={{ flex: 1 }}>
              <Text style={{ fontSize: 11, fontWeight: '700', color: colors.muted }}>CLIENTS</Text>
              <Text style={{ fontSize: 28, fontWeight: '700', color: colors.ink, marginTop: 2 }}>
                {data?.nClients ?? '–'}
              </Text>
            </Card>
          </View>
        }
        ListEmptyComponent={
          <Text style={{ color: colors.faint, textAlign: 'center', marginTop: 40 }}>
            Aucun passage récent.
          </Text>
        }
        renderItem={({ item }) => (
          <Card style={{ marginBottom: spacing(2.5), flexDirection: 'row', alignItems: 'center' }}>
            <View style={{ flex: 1 }}>
              <Text style={{ fontWeight: '700', color: colors.ink }}>{item.name}</Text>
              <Text style={{ fontSize: 12, color: colors.muted, marginTop: 2 }}>
                {timeAgo(item.last)} · {item.points} pts
              </Text>
            </View>
          </Card>
        )}
      />
    </Screen>
  );
}
