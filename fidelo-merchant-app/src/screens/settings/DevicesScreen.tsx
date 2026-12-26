import React, { useCallback, useState } from 'react';
import { useFocusEffect } from '@react-navigation/native';
import { ActivityIndicator, Alert, Pressable, Text } from 'react-native';
import * as api from '../../api/client';
import { Button, Empty, NavBar, Pill, Row, Screen, Sub, Title } from '../../components/ui';
import { colors, fonts, spacing } from '../../theme/theme';

function fmtDate(ts: number) {
  const d = new Date(ts * 1000);
  return d.toLocaleDateString('fr-FR') + ' à ' + d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
}

export default function DevicesScreen() {
  const [devices, setDevices] = useState<api.DeviceItem[] | null>(null);

  const load = useCallback(async () => {
    const r = await api.listDevices();
    setDevices(r.ok ? r.devices : []);
  }, []);

  useFocusEffect(
    useCallback(() => {
      void load();
    }, [load])
  );

  const confirm = (title: string, msg: string, k: string) =>
    Alert.alert(title, msg, [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Révoquer',
        style: 'destructive',
        onPress: async () => {
          await api.revokeDevice(k);
          void load();
        },
      },
    ]);

  const others = (devices ?? []).filter((d) => !d.me).length;

  return (
    <Screen
      scroll
      dock={others > 0 ? <Button title="Déconnecter tous les autres" variant="danger" onPress={() => confirm('Déconnecter les autres appareils ?', 'Seul ce téléphone restera connecté.', 'all')} /> : null}
    >
      <NavBar />
      <Title>Appareils</Title>
      <Sub>Ces appareils peuvent rouvrir votre espace avec le code à 4 chiffres.</Sub>
      {devices === null ? (
        <ActivityIndicator color={colors.accent} style={{ marginTop: spacing(10) }} />
      ) : devices.length === 0 ? (
        <Empty text="Aucun appareil enregistré." />
      ) : (
        devices.map((d, i) => (
          <Row
            key={d.k}
            icon={d.me ? 'phone-portrait' : 'phone-portrait-outline'}
            title={d.me ? 'Ce téléphone' : `Appareil ${d.k}`}
            sub={`Dernière activité : ${fmtDate(d.at)}`}
            last={i === devices.length - 1}
            right={
              d.me ? (
                <Pill text="Vous" />
              ) : (
                <Pressable onPress={() => confirm('Révoquer cet appareil ?', 'Il devra se reconnecter avec le mot de passe.', d.k)} hitSlop={8}>
                  <Text style={{ fontFamily: fonts.semibold, fontSize: 15, color: colors.danger }}>Révoquer</Text>
                </Pressable>
              )
            }
          />
        ))
      )}
    </Screen>
  );
}
