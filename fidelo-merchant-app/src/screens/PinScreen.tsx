import * as Haptics from 'expo-haptics';
import * as LocalAuthentication from 'expo-local-authentication';
import React, { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../context/AuthContext';
import { Button, Icon, Screen, Sub, Title } from '../components/ui';
import { Logo } from '../components/Logo';
import { colors, fonts, spacing } from '../theme/theme';
import { cachePinForBiometrics, getCachedPin } from '../storage/secure';

const ERROR_LABELS: Record<string, string> = {
  bad: 'Code incorrect.',
  locked: 'Trop d’essais — réessayez dans quelques minutes.',
  nodevice: 'Session expirée sur cet appareil — reconnectez-vous avec votre mot de passe.',
  network: 'Connexion impossible. Vérifiez votre réseau.',
};

export default function PinScreen() {
  const { doPin, switchToPassword, shop } = useAuth();
  const [digits, setDigits] = useState('');
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [bioAvailable, setBioAvailable] = useState(false);
  const [askToSaveBio, setAskToSaveBio] = useState<string | null>(null);

  useEffect(() => {
    (async () => {
      const hw = await LocalAuthentication.hasHardwareAsync();
      const enrolled = hw ? await LocalAuthentication.isEnrolledAsync() : false;
      const cached = await getCachedPin();
      setBioAvailable(hw && enrolled && !!cached);
    })();
  }, []);

  const submitPin = useCallback(
    async (pin: string, fromBio = false) => {
      setLoading(true);
      setErr(null);
      const r = await doPin(pin);
      setLoading(false);
      if (!r.ok) {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
        setErr(ERROR_LABELS[r.error ?? ''] ?? 'Erreur.');
        setDigits('');
        return;
      }
      if (fromBio) return;
      const hw = await LocalAuthentication.hasHardwareAsync();
      const enrolled = hw ? await LocalAuthentication.isEnrolledAsync() : false;
      const cached = await getCachedPin();
      if (hw && enrolled && !cached) setAskToSaveBio(pin);
    },
    [doPin]
  );

  const unlockWithBiometrics = useCallback(async () => {
    const result = await LocalAuthentication.authenticateAsync({
      promptMessage: 'Déverrouiller Fidelo',
      cancelLabel: 'Utiliser le code',
    });
    if (result.success) {
      const pin = await getCachedPin();
      if (pin) await submitPin(pin, true);
    }
  }, [submitPin]);

  useEffect(() => {
    if (!bioAvailable) return;
    void (async () => {
      await unlockWithBiometrics();
    })();
    // seulement à l'arrivée sur l'écran, pas à chaque frappe
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [bioAvailable]);

  const press = (d: string) => {
    if (digits.length >= 4 || loading) return;
    Haptics.selectionAsync();
    const next = digits + d;
    setDigits(next);
    if (next.length === 4) submitPin(next);
  };
  const backspace = () => setDigits((d) => d.slice(0, -1));

  if (askToSaveBio) {
    return (
      <Screen
        dock={
          <>
            <Button
              title="Activer"
              icon="finger-print"
              onPress={async () => {
                await cachePinForBiometrics(askToSaveBio);
                setAskToSaveBio(null);
              }}
            />
            <Button title="Plus tard" variant="ghost" onPress={() => setAskToSaveBio(null)} />
          </>
        }
      >
        <View style={{ flex: 1, justifyContent: 'center' }}>
          <View style={{ alignItems: 'center', marginBottom: spacing(8) }}>
            <View style={{ width: 120, height: 120, borderRadius: 60, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center' }}>
              <Icon name="finger-print" size={60} color={colors.accentInk} />
            </View>
          </View>
          <Title style={{ textAlign: 'center' }}>Déverrouillage{'\n'}rapide ?</Title>
          <Sub style={{ textAlign: 'center' }}>La prochaine fois, votre empreinte ou votre visage suffira sur ce téléphone.</Sub>
        </View>
      </Screen>
    );
  }

  const keys = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];

  return (
    <Screen>
      <View style={{ alignItems: 'center', paddingTop: spacing(10) }}>
        <Logo size={60} />
        <Text style={{ fontFamily: fonts.bold, fontSize: 32, letterSpacing: -1.2, color: colors.text, marginTop: spacing(4.5) }} numberOfLines={1}>
          {shop?.name ?? 'Fidelo'}
        </Text>
        <Text style={{ fontFamily: fonts.regular, fontSize: 17, color: colors.muted, marginTop: spacing(1.5) }}>Entrez votre code à 4 chiffres</Text>
      </View>

      <View style={styles.dots}>
        {[0, 1, 2, 3].map((i) => (
          <View key={i} style={[styles.dot, i < digits.length && { backgroundColor: colors.accent }]} />
        ))}
      </View>
      <Text style={styles.err}>{err ?? ' '}</Text>

      <View style={styles.pad}>
        {keys.map((d) => (
          <Pressable key={d} style={({ pressed }) => [styles.key, pressed && styles.keyPressed]} onPress={() => press(d)} accessibilityLabel={d}>
            <Text style={styles.keyText}>{d}</Text>
          </Pressable>
        ))}
        {bioAvailable ? (
          <Pressable style={({ pressed }) => [styles.key, pressed && styles.keyPressed]} onPress={unlockWithBiometrics} accessibilityLabel="Visage ou empreinte">
            <Icon name="finger-print" size={34} color={colors.accent} />
          </Pressable>
        ) : (
          <View style={styles.key} />
        )}
        <Pressable style={({ pressed }) => [styles.key, pressed && styles.keyPressed]} onPress={() => press('0')} accessibilityLabel="0">
          <Text style={styles.keyText}>0</Text>
        </Pressable>
        <Pressable style={({ pressed }) => [styles.key, pressed && styles.keyPressed]} onPress={backspace} accessibilityLabel="Effacer">
          <Icon name="backspace-outline" size={32} color={colors.muted} />
        </Pressable>
      </View>

      <Pressable onPress={switchToPassword} style={{ alignSelf: 'center', marginTop: spacing(3), padding: spacing(2) }}>
        <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: colors.accent }}>Code oublié ? Se reconnecter</Text>
      </Pressable>
    </Screen>
  );
}

const styles = StyleSheet.create({
  dots: { flexDirection: 'row', gap: 18, justifyContent: 'center', marginTop: spacing(8) },
  dot: { width: 20, height: 20, borderRadius: 10, backgroundColor: colors.track },
  err: { fontFamily: fonts.semibold, fontSize: 14.5, color: colors.danger, textAlign: 'center', marginTop: spacing(4), minHeight: 20 },
  pad: { flexDirection: 'row', flexWrap: 'wrap', paddingHorizontal: spacing(7), marginTop: spacing(3) },
  key: { width: '33.333%', height: 80, alignItems: 'center', justifyContent: 'center', borderRadius: 40 },
  keyPressed: { backgroundColor: colors.surface },
  keyText: { fontFamily: fonts.semibold, fontSize: 38, letterSpacing: -1, color: colors.text },
});
