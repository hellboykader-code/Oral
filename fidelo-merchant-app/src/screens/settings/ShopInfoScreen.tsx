import React, { useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { PlaceSearch } from '../../components/PlaceSearch';
import { Button, Chip, Field, Label, Message, NavBar, Row, Screen, Sub, Title, Toggle } from '../../components/ui';
import { colors, fonts, spacing } from '../../theme/theme';

/* Mêmes valeurs que CARTE_COULEURS (lib.php). '' = couleur automatique. */
const COULEURS: [string, string, string][] = [
  ['', 'Auto', '#2a2a2a'],
  ['vert', 'Vert', '#1E9E57'],
  ['nuit', 'Nuit', '#4A5568'],
  ['ocean', 'Océan', '#2F7FC1'],
  ['violet', 'Violet', '#8456D6'],
  ['rose', 'Rose', '#CF4F88'],
  ['bordeaux', 'Bordeaux', '#B23A55'],
  ['orange', 'Orange', '#D9742A'],
  ['cafe', 'Café', '#A8763F'],
];

function Choice({ value, onChange, labels, values }: { value: number; onChange: (n: number) => void; labels: string[]; values?: number[] }) {
  return (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2), paddingHorizontal: spacing(6), marginTop: spacing(2) }}>
      {labels.map((l, i) => {
        const v = values ? values[i] : i;
        return <Chip key={l} label={l} selected={value === v} onPress={() => onChange(v)} />;
      })}
    </View>
  );
}

export default function ShopInfoScreen() {
  const { shop, refresh } = useAuth();
  const [name, setName] = useState(shop?.name ?? '');
  const [owner, setOwner] = useState((shop?.owner as string) ?? '');
  const [welcomeBonus, setWelcomeBonus] = useState((shop?.welcomeBonus as number) ?? 0);
  const [refBonus, setRefBonus] = useState((shop?.refBonus as number) ?? 1);
  const [proxMsg, setProxMsg] = useState((shop?.proxMsg as string) ?? '');
  const [nfcDayMax, setNfcDayMax] = useState((shop?.nfcDayMax as number) ?? 1);
  const [couleur, setCouleur] = useState((shop?.couleur as string) ?? '');
  const [changingPlace, setChangingPlace] = useState(false);
  const placeAddr = (shop?.address as string) || '';
  const hasPlace = !!shop?.placeId && !changingPlace;

  const pickPlace = async (p: api.Place) => {
    setMsg(null);
    const r = await api.placeSet(p.id);
    if (r.ok) {
      setGoogleReview((r.shop.googleReview as string) ?? '');
      setChangingPlace(false);
      await refresh();
      setMsg({ ok: true, text: 'Boutique enregistrée : adresse et lien d’avis Google remplis.' });
    } else setMsg({ ok: false, text: 'Erreur, relancez la recherche.' });
  };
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
    const r = await api.setSettings({ name: name.trim(), owner: owner.trim(), welcomeBonus, refBonus, nfcDayMax, proxMsg: proxMsg.trim(), couleur, city: city.trim(), goal: Math.max(1, parseInt(goal, 10) || 25), googleReview: googleReview.trim(), birthdayGift });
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
      <Field label="Votre nom" value={owner} onChangeText={setOwner} placeholder="Prénom Nom" maxLength={60} />
      <PlaceSearch
        initialQuery={`${name}${city ? ' ' + city : ''}`}
        picked={hasPlace ? { address: placeAddr } : null}
        onPick={pickPlace}
        onChange={() => setChangingPlace(true)}
      />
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
      <Field
        label="Message de proximité (Google Wallet)"
        hint="Affiché sur la carte Google Wallet de vos clients ; Google peut la montrer quand ils passent près de votre boutique (adresse Google requise)."
        value={proxMsg}
        onChangeText={setProxMsg}
        placeholder="ex : Marhba ! Votre café vous attend ☕"
        maxLength={120}
      />
      <Label style={{ marginTop: spacing(7) }}>Couleur de la carte</Label>
      <Sub>Sur la carte de vos clients, votre logo automatique et Google Wallet.</Sub>
      <View accessibilityRole="radiogroup" style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(3), paddingHorizontal: spacing(6), marginTop: spacing(3) }}>
        {COULEURS.map(([id, nom, c]) => (
          <Pressable
            key={nom}
            accessibilityRole="radio"
            accessibilityLabel={nom}
            accessibilityState={{ checked: couleur === id }}
            onPress={() => setCouleur(id)}
            style={{ width: 64, alignItems: 'center' }}
          >
            <View style={{ width: 48, height: 48, borderRadius: 24, borderWidth: 3, borderColor: couleur === id ? colors.accent : colors.bg, backgroundColor: c }} />
            <Text style={{ fontFamily: fonts.medium, fontSize: 12, color: couleur === id ? colors.text : colors.muted, marginTop: 4 }}>{nom}</Text>
          </Pressable>
        ))}
      </View>
      <Label style={{ marginTop: spacing(7) }}>Cadeau de bienvenue</Label>
      <Sub>Points offerts à l’inscription d’un nouveau client.</Sub>
      <Choice value={welcomeBonus} onChange={setWelcomeBonus} labels={['Aucun', '+1', '+2', '+3']} />
      <Label style={{ marginTop: spacing(7) }}>Parrainage client</Label>
      <Sub>Points pour le client ET son ami, à la 1re visite de l’ami.</Sub>
      <Choice value={refBonus} onChange={setRefBonus} labels={['Désactivé', '+1', '+2', '+3']} />
      <Label style={{ marginTop: spacing(7) }}>Badge NFC</Label>
      <Sub>Points maximum par client et par jour via le badge.</Sub>
      <Choice value={nfcDayMax} onChange={setNfcDayMax} labels={['1 / jour', '2 / jour', '3 / jour', '5 / jour', 'Sans limite']} values={[1, 2, 3, 5, 0]} />
      <Label style={{ marginTop: spacing(7) }}>Automatique</Label>
      <Row icon="gift-outline" title="Cadeau d’anniversaire" sub="+1 point et un message le jour J" right={<Toggle value={birthdayGift} onValueChange={setBirthdayGift} />} last />
      <Message text={msg?.text} ok={msg?.ok} />
    </Screen>
  );
}
