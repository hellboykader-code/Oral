import React, { useCallback, useState } from 'react';
import { useFocusEffect } from '@react-navigation/native';
import { FlatList, Text, View } from 'react-native';
import * as api from '../../api/client';
import { Button, Card, Screen } from '../../components/ui';
import { colors, spacing } from '../../theme/theme';

export default function TrashScreen() {
  const [items, setItems] = useState<api.TrashItem[]>([]);
  const [loading, setLoading] = useState(true);
  const [restoringId, setRestoringId] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    const r = await api.listTrash();
    setLoading(false);
    if (r.ok) setItems(r.trash);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load])
  );

  const restore = async (cid: string) => {
    setRestoringId(cid);
    await api.restoreTrash(cid);
    setRestoringId(null);
    load();
  };

  return (
    <Screen>
      <Text style={{ fontSize: 20, fontWeight: '700', color: colors.ink, marginBottom: spacing(2) }}>
        Corbeille
      </Text>
      <Text style={{ fontSize: 13, color: colors.muted, marginBottom: spacing(4) }}>
        Les clients supprimés restent ici 30 jours avant suppression définitive.
      </Text>
      <FlatList
        data={items}
        keyExtractor={(c) => c.id}
        refreshing={loading}
        onRefresh={load}
        ListEmptyComponent={!loading ? <Text style={{ color: colors.faint, textAlign: 'center' }}>Corbeille vide.</Text> : undefined}
        renderItem={({ item }) => (
          <Card style={{ marginBottom: spacing(2.5), flexDirection: 'row', alignItems: 'center' }}>
            <View style={{ flex: 1 }}>
              <Text style={{ fontWeight: '700', color: colors.ink }}>{item.name || '(sans nom)'}</Text>
              <Text style={{ fontSize: 12, color: colors.muted, marginTop: 2 }}>
                {item.points} pts · supprimé le {new Date(item.at * 1000).toLocaleDateString('fr-FR')}
              </Text>
            </View>
            <Button
              title="Restaurer"
              variant="secondary"
              loading={restoringId === item.id}
              onPress={() => restore(item.id)}
              style={{ paddingVertical: 10, paddingHorizontal: 14 }}
            />
          </Card>
        )}
      />
    </Screen>
  );
}
