import React, { useCallback, useState } from 'react';
import { useFocusEffect } from '@react-navigation/native';
import { ActivityIndicator, Alert, Pressable, Text } from 'react-native';
import * as api from '../../api/client';
import { Avatar, Empty, NavBar, Row, Screen, Sub, Title } from '../../components/ui';
import { colors, fonts, spacing } from '../../theme/theme';

export default function TrashScreen() {
  const [items, setItems] = useState<api.TrashItem[] | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  const load = useCallback(async () => {
    const r = await api.listTrash();
    setItems(r.ok ? r.trash : []);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load])
  );

  const restore = async (cid: string) => {
    setBusy(cid);
    const r = await api.restoreTrash(cid);
    setBusy(null);
    if (!r.ok) Alert.alert('Restauration impossible', api.errorText(r));
    void load();
  };

  return (
    <Screen scroll>
      <NavBar />
      <Title>Corbeille</Title>
      <Sub>Les clients supprimés restent ici 30 jours, puis sont effacés définitivement.</Sub>
      {items === null ? (
        <ActivityIndicator color={colors.accent} style={{ marginTop: spacing(10) }} />
      ) : items.length === 0 ? (
        <Empty text="La corbeille est vide." />
      ) : (
        items.map((it, i) => (
          <Row
            key={it.id}
            leading={<Avatar name={it.name} />}
            title={it.name || '(sans nom)'}
            sub={`${it.points} pts · supprimé le ${new Date(it.at * 1000).toLocaleDateString('fr-FR')}`}
            last={i === items.length - 1}
            right={
              busy === it.id ? (
                <ActivityIndicator color={colors.accent} />
              ) : (
                <Pressable onPress={() => restore(it.id)} hitSlop={8} style={{ backgroundColor: colors.surface, borderRadius: 999, paddingHorizontal: 16, paddingVertical: 9 }}>
                  <Text style={{ fontFamily: fonts.semibold, fontSize: 14, color: colors.text }}>Restaurer</Text>
                </Pressable>
              )
            }
          />
        ))
      )}
    </Screen>
  );
}
