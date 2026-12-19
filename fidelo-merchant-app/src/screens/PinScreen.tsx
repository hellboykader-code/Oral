import * as LocalAuthentication from 'expo-local-authentication';
import React, { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../context/AuthContext';
import { Button, Heading, Screen } from '../components/ui';
import { Logo } from '../components/Logo';
import { colors, fonts, radius, shadow, spacing } from '../theme/theme';
import { cachePinForBiometrics, getCachedPin } from '../storage/secure';

const ERROR_LABELS: Record<string, string> = {
  bad: 'Code incorrect.',
  locked: 'Trop d\'essais — réessayez dans quelques minutes.',
  nodevice: 'Session expirée sur cet appareil — reconnectez-vous avec votre mot de passe.',
  network: 'Connexion impossible. Vérifiez votre réseau.',
};

export default function PinScreen() {
  const { doPin, switchToPassword, shop } = useAuth();
  const [digits, setDigits] = useState('');
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [bioAvailable, setBioAvailable] = useState(false);
  const [askToSaveBio, setAskToSaveBio] = useState(false);

  useEffect(() => {
    (async () => {
      const hw = await LocalAuthentication.hasHardwareAsync();
      const enrolled = hw ? await LocalAuthentication.isEnrolledAsync() : false;
      const cached = await getCachedPin();
      setBioAvailable(hw && enrolled && !!cached);
    })();
  }, []);

  const submitPin = useCallback(
    async (pin: string) => {
      setLoading(true);
      setErr(null);
      const r = await doPin(pin);
      setLoading(false);
      if (!r.ok) {
        setErr(ERROR_LABELS[r.error ?? ''] ?? 'Erreur.');
        setDigits('');
        return;
      }
      const cached = await getCachedPin();
      if (!cached) setAskToSaveBio(true);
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
      if (pin) await submitPin(pin);
    }
  }, [submitPin]);

  useEffect(() => {
    if (!bioAvailable) return;
    void (async () => {
      await unlockWithBiometrics();
    })();
    // on ne relance pas à chaque frappe : seulement à l'arrivée sur l'écran
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [bioAvailable]);

  const press = (d: string) => {
    if (digits.length >= 4) return;
    const next = digits + d;
    setDigits(next);
    if (next.length === 4) submitPin(next);
  };
  const backspace = () => setDigits((d) => d.slice(0, -1));

  const saveBiometrics = async (yes: boolean) => {
    setAskToSaveBio(false);
    if (yes) await cachePinForBiometrics(digits || '');
  };

  if (askToSaveBio) {
    return (
      <Screen style={{ justifyContent: 'center' }}>
        <Heading size="md" style={{ marginBottom: 10 }}>
          Activer le déverrouillage par empreinte ?
        </Heading>
        <Text style={{ fontFamily: fonts.text, fontSize: 14, color: colors.muted, marginBottom: 24, lineHeight: 20 }}>
          La prochaine fois, Face/Touch ID suffira — plus besoin de retaper le code sur cet appareil.
        </Text>
        <Button title="Activer" onPress={() => saveBiometrics(true)} />
        <View style={{ height: 10 }} />
        <Button title="Non merci" variant="secondary" onPress={() => saveBiometrics(false)} />
      </Screen>
    );
  }

  return (
    <Screen style={{ justifyContent: 'center', alignItems: 'center' }}>
      <Logo size={44} />
      <Text style={{ fontFamily: fonts.serif, fontSize: 19, color: colors.ink, marginTop: spacing(3) }}>
        {shop?.name ?? 'Fidelo'}
      </Text>
      <Text style={{ fontFamily: fonts.textMedium, fontSize: 13, color: colors.muted, marginTop: 4, marginBottom: 28 }}>
        Entrez votre code à 4 chiffres
      </Text>

      <View style={styles.dotsRow}>
        {[0, 1, 2, 3].map((i) => (
          <View key={i} style={[styles.dot, i < digits.length && styles.dotFilled]} />
        ))}
      </View>

      {err ? (
        <Text style={{ fontFamily: fonts.textSemiBold, color: colors.danger, fontSize: 13, marginTop: 16 }}>
          {err}
        </Text>
      ) : (
        <View style={{ height: 29 }} />
      )}

      <View style={styles.pad}>
        {['1', '2', '3', '4', '5', '6', '7', '8', '9'].map((d) => (
          <Pressable key={d} style={({ pressed }) => [styles.key, shadow.sm, pressed && styles.keyPressed]} onPress={() => press(d)} disabled={loading}>
            <Text style={styles.keyText}>{d}</Text>
          </Pressable>
        ))}
        {bioAvailable ? (
          <Pressable style={({ pressed }) => [styles.key, shadow.sm, pressed && styles.keyPressed]} onPress={unlockWithBiometrics} disabled={loading}>
            <Text style={styles.keyIcon}>🫆</Text>
          </Pressable>
        ) : (
          <View style={styles.key} />
        )}
        <Pressable style={({ pressed }) => [styles.key, shadow.sm, pressed && styles.keyPressed]} onPress={() => press('0')} disabled={loading}>
          <Text style={styles.keyText}>0</Text>
        </Pressable>
        <Pressable style={({ pressed }) => [styles.key, shadow.sm, pressed && styles.keyPressed]} onPress={backspace} disabled={loading}>
          <Text style={styles.keyIcon}>⌫</Text>
        </Pressable>
      </View>

      <Pressable onPress={switchToPassword} style={{ marginTop: 28 }}>
        <Text style={{ fontFamily: fonts.textBold, color: colors.terracotta, fontSize: 13.5 }}>
          Se connecter avec le mot de passe
        </Text>
      </Pressable>
    </Screen>
  );
}

const styles = StyleSheet.create({
  dotsRow: { flexDirection: 'row', gap: 14 },
  dot: {
    width: 14,
    height: 14,
    borderRadius: 7,
    borderWidth: 1.5,
    borderColor: colors.lineStrong,
    backgroundColor: colors.white,
  },
  dotFilled: { backgroundColor: colors.terracotta, borderColor: colors.terracotta },
  pad: {
    marginTop: spacing(8),
    width: 264,
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'center',
    gap: 16,
  },
  key: {
    width: 72,
    height: 72,
    borderRadius: radius.pill,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.card,
  },
  keyPressed: { backgroundColor: colors.bgSoft, transform: [{ scale: 0.96 }] },
  keyText: { fontFamily: fonts.textSemiBold, fontSize: 24, color: colors.ink },
  keyIcon: { fontSize: 22 },
});
