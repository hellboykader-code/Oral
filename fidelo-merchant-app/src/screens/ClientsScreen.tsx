import { useFocusEffect, useNavigation } from '@react-navigation/native';
import React, { useCallback, useMemo, useRef, useState } from 'react';
import { FlatList, RefreshControl, ScrollView, Text, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import * as api from '../api/client';
import { Avatar, Chip, Empty, Icon, RoundButton, Row } from '../components/ui';
import type { RootStackNavigation } from '../navigation/types';
import { colors, fonts, spacing } from '../theme/theme';
import { timeAgo } from './DashboardScreen';
import { useAuth } from '../context/AuthContext';
import { joinQrParams } from '../config/links';

type Filter = 'all' | 'reward' | 'fideles' | 'nouveaux' | 'endormis';
const FILTERS: { v: Filter; label: string }[] = [
  { v: 'all', label: 'Tous' },
  { v: 'reward', label: 'Récompense prête' },
  { v: 'fideles', label: 'Fidèles' },
  { v: 'nouveaux', label: 'Nouveaux' },
  { v: 'endormis', label: 'Endormis' },
];

/* Mêmes seuils que client_segment() côté serveur (lib.php) : inactif > 14 j
   = endormi ; ≥ 10 pts = fidèle ; sinon nouveau. */
function match(c: api.Client, f: Filter): boolean {
  const idle = Date.now() / 1000 - c.last > 14 * 86400;
  switch (f) {
    case 'reward':
      return !!c.claim;
    case 'endormis':
      return idle;
    case 'fideles':
      return !idle && c.points >= 10;
    case 'nouveaux':
      return !idle && c.points < 10;
    default:
      return true;
  }
}

export default function ClientsScreen() {
  const navigation = useNavigation<RootStackNavigation>();
  const insets = useSafeAreaInsets();
  const [q, setQ] = useState('');
  const [filter, setFilter] = useState<Filter>('all');
  const [clients, setClients] = useState<api.Client[]>([]);
  const [loaded, setLoaded] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const qRef = useRef('');

  const load = useCallback(async (query: string) => {
    const r = await api.listClients(query);
    setLoaded(true);
    if (r.ok) {
      setClients(r.clients);
      setErr(null);
    } else setErr(api.errorText(r));
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load(qRef.current);
    }, [load])
  );

  const onSearch = (v: string) => {
    setQ(v);
    qRef.current = v;
    if (timer.current) clearTimeout(timer.current);
    timer.current = setTimeout(() => void load(v), 250);
  };

  const { shop } = useAuth();
  const joinQr = joinQrParams(shop);
  const list = useMemo(() => clients.filter((c) => match(c, filter)), [clients, filter]);

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg, paddingTop: insets.top }}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'flex-end', paddingHorizontal: spacing(6), paddingTop: spacing(3.5) }}>
        <View style={{ flex: 1 }}>
          <Text style={{ fontFamily: fonts.bold, fontSize: 44, lineHeight: 46, letterSpacing: -1.8, color: colors.text }}>Clients</Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 16, color: colors.muted, marginTop: 4 }}>
            {loaded ? `${clients.length} client${clients.length > 1 ? 's' : ''}${q ? ' trouvés' : ''}` : ' '}
          </Text>
        </View>
        <View style={{ flexDirection: 'row', gap: spacing(2.5) }}>
          {joinQr ? <RoundButton icon="qr-code-outline" label="QR d’inscription" size={52} onPress={() => navigation.navigate('QrShare', joinQr)} /> : null}
          <RoundButton icon="add" label="Nouveau client" variant="accent" size={52} onPress={() => navigation.navigate('ClientDetail', { mode: 'create' })} />
        </View>
      </View>

      <View style={{ marginHorizontal: spacing(6), marginTop: spacing(4.5), height: 56, borderRadius: 28, backgroundColor: colors.surface, flexDirection: 'row', alignItems: 'center', paddingHorizontal: spacing(5), gap: spacing(2.5) }}>
        <Icon name="search" size={21} color={colors.placeholder} />
        <TextInput
          value={q}
          onChangeText={onSearch}
          placeholder="Nom ou téléphone"
          placeholderTextColor={colors.placeholder}
          selectionColor={colors.accent}
          style={{ flex: 1, fontFamily: fonts.medium, fontSize: 18, color: colors.text }}
          returnKeyType="search"
        />
      </View>

      <View>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: spacing(2), paddingHorizontal: spacing(6), paddingVertical: spacing(3.5) }}>
          {FILTERS.map((f) => (
            <Chip key={f.v} label={f.label} selected={filter === f.v} onPress={() => setFilter(f.v)} />
          ))}
        </ScrollView>
      </View>

      <FlatList
        data={list}
        keyExtractor={(c) => c.id}
        keyboardShouldPersistTaps="handled"
        contentContainerStyle={{ paddingBottom: spacing(6) }}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            tintColor={colors.accent}
            colors={[colors.accent]}
            onRefresh={async () => {
              setRefreshing(true);
              await load(q);
              setRefreshing(false);
            }}
          />
        }
        ListEmptyComponent={loaded ? <Empty text={err ?? (q || filter !== 'all' ? 'Aucun client ne correspond.' : 'Aucun client pour l’instant. Ajoutez-en un avec le bouton +.')} /> : undefined}
        renderItem={({ item }) => (
          <Row
            leading={<Avatar name={item.name} />}
            title={item.name}
            sub={item.claim ? `Récompense prête · ${item.claim.t}` : `${timeAgo(item.last)} · ${item.visits} visite${item.visits > 1 ? 's' : ''}`}
            onPress={() => navigation.navigate('ClientDetail', { mode: 'view', cid: item.id })}
            right={
              <Text style={{ fontFamily: fonts.bold, fontSize: 28, letterSpacing: -1, color: item.claim ? colors.accent : colors.text }}>
                {item.points}
                <Text style={{ fontFamily: fonts.medium, fontSize: 14, letterSpacing: 0, color: colors.muted }}> pts</Text>
              </Text>
            }
          />
        )}
      />
    </View>
  );
}
