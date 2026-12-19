import React, { useState } from 'react';
import { Switch, Text, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Field, Screen } from '../../components/ui';
import { colors, spacing } from '../../theme/theme';

export default function ShopInfoScreen() {
  const { shop, refresh } = useAuth();
  const [name, setName] = useState(shop?.name ?? '');
  const [city, setCity] = useState((shop?.city as string) ?? '');
  const [goal, setGoal] = useState(String((shop?.goal as number) ?? 25));
  const [googleReview, setGoogleReview] = useState((shop?.googleReview as string) ?? '');
  const [birthdayGift, setBirthdayGift] = useState((shop?.birthdayGift as boolean) ?? true);
  const [saving, setSaving] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);

  const save = async () => {
    setSaving(true);
    setErr(null);
    setSaved(false);
    const r = await api.setSettings({
      name,
      city,
      goal: Math.max(1, parseInt(goal, 10) || 25),
      googleReview,
      birthdayGift,
    });
    setSaving(false);
    if (r.ok) {
      setSaved(true);
      await refresh();
    } else {
      setErr(r.error === 'googleReview' ? 'Le lien d’avis Google doit être une URL valide.' : 'Erreur — réessayez.');
    }
  };

  return (
    <Screen>
      <Text style={{ fontSize: 20, fontWeight: '700', color: colors.ink, marginBottom: spacing(4) }}>
        Infos du commerce
      </Text>
      <Field label="Nom du commerce" value={name} onChangeText={setName} />
      <Field label="Ville" value={city} onChangeText={setCity} />
      <Field
        label="Objectif de points (barre de progression client)"
        value={goal}
        onChangeText={setGoal}
        keyboardType="number-pad"
      />
      <Field
        label="Lien avis Google (optionnel)"
        value={googleReview}
        onChangeText={setGoogleReview}
        autoCapitalize="none"
        keyboardType="url"
        placeholder="https://g.page/r/..."
      />

      <View
        style={{
          flexDirection: 'row',
          alignItems: 'center',
          justifyContent: 'space-between',
          marginBottom: spacing(5),
        }}
      >
        <Text style={{ fontSize: 14, color: colors.ink, fontWeight: '600', flex: 1 }}>
          Cadeau automatique à l’anniversaire du client
        </Text>
        <Switch value={birthdayGift} onValueChange={setBirthdayGift} trackColor={{ true: colors.terracotta }} />
      </View>

      {err && <Text style={{ color: colors.danger, fontSize: 13, marginBottom: 10 }}>{err}</Text>}
      {saved && <Text style={{ color: colors.green, fontSize: 13, marginBottom: 10 }}>✓ Enregistré</Text>}

      <Button title="Enregistrer" onPress={save} loading={saving} />
    </Screen>
  );
}
