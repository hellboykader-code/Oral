import { useNavigation, useRoute, RouteProp } from '@react-navigation/native';
import React, { useCallback, useEffect, useState } from 'react';
import { Alert, Pressable, ScrollView, Text, View } from 'react-native';
import * as api from '../api/client';
import { useAuth } from '../context/AuthContext';
import { Button, Card, Field, Pill, Screen } from '../components/ui';
import { colors, spacing } from '../theme/theme';
import type { RootStackParamList } from '../navigation/types';

type Route = RouteProp<RootStackParamList, 'ClientDetail'>;

export default function ClientDetailScreen() {
  const route = useRoute<Route>();
  const navigation = useNavigation();
  const { shop } = useAuth();
  const isCreate = route.params.mode === 'create';

  const [client, setClient] = useState<api.Client | null>(null);
  const [loading, setLoading] = useState(!isCreate);
  const [editing, setEditing] = useState(isCreate);
  const [name, setName] = useState('');
  const [tel, setTel] = useState('');
  const [saving, setSaving] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (isCreate) return;
    setLoading(true);
    const r = await api.getClient(route.params.cid);
    setLoading(false);
    if (r.ok) {
      setClient(r.client);
      setName(r.client.name);
      setTel(r.client.tel === '—' ? '' : r.client.tel);
    }
  }, [isCreate, route.params]);

  useEffect(() => {
    void (async () => {
      await load();
    })();
  }, [load]);

  const save = async () => {
    if (!name.trim()) {
      setErr('Le nom est obligatoire.');
      return;
    }
    setSaving(true);
    setErr(null);
    const r = isCreate
      ? await api.addClient(name.trim(), tel.trim())
      : await api.editClient((client as api.Client).id, name.trim(), tel.trim());
    setSaving(false);
    if (r.ok) {
      setClient(r.client);
      setEditing(false);
      if (isCreate) navigation.goBack();
    } else {
      setErr(r.message ?? 'Erreur — réessayez.');
    }
  };

  const remove = () => {
    if (!client) return;
    Alert.alert('Supprimer ce client ?', 'Sa carte cessera de fonctionner. Un historique de 30 jours est conservé.', [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Supprimer',
        style: 'destructive',
        onPress: async () => {
          const r = await api.deleteClient(client.id);
          if (r.ok) navigation.goBack();
        },
      },
    ]);
  };

  const adjust = async (delta: number) => {
    if (!client) return;
    const r = await api.adjustPoints(client.id, delta);
    if (r.ok) setClient(r.client);
  };

  const redeem = (rw: number) => {
    if (!client) return;
    Alert.alert('Confirmer la récompense ?', `${rw} points seront déduits.`, [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Confirmer',
        onPress: async () => {
          const r = await api.redeemReward(client.id, rw);
          if (r.ok) setClient(r.client);
          else Alert.alert('Erreur', r.message ?? r.error ?? 'Impossible de valider.');
        },
      },
    ]);
  };

  const [relanceSent, setRelanceSent] = useState(false);
  const sendRelance = async () => {
    if (!client) return;
    const r = await api.relance(client.id);
    if (r.ok) {
      setRelanceSent(true);
      setTimeout(() => setRelanceSent(false), 2500);
    }
  };

  if (loading) return <Screen />;

  if (editing) {
    return (
      <Screen>
        <Text style={{ fontSize: 20, fontWeight: '700', color: colors.ink, marginBottom: spacing(4) }}>
          {isCreate ? 'Nouveau client' : 'Modifier la fiche'}
        </Text>
        <Field label="Nom" value={name} onChangeText={setName} placeholder="Prénom Nom" />
        <Field label="Téléphone (optionnel)" value={tel} onChangeText={setTel} keyboardType="phone-pad" />
        {err && <Text style={{ color: colors.danger, fontSize: 13, marginBottom: 10 }}>{err}</Text>}
        <Button title="Enregistrer" onPress={save} loading={saving} />
        <View style={{ height: 8 }} />
        <Button
          title="Annuler"
          variant="secondary"
          onPress={() => (isCreate ? navigation.goBack() : setEditing(false))}
        />
      </Screen>
    );
  }

  if (!client) return <Screen />;

  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing(5) }}>
      <Text style={{ fontSize: 24, fontWeight: '700', color: colors.ink }}>{client.name}</Text>
      <Text style={{ fontSize: 13.5, color: colors.muted, marginTop: 2, marginBottom: spacing(5) }}>
        {client.tel && client.tel !== '—' ? client.tel : 'Pas de téléphone'}
      </Text>

      <View style={{ flexDirection: 'row', gap: spacing(3), marginBottom: spacing(5) }}>
        <Card style={{ flex: 1, alignItems: 'center' }}>
          <Text style={{ fontSize: 26, fontWeight: '700', color: colors.terracotta }}>{client.points}</Text>
          <Text style={{ fontSize: 11, color: colors.muted, fontWeight: '700' }}>POINTS</Text>
        </Card>
        <Card style={{ flex: 1, alignItems: 'center' }}>
          <Text style={{ fontSize: 26, fontWeight: '700', color: colors.ink }}>{client.visits}</Text>
          <Text style={{ fontSize: 11, color: colors.muted, fontWeight: '700' }}>VISITES</Text>
        </Card>
      </View>

      <View style={{ flexDirection: 'row', gap: spacing(3), marginBottom: spacing(5) }}>
        <Pressable onPress={() => adjust(-1)} style={{ flex: 1 }}>
          <Card style={{ alignItems: 'center' }}>
            <Text style={{ fontWeight: '700', color: colors.ink }}>− 1 point</Text>
          </Card>
        </Pressable>
        <Pressable onPress={() => adjust(1)} style={{ flex: 1 }}>
          <Card style={{ alignItems: 'center' }}>
            <Text style={{ fontWeight: '700', color: colors.ink }}>+ 1 point</Text>
          </Card>
        </Pressable>
      </View>

      {shop && shop.rewards.length > 0 && (
        <>
          <Text style={{ fontSize: 15, fontWeight: '700', color: colors.ink, marginBottom: spacing(2.5) }}>
            Récompenses
          </Text>
          {shop.rewards.map((r) => {
            const can = client.points >= r.pts;
            return (
              <Card key={r.pts} style={{ marginBottom: spacing(2.5), flexDirection: 'row', alignItems: 'center' }}>
                <View style={{ flex: 1 }}>
                  <Text style={{ fontWeight: '700', color: colors.ink }}>{r.t}</Text>
                  <Text style={{ fontSize: 12, color: colors.muted }}>{r.pts} points</Text>
                </View>
                <Pill text={can ? 'Disponible' : 'Verrouillée'} tone={can ? 'green' : 'ink'} />
                {can && (
                  <Pressable onPress={() => redeem(r.pts)} style={{ marginLeft: spacing(3) }}>
                    <Text style={{ color: colors.terracotta, fontWeight: '700' }}>Remettre</Text>
                  </Pressable>
                )}
              </Card>
            );
          })}
        </>
      )}

      <View style={{ marginTop: spacing(4) }}>
        <Button
          title={relanceSent ? '✓ Relance envoyée' : '🔔 Relancer ce client'}
          variant="secondary"
          onPress={sendRelance}
        />
        <View style={{ height: 8 }} />
        <Button title="✏️ Modifier la fiche" variant="secondary" onPress={() => setEditing(true)} />
        <View style={{ height: 8 }} />
        <Button title="🗑️ Supprimer le client" variant="danger" onPress={remove} />
      </View>
    </ScrollView>
  );
}
