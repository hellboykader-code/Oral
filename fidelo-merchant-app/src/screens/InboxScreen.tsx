import { useFocusEffect, useNavigation } from '@react-navigation/native';
import React, { useCallback, useState } from 'react';
import { Pressable, RefreshControl, Text, View } from 'react-native';
import * as api from '../api/client';
import { Avatar, Chip, Empty, Icon, Row, Screen } from '../components/ui';
import type { RootStackNavigation } from '../navigation/types';
import { colors, fonts, spacing } from '../theme/theme';
import { timeAgo } from './DashboardScreen';

export default function InboxScreen() {
  const navigation = useNavigation<RootStackNavigation>();
  const [tab, setTab] = useState<'clients' | 'annonces'>('clients');
  const [messages, setMessages] = useState<api.InboxMessage[]>([]);
  const [annonces, setAnnonces] = useState<api.Announcement[]>([]);
  const [loaded, setLoaded] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const load = useCallback(async () => {
    const [m, a] = await Promise.all([api.getInbox(), api.getAnnouncements()]);
    setLoaded(true);
    if (m.ok) setMessages(m.messages);
    if (a.ok) setAnnonces(a.items);
    setErr(!m.ok ? api.errorText(m) : null);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load])
  );

  const unread = messages.filter((m) => !m.read).length;

  return (
    <Screen
      scroll
      tabBar
      refreshControl={
        <RefreshControl
          refreshing={refreshing}
          tintColor={colors.accent}
          colors={[colors.accent]}
          onRefresh={async () => {
            setRefreshing(true);
            await load();
            setRefreshing(false);
          }}
        />
      }
    >
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: spacing(6), paddingTop: spacing(3.5) }}>
        <Text style={{ fontFamily: fonts.bold, fontSize: 44, lineHeight: 46, letterSpacing: -1.8, color: colors.text }}>Messages</Text>
        <Pressable
          onPress={() => navigation.navigate('Broadcast')}
          style={({ pressed }) => ({ backgroundColor: colors.accent, borderRadius: 22, paddingVertical: 10, paddingHorizontal: 16, flexDirection: 'row', alignItems: 'center', gap: 6, opacity: pressed ? 0.8 : 1 })}
        >
          <Icon name="add" size={18} color={colors.accentInk} />
          <Text style={{ fontFamily: fonts.bold, fontSize: 16, color: colors.accentInk }}>Groupé</Text>
        </Pressable>
      </View>

      <View style={{ flexDirection: 'row', gap: spacing(2), paddingHorizontal: spacing(6), paddingTop: spacing(4), paddingBottom: spacing(2) }}>
        <Chip label="Clients" count={unread || undefined} selected={tab === 'clients'} onPress={() => setTab('clients')} />
        <Chip label="Annonces Fidelo" selected={tab === 'annonces'} onPress={() => setTab('annonces')} />
      </View>

      {tab === 'clients' ? (
        <>
          {loaded && messages.length === 0 && <Empty text={err ?? 'Aucun message. Vos clients peuvent vous écrire depuis leur carte de fidélité.'} />}
          {messages.map((m, i) => (
            <Row
              key={m.id ?? `${m.at}-${i}`}
              leading={<Avatar name={m.name} />}
              title={m.name}
              sub={m.text}
              last={i === messages.length - 1}
              onPress={m.cid ? () => navigation.navigate('ClientDetail', { mode: 'view', cid: m.cid as string }) : undefined}
              right={
                <View style={{ alignItems: 'flex-end', gap: 6 }}>
                  <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted }}>{timeAgo(m.at)}</Text>
                  {!m.read && <View style={{ width: 11, height: 11, borderRadius: 6, backgroundColor: colors.accent }} />}
                </View>
              }
            />
          ))}
          <Row icon="time-outline" title="Historique des envois groupés" onPress={() => navigation.navigate('BroadcastHistory')} last />
        </>
      ) : (
        <>
          {loaded && annonces.length === 0 && <Empty text="Aucune annonce de l’équipe Fidelo pour le moment." />}
          {annonces.map((a, i) => (
            <View key={`${a.at}-${i}`} style={{ marginHorizontal: spacing(6), marginTop: spacing(3), backgroundColor: colors.card, borderRadius: 24, padding: spacing(5) }}>
              <Text style={{ fontFamily: fonts.medium, fontSize: 13, color: colors.muted }}>{new Date(a.at * 1000).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })}</Text>
              <Text style={{ fontFamily: fonts.bold, fontSize: 19, letterSpacing: -0.4, color: colors.text, marginTop: 4 }}>{a.title}</Text>
              <Text style={{ fontFamily: fonts.regular, fontSize: 15.5, lineHeight: 22, color: '#cfcfcf', marginTop: 6 }}>{a.body}</Text>
            </View>
          ))}
        </>
      )}
    </Screen>
  );
}
