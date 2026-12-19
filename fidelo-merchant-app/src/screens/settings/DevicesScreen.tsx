import React, { useCallback, useState } from 'react';
import { useFocusEffect } from '@react-navigation/native';
import { Alert, FlatList, Text, View } from 'react-native';
import * as api from '../../api/client';
import { Button, Card, Pill, Screen } from '../../components/ui';
import { colors, spacing } from '../../theme/theme';

function fmtDate(ts: number) {
  const d = new Date(ts * 1000);
  return d.toLocaleDateString('fr-FR') + ' à ' + d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
}

export default function DevicesScreen() {
  const [devices, setDevices] = useState<api.DeviceItem[]>([]);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    setLoading(true);
    const r = await api.listDevices();
    setLoading(false);
    if (r.ok) setDevices(r.devices);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load])
  );

  const revoke = (k: string, label: string) => {
    Alert.alert(`Révoquer "${label}" ?`, 'Il devra se reconnecter avec le mot de passe.', [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Révoquer',
        style: 'destructive',
        onPress: async () => {
          await api.revokeDevice(k);
          load();
        },
      },
    ]);
  };

  const revokeAllOthers = () => {
    Alert.alert('Révoquer tous les autres appareils ?', 'Seul celui-ci restera connecté.', [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Révoquer tout',
        style: 'destructive',
        onPress: async () => {
          await api.revokeDevice('all');
          load();
        },
      },
    ]);
  };

  return (
    <Screen>
      <Text style={{ fontSize: 20, fontWeight: '700', color: colors.ink, marginBottom: spacing(2) }}>
        Appareils connectés
      </Text>
      <Text style={{ fontSize: 13, color: colors.muted, marginBottom: spacing(4) }}>
        Ces appareils peuvent se reconnecter avec le code à 4 chiffres, sans mot de passe.
      </Text>

      <FlatList
        data={devices}
        keyExtractor={(d) => d.k}
        refreshing={loading}
        onRefresh={load}
        ListEmptyComponent={!loading ? <Text style={{ color: colors.faint, textAlign: 'center' }}>Aucun appareil.</Text> : undefined}
        renderItem={({ item }) => (
          <Card style={{ marginBottom: spacing(2.5), flexDirection: 'row', alignItems: 'center' }}>
            <View style={{ flex: 1 }}>
              <Text style={{ fontWeight: '700', color: colors.ink }}>
                {item.me ? 'Cet appareil' : 'Appareil ' + item.k}
                {item.face ? ' · 🫆' : ''}
              </Text>
              <Text style={{ fontSize: 11.5, color: colors.muted, marginTop: 2 }}>
                Dernière activité : {fmtDate(item.at)}
              </Text>
            </View>
            {item.me ? (
              <Pill text="Vous" tone="green" />
            ) : (
              <Text onPress={() => revoke(item.k, 'cet appareil')} style={{ color: colors.danger, fontWeight: '700' }}>
                Révoquer
              </Text>
            )}
          </Card>
        )}
      />

      {devices.length > 1 && (
        <Button title="Révoquer tous les autres" variant="danger" onPress={revokeAllOthers} />
      )}
    </Screen>
  );
}
