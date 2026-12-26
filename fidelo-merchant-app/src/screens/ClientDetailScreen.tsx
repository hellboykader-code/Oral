import { useNavigation, useRoute, type RouteProp } from '@react-navigation/native';
import * as Haptics from 'expo-haptics';
import React, { useCallback, useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Linking, Text, View } from 'react-native';
import * as api from '../api/client';
import { useAuth } from '../context/AuthContext';
import { Avatar, BigNumber, Button, Field, Label, Message, NavBar, Pill, Progress, RoundButton, Row, Screen, Sub, Title } from '../components/ui';
import type { RootStackNavigation, RootStackParamList } from '../navigation/types';
import { colors, fonts, spacing } from '../theme/theme';

type Route = RouteProp<RootStackParamList, 'ClientDetail'>;

const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

/* Le serveur stocke l'anniversaire en MM-DD (jamais l'année) et attend
   AAAA-MM-JJ en entrée : on saisit « JJ/MM » et on envoie 2000-MM-JJ. */
function bdayToInput(b?: string): string {
  const m = /^(\d{2})-(\d{2})$/.exec(b ?? '');
  return m ? `${m[2]}/${m[1]}` : '';
}
function bdayToApi(v: string): string | null {
  const t = v.trim();
  if (!t) return '';
  const m = /^(\d{1,2})\s*[/.-]\s*(\d{1,2})$/.exec(t);
  if (!m) return null;
  const d = m[1].padStart(2, '0');
  const mo = m[2].padStart(2, '0');
  return `2000-${mo}-${d}`;
}
function bdayLabel(b?: string): string {
  const m = /^(\d{2})-(\d{2})$/.exec(b ?? '');
  if (!m) return 'Non renseigné';
  return `${parseInt(m[2], 10)} ${MOIS[parseInt(m[1], 10) - 1] ?? ''}`;
}

export default function ClientDetailScreen() {
  const route = useRoute<Route>();
  const navigation = useNavigation<RootStackNavigation>();
  const { shop } = useAuth();
  const isCreate = route.params.mode === 'create';
  const cid = route.params.mode === 'view' ? route.params.cid : null;

  const [client, setClient] = useState<api.Client | null>(null);
  const [loading, setLoading] = useState(!isCreate);
  const [loadErr, setLoadErr] = useState<string | null>(null);
  const [editing, setEditing] = useState(isCreate);
  const [name, setName] = useState('');
  const [tel, setTel] = useState('');
  const [bday, setBday] = useState('');
  const [saving, setSaving] = useState(false);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [note, setNote] = useState<string | null>(null);

  const fill = (c: api.Client) => {
    setClient(c);
    setName(c.name);
    setTel(c.tel === '—' ? '' : c.tel);
    setBday(bdayToInput(c.bday));
  };

  const load = useCallback(async () => {
    if (!cid) return;
    setLoading(true);
    const r = await api.getClient(cid);
    setLoading(false);
    if (r.ok) fill(r.client);
    else setLoadErr(api.errorText(r, 'Client introuvable.'));
  }, [cid]);

  useEffect(() => {
    void (async () => {
      await load();
    })();
  }, [load]);

  const flash = (t: string) => {
    setNote(t);
    setTimeout(() => setNote(null), 2500);
  };

  const save = async () => {
    if (!name.trim()) {
      setErr('Le nom est obligatoire.');
      return;
    }
    const b = bdayToApi(bday);
    if (b === null) {
      setErr('Anniversaire : format JJ/MM (ex. 14/07).');
      return;
    }
    setSaving(true);
    setErr(null);
    const r = isCreate ? await api.addClient(name.trim(), tel.trim(), b) : await api.editClient((client as api.Client).id, name.trim(), tel.trim(), b);
    setSaving(false);
    if (r.ok) {
      if (isCreate) {
        const created = r.client;
        navigation.replace('ClientDetail', { mode: 'view', cid: created.id });
        navigation.navigate('QrShare', {
          title: (r as { existing?: boolean }).existing ? `${created.name} a déjà une carte` : `Carte de ${created.name}`,
          sub: 'Le client scanne ce code avec son téléphone : sa carte de fidélité s’ouvre, il peut l’ajouter à Google Wallet.',
          url: `${api.BASE_URL}/carte.php?c=${created.card}`,
          caption: `fidelo.site/carte.php?c=${created.card}`,
          printUrl: `${api.BASE_URL}/carteimp.php?c=${created.card}`,
          printLabel: 'Imprimer sa carte',
          shareText: 'Votre carte de fidélité :',
        });
        return;
      }
      fill(r.client);
      setEditing(false);
    } else setErr(r.error === 'bday' ? 'Date d’anniversaire invalide.' : api.errorText(r));
  };

  const adjust = async (delta: number) => {
    if (!client || busy) return;
    setBusy(true);
    const r = await api.adjustPoints(client.id, delta);
    setBusy(false);
    if (r.ok) {
      Haptics.impactAsync(Haptics.ImpactFeedbackStyle.Medium);
      setClient(r.client);
    } else flash(api.errorText(r));
  };

  const redeem = (rw: api.Reward) => {
    if (!client) return;
    Alert.alert(`Offrir « ${rw.t} » ?`, `${rw.pts} points seront déduits de la carte de ${client.name}.`, [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Offrir',
        onPress: async () => {
          const r = await api.redeemReward(client.id, rw.pts, rw.t);
          if (r.ok) {
            Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
            setClient(r.client);
            flash('Récompense offerte ✓');
          } else Alert.alert('Récompense non validée', api.errorText(r));
        },
      },
    ]);
  };

  const relance = async () => {
    if (!client) return;
    const r = await api.relance(client.id);
    flash(r.ok ? 'Relance envoyée ✓' : api.errorText(r));
  };

  const remove = () => {
    if (!client) return;
    Alert.alert('Supprimer ce client ?', 'Sa carte cessera de fonctionner. Il reste 30 jours dans la corbeille.', [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Supprimer',
        style: 'destructive',
        onPress: async () => {
          const r = await api.deleteClient(client.id);
          if (r.ok) navigation.goBack();
          else Alert.alert('Erreur', api.errorText(r));
        },
      },
    ]);
  };

  const showCard = () => {
    if (!client) return;
    navigation.navigate('QrShare', {
      title: `Carte de ${client.name}`,
      sub: 'Le client scanne pour ouvrir SA carte sur son téléphone (utile s’il l’a perdue, ou pour l’imprimer sur une carte physique).',
      url: `${api.BASE_URL}/carte.php?c=${client.card}`,
      caption: `fidelo.site/carte.php?c=${client.card}`,
      printUrl: `${api.BASE_URL}/carteimp.php?c=${client.card}`,
      printLabel: 'Imprimer sa carte',
      shareText: 'Votre carte de fidélité :',
    });
  };

  const more = () =>
    Alert.alert(client?.name ?? 'Client', undefined, [
      { text: 'Sa carte (QR)', onPress: showCard },
      { text: 'Modifier la fiche', onPress: () => setEditing(true) },
      { text: 'Supprimer le client', style: 'destructive', onPress: remove },
      { text: 'Annuler', style: 'cancel' },
    ]);

  /* ---------- Formulaire (création / modification) ---------- */
  if (editing) {
    return (
      <Screen
        scroll
        dock={
          <>
            <Button title={isCreate ? 'Ajouter le client' : 'Enregistrer'} onPress={save} loading={saving} />
            {!isCreate && <Button title="Annuler" variant="ghost" onPress={() => setEditing(false)} />}
          </>
        }
      >
        <NavBar left={isCreate ? 'close' : 'back'} onLeft={isCreate ? undefined : () => setEditing(false)} />
        <Title>{isCreate ? 'Nouveau client' : 'Modifier'}</Title>
        {isCreate && <Sub>Sa carte de fidélité est créée tout de suite.</Sub>}
        <Field label="Nom" value={name} onChangeText={setName} placeholder="Prénom Nom" autoFocus={isCreate} />
        <Field label="Téléphone (facultatif)" value={tel} onChangeText={setTel} keyboardType="phone-pad" placeholder="06 12 34 56 78" />
        <Field label="Anniversaire (facultatif)" value={bday} onChangeText={setBday} keyboardType="numbers-and-punctuation" placeholder="JJ/MM" hint="Jour et mois seulement — jamais l’année." />
        <Message text={err} />
      </Screen>
    );
  }

  if (loading || !client) {
    return (
      <Screen>
        <NavBar />
        {loadErr ? <Sub style={{ textAlign: 'center', marginTop: spacing(10) }}>{loadErr}</Sub> : <ActivityIndicator color={colors.accent} style={{ marginTop: spacing(16) }} />}
      </Screen>
    );
  }

  const rewards = [...(shop?.rewards ?? [])].sort((a, b) => a.pts - b.pts);
  const target = client.next?.pts ?? (shop?.goal as number | undefined) ?? 10;
  const hasTel = !!client.tel && client.tel !== '—';

  return (
    <Screen scroll>
      <NavBar right={<RoundButton icon="ellipsis-horizontal" label="Plus d’options" onPress={more} />} />
      <View style={{ flexDirection: 'row', gap: spacing(4), alignItems: 'center', paddingHorizontal: spacing(6), paddingTop: spacing(3) }}>
        <Avatar name={client.name} size={64} accent />
        <View style={{ flex: 1 }}>
          <Text style={{ fontFamily: fonts.bold, fontSize: 32, lineHeight: 34, letterSpacing: -1.2, color: colors.text }} numberOfLines={2}>
            {client.name}
          </Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 15.5, color: colors.muted, marginTop: 4 }}>
            {client.visits} visite{client.visits > 1 ? 's' : ''}
          </Text>
        </View>
      </View>

      <Label>Points</Label>
      <View style={{ flexDirection: 'row', alignItems: 'baseline', gap: spacing(2.5), paddingHorizontal: spacing(6) }}>
        <BigNumber value={client.points} size={120} style={{ marginLeft: -4 }} />
        <Text style={{ fontFamily: fonts.semibold, fontSize: 28, color: colors.muted }}>/ {target}</Text>
      </View>
      <View style={{ paddingHorizontal: spacing(6), marginTop: spacing(3) }}>
        <Progress value={client.points} target={target} />
        <Text style={{ fontFamily: fonts.regular, fontSize: 14.5, color: colors.muted, marginTop: spacing(2.5) }}>
          {client.claim ? `Récompense disponible : ${client.claim.t}` : client.next ? `Encore ${Math.max(0, client.next.pts - client.points)} pt(s) pour « ${client.next.t} »` : ' '}
        </Text>
      </View>

      <View style={{ flexDirection: 'row', gap: spacing(2.5), paddingHorizontal: spacing(6), marginTop: spacing(6) }}>
        <Button title="1 point" icon="add" size="md" style={{ flex: 1.25 }} onPress={() => adjust(1)} disabled={busy} />
        <Button title="1" icon="remove" size="md" variant="secondary" style={{ flex: 0.8 }} onPress={() => adjust(-1)} disabled={busy || client.points <= 0} />
        <Button title="Relancer" icon="chatbubble-outline" size="md" variant="secondary" style={{ flex: 1.2 }} onPress={relance} />
      </View>
      <Message text={note} ok={!!note && note.endsWith('✓')} />

      {rewards.length > 0 && (
        <>
          <Label style={{ marginTop: spacing(8) }}>Récompenses</Label>
          {rewards.map((rw, i) => {
            const can = client.points >= rw.pts;
            return (
              <Row
                key={rw.pts}
                icon="gift-outline"
                title={rw.t}
                sub={can ? 'Disponible' : `${rw.pts - client.points} pt(s) manquant(s)`}
                last={i === rewards.length - 1}
                onPress={can ? () => redeem(rw) : undefined}
                right={can ? <Pill text="Offrir" /> : <Pill text={`${rw.pts} pts`} tone="dark" />}
              />
            );
          })}
        </>
      )}

      <Label style={{ marginTop: spacing(8) }}>Informations</Label>
      <Row
        icon="call-outline"
        title="Téléphone"
        sub={hasTel ? client.tel : 'Non renseigné'}
        onPress={hasTel ? () => Linking.openURL(`tel:${client.tel.replace(/\s/g, '')}`) : () => setEditing(true)}
      />
      <Row icon="calendar-outline" title="Dernière visite" sub={new Date(client.last * 1000).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })} />
      <Row icon="gift-outline" title="Anniversaire" sub={bdayLabel(client.bday)} onPress={() => setEditing(true)} />
      <Row icon="qr-code-outline" title="Sa carte" sub="QR à scanner, lien ou impression" last onPress={showCard} />
    </Screen>
  );
}
