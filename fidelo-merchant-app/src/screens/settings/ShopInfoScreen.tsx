import React, { useState } from 'react';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Field, Label, Message, NavBar, Row, Screen, Title, Toggle } from '../../components/ui';
import { spacing } from '../../theme/theme';

export default function ShopInfoScreen() {
  const { shop, refresh } = useAuth();
  const [name, setName] = useState(shop?.name ?? '');
  const [city, setCity] = useState((shop?.city as string) ?? '');
  const [goal, setGoal] = useState(String((shop?.goal as number) ?? 25));
  const [googleReview, setGoogleReview] = useState((shop?.googleReview as string) ?? '');
  const [birthdayGift, setBirthdayGift] = useState((shop?.birthdayGift as boolean) ?? true);
  const [saving, setSaving] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const save = async () => {
    if (!name.trim()) {
      setMsg({ ok: false, text: 'Le nom du commerce est obligatoire.' });
      return;
    }
    setSaving(true);
    setMsg(null);
    const r = await api.setSettings({ name: name.trim(), city: city.trim(), goal: Math.max(1, parseInt(goal, 10) || 25), googleReview: googleReview.trim(), birthdayGift });
    setSaving(false);
    if (r.ok) {
      setMsg({ ok: true, text: 'Modifications enregistrées.' });
      await refresh();
    } else {
      setMsg({ ok: false, text: r.error === 'googleReview' ? 'Le lien d’avis Google doit être une adresse web valide (https://…).' : api.errorText(r) });
    }
  };

  return (
    <Screen scroll dock={<Button title="Enregistrer" onPress={save} loading={saving} />}>
      <NavBar />
      <Title size="title">Infos du commerce</Title>
      <Field label="Nom du commerce" value={name} onChangeText={setName} maxLength={60} />
      <Field label="Ville" value={city} onChangeText={setCity} placeholder="Votre ville" maxLength={60} />
      <Field
        label="Objectif de points"
        hint="Nombre de points pour remplir la carte de vos clients."
        value={goal}
        onChangeText={(v) => setGoal(v.replace(/\D/g, '').slice(0, 3))}
        keyboardType="number-pad"
      />
      <Field
        label="Lien avis Google (optionnel)"
        hint="Proposé à vos clients après leur passage."
        value={googleReview}
        onChangeText={setGoogleReview}
        autoCapitalize="none"
        autoCorrect={false}
        keyboardType="url"
        placeholder="https://g.page/r/…"
      />
      <Label style={{ marginTop: spacing(7) }}>Automatique</Label>
      <Row icon="gift-outline" title="Cadeau d’anniversaire" sub="+1 point et un message le jour J" right={<Toggle value={birthdayGift} onValueChange={setBirthdayGift} />} last />
      <Message text={msg?.text} ok={msg?.ok} />
    </Screen>
  );
}
