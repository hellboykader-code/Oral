import { useFocusEffect, useNavigation } from '@react-navigation/native';
import React, { useCallback, useState } from 'react';
import { Text, View } from 'react-native';
import * as api from '../api/client';
import { useAuth } from '../context/AuthContext';
import { Button, Chip, Field, Label, Message, NavBar, Screen, Title } from '../components/ui';
import { Logo } from '../components/Logo';
import type { RootStackNavigation } from '../navigation/types';
import { colors, fonts, radius, spacing } from '../theme/theme';

const SEGMENTS: { v: api.Segment; label: string }[] = [
  { v: 'all', label: 'Tous' },
  { v: 'champions', label: 'Champions' },
  { v: 'fideles', label: 'Fidèles' },
  { v: 'nouveaux', label: 'Nouveaux' },
  { v: 'endormis', label: 'Endormis' },
];
const MAX = 160;

/* Modèles prêts (feuille de route : « il me reste de la marchandise »…). */
const TEMPLATES: { label: string; title: string; body: string }[] = [
  { label: "📦 Il me reste…", title: "Il me reste de la marchandise !", body: "Il me reste quelques produits du jour : -50 % jusqu’à 19 h. Premiers arrivés, premiers servis !" },
  { label: "✨ Nouveauté", title: "Nouveau chez nous", body: "Découvrez notre nouveauté cette semaine — venez la goûter / l’essayer en boutique !" },
  { label: "🎁 Offre du jour", title: "Offre du jour", body: "Aujourd’hui seulement : 1 point en double sur votre carte. On vous attend !" },
  { label: "⏰ Horaires", title: "Information horaires", body: "Attention : nous serons fermés exceptionnellement ce jour. Merci de votre fidélité !" },
  { label: "💚 Vous nous manquez", title: "Vous nous manquez !", body: "Ça fait un moment ! Repassez nous voir cette semaine, une petite surprise vous attend." },
];

export default function BroadcastScreen() {
  const navigation = useNavigation<RootStackNavigation>();
  const { shop } = useAuth();
  const [segment, setSegment] = useState<api.Segment>('all');
  const [counts, setCounts] = useState<Partial<Record<api.Segment, number>>>({});
  const [title, setTitle] = useState('');
  const [body, setBody] = useState('');
  const [sending, setSending] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  useFocusEffect(
    useCallback(() => {
      void (async () => {
        const r = await api.getStats();
        if (r.ok) setCounts({ all: r.nClients, ...r.seg });
      })();
    }, [])
  );

  const n = counts[segment];

  const send = async () => {
    if (!body.trim()) {
      setMsg({ ok: false, text: 'Écrivez un message.' });
      return;
    }
    setSending(true);
    setMsg(null);
    const r = await api.sendBroadcast(title.trim() || shop?.name || 'Fidelo', body.trim(), segment);
    setSending(false);
    if (r.ok) {
      setMsg({ ok: true, text: `Envoyé à ${r.clients} client${r.clients > 1 ? 's' : ''} ✓` });
      setTitle('');
      setBody('');
    } else setMsg({ ok: false, text: api.errorText(r) });
  };

  return (
    <Screen
      scroll
      dock={
        <>
          <Button title={n !== undefined ? `Envoyer à ${n} client${n > 1 ? 's' : ''}` : 'Envoyer'} icon="send" onPress={send} loading={sending} disabled={n === 0} />
          <Button title="Voir l’historique" variant="ghost" size="md" onPress={() => navigation.navigate('BroadcastHistory')} />
        </>
      }
    >
      <NavBar left="close" />
      <Title style={{ fontSize: 40 }}>Message groupé</Title>

      <Label style={{ marginTop: spacing(5) }}>Destinataires</Label>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2), paddingHorizontal: spacing(6) }}>
        {SEGMENTS.map((s) => (
          <Chip key={s.v} label={s.label} count={counts[s.v]} selected={segment === s.v} onPress={() => setSegment(s.v)} />
        ))}
      </View>

      <Label style={{ marginTop: spacing(5) }}>Modèles prêts</Label>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2), paddingHorizontal: spacing(6) }}>
        {TEMPLATES.map((t) => (
          <Chip
            key={t.label}
            label={t.label}
            onPress={() => {
              setTitle(t.title);
              setBody(t.body.slice(0, MAX));
            }}
          />
        ))}
      </View>

      <Field label="Titre" value={title} onChangeText={setTitle} placeholder="On vous attend !" maxLength={60} />
      <Field
        label="Message"
        value={body}
        onChangeText={(v) => setBody(v.slice(0, MAX))}
        placeholder="Un café offert pour votre retour cette semaine…"
        multiline
        hint={`${body.length} / ${MAX} caractères — affiché sur la carte et en notification.`}
      />

      <Label>Aperçu</Label>
      <View style={{ marginHorizontal: spacing(6), backgroundColor: '#161616', borderRadius: radius.md, padding: spacing(3.5), flexDirection: 'row', gap: spacing(3), alignItems: 'center' }}>
        <Logo size={40} />
        <View style={{ flex: 1 }}>
          <Text style={{ fontFamily: fonts.regular, fontSize: 12.5, color: colors.muted }}>{shop?.name ?? 'Votre commerce'} · maintenant</Text>
          <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: colors.text }} numberOfLines={1}>
            {title.trim() || shop?.name || 'Titre'}
          </Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 14, color: '#cfcfcf' }} numberOfLines={2}>
            {body.trim() || 'Votre message apparaîtra ici.'}
          </Text>
        </View>
      </View>
      <Message text={msg?.text} ok={msg?.ok} />
    </Screen>
  );
}
