import React, { useCallback, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import * as api from '../../api/client';
import { Avatar, Button, Chip, Empty, Field, Label, Message, NavBar, Row, Screen, Sub, Title, Toggle } from '../../components/ui';
import { colors, fonts, radius, spacing } from '../../theme/theme';

/* Relance automatique des clients endormis + bilan du mois (relance.php).
   Même réglages que l'espace web : wbOn / wbDays / wbGift / wbMsg / repOn. */
const DAYS = [21, 30, 45, 60];
const GIFTS = [0, 1, 2, 3];

function Stat({ n, label, hi }: { n: number; label: string; hi?: boolean }) {
  return (
    <View style={{ width: '48%', backgroundColor: hi ? colors.accent : colors.card, borderRadius: radius.md, padding: spacing(4), marginTop: spacing(2) }}>
      <Text style={{ fontFamily: fonts.bold, fontSize: 30, letterSpacing: -1, color: hi ? colors.accentInk : colors.text }}>{n}</Text>
      <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: hi ? colors.accentInk : colors.muted, marginTop: 2 }}>{label}</Text>
    </View>
  );
}

export default function BilanScreen() {
  const [data, setData] = useState<api.BilanResult | null>(null);
  const [sleepers, setSleepers] = useState<api.Sleeper[]>([]);
  const [done, setDone] = useState<Record<string, boolean>>({});
  const [wbOn, setWbOn] = useState(true);
  const [wbDays, setWbDays] = useState(30);
  const [wbGift, setWbGift] = useState(1);
  const [wbMsg, setWbMsg] = useState('');
  const [repOn, setRepOn] = useState(true);
  const [saving, setSaving] = useState(false);
  const [mailing, setMailing] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const load = useCallback(async () => {
    const [b, s] = await Promise.all([api.getBilan(), api.getStats()]);
    if (b.ok) {
      setData(b);
      setWbOn(b.wb.on);
      setWbDays(b.wb.days);
      setWbGift(b.wb.gift);
      setWbMsg(b.wb.msg || '');
      setRepOn(b.repOn);
    } else setMsg({ ok: false, text: api.errorText(b) });
    if (s.ok) setSleepers(s.sleepers ?? []);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load])
  );

  const save = async () => {
    setSaving(true);
    setMsg(null);
    const r = await api.setSettings({ wbOn, wbDays, wbGift, wbMsg: wbMsg.trim(), repOn });
    setSaving(false);
    if (r.ok) {
      setMsg({ ok: true, text: 'Réglages enregistrés.' });
      void load();
    } else setMsg({ ok: false, text: api.errorText(r) });
  };

  const mailNow = async () => {
    setMailing(true);
    setMsg(null);
    const r = await api.sendBilanMail();
    setMailing(false);
    if (r.ok) setMsg({ ok: true, text: `Bilan envoyé à ${r.to ?? 'votre adresse e-mail'}.` });
    else setMsg({ ok: false, text: r.error === 'rate' ? 'Déjà envoyé — réessayez dans une heure.' : 'Envoi impossible pour le moment.' });
  };

  const relancer = async (c: api.Sleeper) => {
    const r = await api.relance(c.id);
    if (r.ok) {
      setDone((d) => ({ ...d, [c.id]: true }));
      setMsg({ ok: true, text: r.push ? `${c.name} : message envoyé sur sa carte + notification.` : `${c.name} : message déposé sur sa carte.` });
    } else setMsg({ ok: false, text: api.errorText(r) });
  };

  if (!data) {
    return (
      <Screen>
        <NavBar />
        <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center' }}>
          {msg ? <Message text={msg.text} ok={msg.ok} /> : <ActivityIndicator color={colors.accent} />}
        </View>
      </Screen>
    );
  }

  const c = data.cur;
  const p = data.prev;

  return (
    <Screen scroll dock={<Button title="Enregistrer" onPress={save} loading={saving} />}>
      <NavBar />
      <Title size="title">Relance auto & bilan</Title>
      <Sub>Un client qui ne revient plus reçoit automatiquement un message sur sa carte (et une notification s’il les a acceptées), avec un petit cadeau. Une seule fois par absence.</Sub>

      <Label style={{ marginTop: spacing(6) }}>{`Bilan de ${c.mois}`}</Label>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', paddingHorizontal: spacing(6) }}>
        <Stat n={c.visites} label="passages" hi />
        <Stat n={c.nouveaux} label="nouveaux clients" />
        <Stat n={c.retours} label="revenus grâce à la relance" />
        <Stat n={c.avis} label="avis Google ouverts" />
      </View>
      <Sub style={{ marginTop: spacing(3) }}>{`Mois dernier (${p.mois}) : ${p.visites} passages · ${p.nouveaux} nouveaux · ${p.retours} revenus grâce à la relance.`}</Sub>

      <Label style={{ marginTop: spacing(7) }}>Relance automatique</Label>
      <Row
        icon="heart-outline"
        title="Relancer les clients absents"
        sub={data.wbPending ? `${data.wbPending} à relancer au prochain passage` : 'Aucun client à relancer pour l’instant'}
        right={<Toggle value={wbOn} onValueChange={setWbOn} />}
        last
      />
      {wbOn ? (
        <>
          <Sub style={{ marginTop: spacing(4) }}>Absents depuis</Sub>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2), paddingHorizontal: spacing(6), marginTop: spacing(2) }}>
            {DAYS.map((d) => (
              <Chip key={d} label={`${d} jours`} selected={wbDays === d} onPress={() => setWbDays(d)} />
            ))}
          </View>
          <Sub style={{ marginTop: spacing(4) }}>Cadeau pour revenir</Sub>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2), paddingHorizontal: spacing(6), marginTop: spacing(2) }}>
            {GIFTS.map((g) => (
              <Chip key={g} label={g ? `+${g} pt${g > 1 ? 's' : ''}` : 'Message seul'} selected={wbGift === g} onPress={() => setWbGift(g)} />
            ))}
          </View>
          <Field
            label="Message (facultatif)"
            hint="Variables : {prenom}, {commerce}. Le cadeau est ajouté automatiquement à la fin."
            value={wbMsg}
            onChangeText={setWbMsg}
            placeholder="Vous nous manquez{prenom} ! Repassez nous voir chez {commerce}."
            maxLength={160}
            multiline
          />
        </>
      ) : null}

      <Label style={{ marginTop: spacing(7) }}>Bilan par e-mail</Label>
      <Row icon="mail-outline" title="Recevoir mon bilan" sub="Chaque 1er du mois" right={<Toggle value={repOn} onValueChange={setRepOn} />} last />
      <View style={{ paddingHorizontal: spacing(6), marginTop: spacing(3) }}>
        <Button title="Recevoir le bilan du mois maintenant" variant="secondary" icon="mail-outline" onPress={mailNow} loading={mailing} />
      </View>

      <Message text={msg?.text} ok={msg?.ok} />

      <Label style={{ marginTop: spacing(7) }}>Clients endormis</Label>
      {sleepers.length === 0 ? (
        <Empty text="Aucun client endormi ✓" />
      ) : (
        sleepers.map((s) => (
          <View key={s.id} style={{ flexDirection: 'row', alignItems: 'center', gap: spacing(3), marginHorizontal: spacing(6), paddingVertical: spacing(3), borderBottomWidth: 1, borderBottomColor: colors.line }}>
            <Avatar name={s.name} size={42} />
            <View style={{ flex: 1 }}>
              <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: colors.text }} numberOfLines={1}>
                {s.name}
              </Text>
              <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted }} numberOfLines={1}>
                {`💤 ${s.days} j · ${s.points} pts`}
              </Text>
            </View>
            <Button title={done[s.id] ? '✓ Relancé' : 'Relancer'} size="md" variant={done[s.id] ? 'secondary' : 'primary'} disabled={!!done[s.id]} onPress={() => relancer(s)} />
          </View>
        ))
      )}
    </Screen>
  );
}
