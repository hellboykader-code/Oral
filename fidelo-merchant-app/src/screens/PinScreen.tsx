import * as Haptics from 'expo-haptics';
import React, { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../context/AuthContext';
import { Icon, Screen } from '../components/ui';
import { Logo } from '../components/Logo';
import { colors, fonts, spacing } from '../theme/theme';
import { Bio, bioDuTelephone, getCachedPin, reconnaitre } from '../storage/secure';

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
  const [bio, setBio] = useState<Bio | null>(null);

  const submitPin = useCallback(
    async (pin: string, parBio = false) => {
      setLoading(true);
      setErr(null);
      const r = await doPin(pin, parBio);
      setLoading(false);
      if (r.ok) return; // l'écran est déjà remplacé par l'espace commerçant
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
      setErr(parBio && r.error === 'bad' ? 'Votre code a changé : tapez le nouveau.' : ERROR_LABELS[r.error ?? ''] ?? 'Erreur.');
      setDigits('');
      if (parBio && r.error === 'bad') setBio(null);
    },
    [doPin]
  );

  const ouvrirParBio = useCallback(async () => {
    const garde = await getCachedPin();
    if (garde && (await reconnaitre('Ouvrir votre espace Fidelo'))) await submitPin(garde.pin, true);
  }, [submitPin]);

  // à l'arrivée sur l'écran seulement : proposer tout de suite le visage ou l'empreinte
  useEffect(() => {
    void (async () => {
      const b = (await getCachedPin()) ? await bioDuTelephone() : null;
      setBio(b);
      if (b) await ouvrirParBio();
    })();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const press = (d: string) => {
    if (digits.length >= 4 || loading) return;
    Haptics.selectionAsync();
    const next = digits + d;
    setDigits(next);
    if (next.length === 4) submitPin(next);
  };
  const backspace = () => setDigits((d) => d.slice(0, -1));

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
        {bio ? (
          <Pressable style={({ pressed }) => [styles.key, pressed && styles.keyPressed]} onPress={ouvrirParBio} accessibilityLabel={`Ouvrir avec ${bio.nom}`}>
            <Icon name={bio.icone} size={34} color={colors.accent} />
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
