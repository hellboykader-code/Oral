import React, { useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Empty, Field, Icon, Label, Message, NavBar, Screen, Sub, Title } from '../../components/ui';
import { colors, fonts, spacing } from '../../theme/theme';

export default function RewardsScreen() {
  const { shop, refresh } = useAuth();
  const [rewards, setRewards] = useState<api.Reward[]>(shop?.rewards ?? []);
  const [title, setTitle] = useState('');
  const [pts, setPts] = useState('');
  const [saving, setSaving] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const addRow = () => {
    const p = parseInt(pts, 10);
    if (!title.trim() || !p || p < 1) {
      setMsg({ ok: false, text: 'Indiquez un nom et un nombre de points (1 minimum).' });
      return;
    }
    setMsg(null);
    setRewards([...rewards.filter((r) => r.pts !== p), { pts: p, t: title.trim() }].sort((a, b) => a.pts - b.pts));
    setTitle('');
    setPts('');
  };

  const save = async () => {
    if (!rewards.length) {
      setMsg({ ok: false, text: 'Ajoutez au moins une récompense.' });
      return;
    }
    setSaving(true);
    setMsg(null);
    const r = await api.setRewards(rewards);
    setSaving(false);
    if (r.ok) {
      setMsg({ ok: true, text: 'Catalogue enregistré.' });
      await refresh();
    } else setMsg({ ok: false, text: api.errorText(r) });
  };

  return (
    <Screen scroll dock={<Button title="Enregistrer le catalogue" onPress={save} loading={saving} />}>
      <NavBar />
      <Title>Récompenses</Title>
      <Sub>Ce que vos clients débloquent, palier par palier.</Sub>

      <Label>Catalogue</Label>
      {rewards.length === 0 ? (
        <Empty text="Aucune récompense pour l’instant." />
      ) : (
        rewards.map((r) => (
          <View key={r.pts} style={{ flexDirection: 'row', alignItems: 'center', marginHorizontal: spacing(6), paddingVertical: spacing(3.5), borderBottomWidth: 1, borderBottomColor: colors.line, gap: spacing(3.5) }}>
            <View style={{ minWidth: 64, height: 40, borderRadius: 20, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 10 }}>
              <Text style={{ fontFamily: fonts.bold, fontSize: 15, color: colors.accentInk }}>{r.pts} pts</Text>
            </View>
            <Text style={{ flex: 1, fontFamily: fonts.semibold, fontSize: 17, color: colors.text }} numberOfLines={2}>
              {r.t}
            </Text>
            <Pressable onPress={() => setRewards(rewards.filter((x) => x.pts !== r.pts))} hitSlop={10} accessibilityLabel={`Retirer ${r.t}`}>
              <Icon name="close-circle" size={26} color={colors.faint} />
            </Pressable>
          </View>
        ))
      )}

      <Label>Ajouter</Label>
      <View style={{ flexDirection: 'row', gap: spacing(2.5), marginHorizontal: spacing(6), alignItems: 'flex-end' }}>
        <Field flush placeholder="ex : Café offert" value={title} onChangeText={setTitle} maxLength={60} containerStyle={{ flex: 1, marginTop: 0 }} />
        <Field
          flush
          placeholder="pts"
          value={pts}
          onChangeText={(v) => setPts(v.replace(/\D/g, '').slice(0, 3))}
          keyboardType="number-pad"
          containerStyle={{ width: 92, marginTop: 0 }}
          style={{ textAlign: 'center' }}
        />
      </View>
      <View style={{ marginHorizontal: spacing(6), marginTop: spacing(3) }}>
        <Button title="Ajouter au catalogue" icon="add" variant="secondary" size="md" onPress={addRow} />
      </View>
      <Message text={msg?.text} ok={msg?.ok} />
    </Screen>
  );
}
