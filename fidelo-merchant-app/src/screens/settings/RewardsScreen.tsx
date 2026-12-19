import React, { useState } from 'react';
import { FlatList, Pressable, Text, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Field, Screen } from '../../components/ui';
import { colors, spacing } from '../../theme/theme';

export default function RewardsScreen() {
  const { shop, refresh } = useAuth();
  const [rewards, setRewards] = useState<api.Reward[]>(shop?.rewards ?? []);
  const [title, setTitle] = useState('');
  const [pts, setPts] = useState('');
  const [saving, setSaving] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const addRow = () => {
    const p = parseInt(pts, 10);
    if (!title.trim() || !p || p < 1) {
      setErr('Nom et nombre de points (≥ 1) requis.');
      return;
    }
    setErr(null);
    const next = [...rewards.filter((r) => r.pts !== p), { pts: p, t: title.trim() }].sort((a, b) => a.pts - b.pts);
    setRewards(next);
    setTitle('');
    setPts('');
  };

  const removeRow = (p: number) => setRewards(rewards.filter((r) => r.pts !== p));

  const save = async () => {
    if (!rewards.length) {
      setErr('Ajoutez au moins une récompense.');
      return;
    }
    setSaving(true);
    setErr(null);
    const r = await api.setRewards(rewards);
    setSaving(false);
    if (r.ok) {
      await refresh();
    } else {
      setErr('Erreur — réessayez.');
    }
  };

  return (
    <Screen>
      <Text style={{ fontSize: 20, fontWeight: '700', color: colors.ink, marginBottom: spacing(2) }}>
        Récompenses
      </Text>
      <Text style={{ fontSize: 13, color: colors.muted, marginBottom: spacing(4) }}>
        Le catalogue proposé à tous vos clients, par palier de points.
      </Text>

      <FlatList
        data={rewards}
        keyExtractor={(r) => String(r.pts)}
        style={{ marginBottom: spacing(4) }}
        ListEmptyComponent={<Text style={{ color: colors.faint, marginBottom: spacing(3) }}>Aucune récompense.</Text>}
        renderItem={({ item }) => (
          <View
            style={{
              flexDirection: 'row',
              alignItems: 'center',
              paddingVertical: spacing(2.5),
              borderBottomWidth: 1,
              borderBottomColor: colors.line,
            }}
          >
            <Text style={{ fontWeight: '700', color: colors.terracotta, width: 50 }}>{item.pts} pts</Text>
            <Text style={{ flex: 1, color: colors.ink }}>{item.t}</Text>
            <Pressable onPress={() => removeRow(item.pts)}>
              <Text style={{ color: colors.danger, fontWeight: '700' }}>✕</Text>
            </Pressable>
          </View>
        )}
      />

      <View style={{ flexDirection: 'row', gap: spacing(2.5), alignItems: 'flex-start' }}>
        <Field
          placeholder="ex : Boisson offerte"
          value={title}
          onChangeText={setTitle}
          containerStyle={{ flex: 1 }}
        />
        <Field
          placeholder="pts"
          value={pts}
          onChangeText={setPts}
          keyboardType="number-pad"
          containerStyle={{ width: 64 }}
          style={{ textAlign: 'center' }}
        />
      </View>
      <Button title="+ Ajouter" variant="secondary" onPress={addRow} />

      {err && <Text style={{ color: colors.danger, fontSize: 13, marginTop: spacing(3) }}>{err}</Text>}

      <View style={{ marginTop: spacing(5) }}>
        <Button title="Enregistrer le catalogue" onPress={save} loading={saving} />
      </View>
    </Screen>
  );
}
