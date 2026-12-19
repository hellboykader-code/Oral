import { useFocusEffect } from '@react-navigation/native';
import React, { useCallback, useState } from 'react';
import { Pressable, ScrollView, Text, View } from 'react-native';
import * as api from '../api/client';
import { Button, Card, Field, Pill } from '../components/ui';
import { colors, spacing } from '../theme/theme';

const SEGMENTS: { v: api.Segment; label: string }[] = [
  { v: 'all', label: 'Tous' },
  { v: 'champions', label: 'Champions' },
  { v: 'fideles', label: 'Fidèles' },
  { v: 'nouveaux', label: 'Nouveaux' },
  { v: 'endormis', label: 'Endormis' },
];

export default function InboxScreen() {
  const [messages, setMessages] = useState<api.InboxMessage[]>([]);
  const [history, setHistory] = useState<api.BroadcastItem[]>([]);
  const [segment, setSegment] = useState<api.Segment>('all');
  const [title, setTitle] = useState('');
  const [body, setBody] = useState('');
  const [sending, setSending] = useState(false);
  const [sentMsg, setSentMsg] = useState<string | null>(null);

  const load = useCallback(async () => {
    const [inboxRes, histRes] = await Promise.all([api.getInbox(), api.getBroadcastHistory()]);
    if (inboxRes.ok) setMessages(inboxRes.messages);
    if (histRes.ok) setHistory(histRes.items);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load])
  );

  const send = async () => {
    if (!body.trim()) {
      setSentMsg('Écrivez un message.');
      return;
    }
    setSending(true);
    setSentMsg(null);
    const r = await api.sendBroadcast(title.trim() || 'Fidelo', body.trim(), segment);
    setSending(false);
    if (r.ok) {
      setSentMsg(`✓ Envoyé à ${r.clients} client(s) (${r.sent} notification(s) poussée(s)).`);
      setTitle('');
      setBody('');
      load();
    } else {
      setSentMsg('Erreur — réessayez.');
    }
  };

  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing(5) }}>
      <Text style={{ fontSize: 20, fontWeight: '700', color: colors.ink, marginBottom: spacing(4) }}>
        Messages & annonces
      </Text>

      <Text style={{ fontSize: 15, fontWeight: '700', color: colors.ink, marginBottom: spacing(2.5) }}>
        Envoyer un message groupé
      </Text>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2), marginBottom: spacing(3) }}>
        {SEGMENTS.map((s) => (
          <Pressable key={s.v} onPress={() => setSegment(s.v)}>
            <Pill text={s.label} tone={segment === s.v ? 'terracotta' : 'ink'} />
          </Pressable>
        ))}
      </View>
      <Field placeholder="Titre (optionnel)" value={title} onChangeText={setTitle} />
      <Field
        placeholder="Votre message…"
        value={body}
        onChangeText={setBody}
        multiline
        numberOfLines={3}
        style={{ minHeight: 80, textAlignVertical: 'top' }}
      />
      {sentMsg && <Text style={{ color: colors.muted, fontSize: 13, marginBottom: spacing(2) }}>{sentMsg}</Text>}
      <Button title="Envoyer" onPress={send} loading={sending} />

      <View style={{ height: spacing(8) }} />

      <Text style={{ fontSize: 15, fontWeight: '700', color: colors.ink, marginBottom: spacing(2.5) }}>
        Messages de vos clients
      </Text>
      {messages.length === 0 ? (
        <Text style={{ color: colors.faint, marginBottom: spacing(5) }}>Aucun message.</Text>
      ) : (
        messages.map((m, i) => (
          <Card key={i} style={{ marginBottom: spacing(2.5) }}>
            <Text style={{ fontWeight: '700', color: colors.ink }}>{m.name}</Text>
            <Text style={{ color: colors.ink, marginTop: 4 }}>{m.body}</Text>
            <Text style={{ fontSize: 11, color: colors.faint, marginTop: 4 }}>
              {new Date(m.at * 1000).toLocaleString('fr-FR')}
            </Text>
          </Card>
        ))
      )}

      <View style={{ height: spacing(8) }} />

      <Text style={{ fontSize: 15, fontWeight: '700', color: colors.ink, marginBottom: spacing(2.5) }}>
        Historique des envois groupés
      </Text>
      {history.length === 0 ? (
        <Text style={{ color: colors.faint, marginBottom: spacing(10) }}>Aucun envoi.</Text>
      ) : (
        history.map((h, i) => (
          <Card key={i} style={{ marginBottom: spacing(2.5) }}>
            <Text style={{ fontWeight: '700', color: colors.ink }}>{h.title}</Text>
            <Text style={{ color: colors.muted, marginTop: 2, fontSize: 13 }}>{h.body}</Text>
            <Text style={{ fontSize: 11, color: colors.faint, marginTop: 4 }}>
              {new Date(h.at * 1000).toLocaleString('fr-FR')} · {h.clients} client(s) · {h.sent} notif(s)
            </Text>
          </Card>
        ))
      )}
    </ScrollView>
  );
}
