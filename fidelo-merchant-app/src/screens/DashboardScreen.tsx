import { useFocusEffect, useNavigation } from '@react-navigation/native';
import React, { useCallback, useState } from 'react';
import { RefreshControl, Text, View } from 'react-native';
import * as api from '../api/client';
import { flushQueue, queueCount } from '../storage/queue';
import { Avatar, BigNumber, Button, Empty, Label, Pill, RoundButton, Row, Screen } from '../components/ui';
import { SupportButton } from '../components/Support';
import { useAuth } from '../context/AuthContext';
import type { RootStackNavigation } from '../navigation/types';
import { colors, fonts, spacing } from '../theme/theme';

export function timeAgo(ts: number): string {
  const s = Math.floor(Date.now() / 1000) - ts;
  if (s < 60) return 'à l’instant';
  if (s < 3600) return `il y a ${Math.floor(s / 60)} min`;
  if (s < 86400) return `il y a ${Math.floor(s / 3600)} h`;
  const d = Math.floor(s / 86400);
  return d === 1 ? 'hier' : `il y a ${d} j`;
}

function Stat({ value, label }: { value: number | string; label: string }) {
  return (
    <View>
      <Text style={{ fontFamily: fonts.semibold, fontSize: 32, letterSpacing: -1, color: colors.text }}>{value}</Text>
      <Text style={{ fontFamily: fonts.regular, fontSize: 14, color: colors.muted }}>{label}</Text>
    </View>
  );
}

const KIT_ST: Record<string, string> = { paye: 'Payé — en préparation', expedie: 'En route 📦', pret: 'Prêt à retirer ✅' };

export default function DashboardScreen() {
  const navigation = useNavigation<RootStackNavigation>();
  const { shop, refresh } = useAuth();
  const [data, setData] = useState<api.HomeResult | null>(null);
  const [pending, setPending] = useState(0);
  const [flushMsg, setFlushMsg] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const shopId = shop?.id ?? '';
  const load = useCallback(async () => {
    const credited = await flushQueue(shopId);
    setPending(queueCount(shopId));
    if (credited) setFlushMsg(`${credited} point${credited > 1 ? 's' : ''} en attente crédité${credited > 1 ? 's' : ''} ✓`);
    const r = await api.home();
    if (r.ok) {
      setData(r);
      setErr(null);
      // en ligne seulement : relit le commerce (statut du kit, formule…) —
      // hors ligne, refresh() renverrait vers l'écran de connexion.
      void refresh();
    } else if (r.error === 'auth') {
      // session coupée à distance (mot de passe changé, appareil retiré)
      await refresh();
    } else setErr(api.errorText(r));
  }, [refresh, shopId]);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load])
  );

  const onRefresh = async () => {
    setRefreshing(true);
    await load();
    setRefreshing(false);
  };

  const unread = (data?.inboxUnread ?? 0) + (data?.annUnread ?? 0);
  const kit = (shop?.kit ?? null) as { st: string } | null;
  const quota = data?.quota ?? null;
  const al = (shop?.alert as string) ?? '';
  const jours = parseInt(al.split('_')[1] ?? '', 10);
  const reste = `encore ${jours} jour${jours > 1 ? 's' : ''}`;
  const alerte =
    al === 'quota_off'
      ? { t: '⛔ Compte en pause', s: 'Votre mois offert est terminé. Vos clients et leurs points sont conservés : choisissez une formule pour reprendre.' }
      : al === 'impaye'
        ? { t: '⚠️ Paiement refusé', s: 'Mettez à jour votre moyen de paiement pour garder votre formule.' }
        : al.startsWith('quota_')
          ? { t: '⚠️ 20 clients atteints', s: `Choisissez une formule pour en ajouter. Mois offert : ${reste}.` }
          : al.startsWith('trial_')
            ? { t: '⏳ Votre mois offert se termine', s: `Il vous reste ${reste.replace('encore ', '')}. Choisissez une formule pour continuer.` }
            : null;

  return (
    <Screen scroll tabBar refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={colors.accent} colors={[colors.accent]} />}>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: spacing(6), paddingTop: spacing(2.5) }}>
        <Avatar name={shop?.name} />
        <View style={{ flexDirection: 'row', gap: spacing(2.5) }}>
          <SupportButton shopName={shop?.name} />
          <View>
            <RoundButton icon="notifications-outline" label="Messages" onPress={() => navigation.navigate('Tabs', { screen: 'Inbox' } as never)} />
            {unread > 0 && <View style={{ position: 'absolute', top: 2, right: 2, width: 12, height: 12, borderRadius: 6, backgroundColor: colors.accent, borderWidth: 2, borderColor: colors.bg }} />}
          </View>
        </View>
      </View>

      <View style={{ paddingHorizontal: spacing(6), paddingTop: spacing(6) }}>
        <Text style={{ fontFamily: fonts.medium, fontSize: 13, letterSpacing: 1.5, color: colors.muted }}>POINTS DONNÉS AUJOURD’HUI</Text>
        <BigNumber value={data ? data.today.pts : '–'} size={150} style={{ marginLeft: -4, marginTop: spacing(1) }} />
        {quota !== null && quota <= 5 ? (
          <Pill text={quota === 0 ? '20 clients : maximum atteint' : `Encore ${quota} place${quota > 1 ? 's' : ''} client`} tone="dark" />
        ) : (
          <Pill text={data ? `${data.nClients} client${data.nClients > 1 ? 's' : ''} au total` : 'Chargement…'} />
        )}
      </View>

      {alerte ? (
        <View style={{ marginHorizontal: spacing(6), marginTop: spacing(5), padding: spacing(4), borderRadius: 22, backgroundColor: colors.card, borderWidth: 1.5, borderColor: '#ffb020' }}>
          <Text style={{ fontFamily: fonts.bold, fontSize: 17, color: colors.text }}>{alerte.t}</Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 14, lineHeight: 20, color: colors.muted, marginTop: 4 }}>{alerte.s}</Text>
          <Button title="Voir les offres" size="md" style={{ marginTop: spacing(3) }} onPress={() => navigation.navigate('Offers')} />
        </View>
      ) : null}
      {kit === null ? (
        <View style={{ marginHorizontal: spacing(6), marginTop: spacing(5), padding: spacing(4), borderRadius: 22, backgroundColor: colors.card, borderWidth: 1.5, borderColor: colors.accent }}>
          <Text style={{ fontFamily: fonts.bold, fontSize: 17, color: colors.text }}>📦 Commandez votre kit comptoir</Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 14, color: colors.muted, marginTop: 4 }}>1 badge NFC + 1 carte de comptoir NFC avec votre QR code — pour démarrer avec vos clients.</Text>
          <Button title="Recevoir mon kit · 19 €" size="md" style={{ marginTop: spacing(3) }} onPress={() => navigation.navigate('Kit')} />
        </View>
      ) : kit && kit.st !== 'remis' ? (
        <View style={{ marginHorizontal: spacing(6), marginTop: spacing(5) }}>
          <Row icon="cube-outline" title="Kit comptoir" sub={KIT_ST[kit.st] ?? kit.st} onPress={() => navigation.navigate('Kit')} last />
        </View>
      ) : null}
      {pending > 0 ? (
        <View style={{ paddingHorizontal: spacing(6), paddingTop: spacing(3) }}>
          <Pill text={`⏳ ${pending} point${pending > 1 ? 's' : ''} hors ligne en attente`} tone="dark" />
        </View>
      ) : null}
      {flushMsg ? (
        <View style={{ paddingHorizontal: spacing(6), paddingTop: spacing(3) }}>
          <Pill text={flushMsg} />
        </View>
      ) : null}
      {data && data.goal ? (
        <View style={{ paddingHorizontal: spacing(6), paddingTop: spacing(5) }}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
            <Text style={{ fontFamily: fonts.medium, fontSize: 13, color: colors.muted }}>Objectif du jour</Text>
            <Text style={{ fontFamily: fonts.bold, fontSize: 13, color: colors.accent }}>{`${data.today.pts}/${data.goal}`}</Text>
          </View>
          <View style={{ height: 8, borderRadius: 4, backgroundColor: colors.card, marginTop: spacing(2), overflow: 'hidden' }}>
            <View style={{ width: `${Math.min(100, Math.round((data.today.pts / data.goal) * 100))}%`, height: '100%', borderRadius: 4, backgroundColor: colors.accent }} />
          </View>
        </View>
      ) : null}

      <View style={{ flexDirection: 'row', gap: spacing(8.5), paddingHorizontal: spacing(6), paddingTop: spacing(7) }}>
        <Stat value={data?.today.rw ?? '–'} label="cadeaux" />
        <Stat value={data?.nClients ?? '–'} label="clients" />
        <Stat value={unread} label="non lus" />
      </View>

      <View style={{ paddingHorizontal: spacing(6), marginTop: spacing(7.5), gap: spacing(3) }}>
        <Button title="Scanner une carte" icon="scan" onPress={() => navigation.navigate('Scan')} style={{ height: 76, borderRadius: 38 }} />
        <View style={{ flexDirection: 'row', gap: spacing(3) }}>
          <Button title="Nouveau" icon="person-add-outline" variant="secondary" size="md" style={{ flex: 1 }} onPress={() => navigation.navigate('ClientDetail', { mode: 'create' })} />
          <Button title="Saisir code" icon="keypad-outline" variant="secondary" size="md" style={{ flex: 1 }} onPress={() => navigation.navigate('Scan', { manual: true })} />
        </View>
      </View>

      <Label style={{ marginTop: spacing(8) }}>Activité récente</Label>
      {err ? <Empty text={err} /> : null}
      {!err && data && data.feed.length === 0 ? <Empty text="Aucun passage pour l’instant. Scannez la carte d’un client pour commencer." /> : null}
      {(data?.feed ?? []).slice(0, 8).map((c, i, arr) => (
        <Row
          key={c.id}
          leading={<Avatar name={c.name} />}
          title={c.name}
          sub={timeAgo(c.last)}
          last={i === arr.length - 1}
          onPress={() => navigation.navigate('ClientDetail', { mode: 'view', cid: c.id })}
          right={
            <Text style={{ fontFamily: fonts.bold, fontSize: 22, letterSpacing: -0.8, color: colors.text }}>
              {c.points}
              <Text style={{ fontFamily: fonts.medium, fontSize: 14, color: colors.muted, letterSpacing: 0 }}> pts</Text>
            </Text>
          }
        />
      ))}
    </Screen>
  );
}
