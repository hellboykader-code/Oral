import { useFocusEffect } from '@react-navigation/native';
import { CameraView, useCameraPermissions, BarcodeScanningResult } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import React, { useCallback, useRef, useState } from 'react';
import { Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import * as api from '../api/client';
import { Button, Field, Screen } from '../components/ui';
import { colors, radius, spacing } from '../theme/theme';

/* Même contrat que le scanner web (index.php) : le QR de la carte client
   encode littéralement "FIDELO:<jeton>" — on vérifie le préfixe puis on
   envoie le jeton nu à add_point (card). Pas de client_get intermédiaire :
   le serveur retrouve le client lui-même. */
const PREFIX = /^FIDELO:/i;

type Outcome =
  | { kind: 'success'; client: api.Client; unlocked: api.Reward | null }
  | { kind: 'recent'; card: string; seconds: number }
  | { kind: 'blank'; card: string }
  | { kind: 'notfound' }
  | { kind: 'error'; message: string };

export default function ScanScreen() {
  const [permission, requestPermission] = useCameraPermissions();
  const [active, setActive] = useState(true);
  const [outcome, setOutcome] = useState<Outcome | null>(null);
  const [busy, setBusy] = useState(false);
  const [manualCode, setManualCode] = useState('');
  const [manualOpen, setManualOpen] = useState(false);
  const lockRef = useRef(false);

  useFocusEffect(
    useCallback(() => {
      setActive(true);
      return () => setActive(false);
    }, [])
  );

  const runAddPoint = useCallback(async (card: string, force = false) => {
    setBusy(true);
    const r = await api.addPoint({ card, force });
    setBusy(false);
    if (r.ok && r.client) {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      setOutcome({ kind: 'success', client: r.client, unlocked: r.unlocked ?? null });
    } else if (r.error === 'recent') {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning);
      setOutcome({ kind: 'recent', card, seconds: (r.seconds as number) ?? 0 });
    } else if (r.error === 'blank') {
      setOutcome({ kind: 'blank', card });
    } else if (r.error === 'notfound') {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
      setOutcome({ kind: 'notfound' });
    } else {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
      setOutcome({ kind: 'error', message: r.message ?? 'Erreur — réessayez.' });
    }
  }, []);

  const onBarcodeScanned = useCallback(
    (result: BarcodeScanningResult) => {
      if (lockRef.current || outcome) return;
      const data = result.data?.trim() ?? '';
      if (!PREFIX.test(data)) return; // pas une carte Fidelo : on ignore, on continue à scanner
      lockRef.current = true;
      const card = data.replace(PREFIX, '');
      runAddPoint(card);
    },
    [outcome, runAddPoint]
  );

  const reset = () => {
    lockRef.current = false;
    setOutcome(null);
  };

  const submitManual = () => {
    let v = manualCode.trim();
    if (PREFIX.test(v)) v = v.replace(PREFIX, '');
    if (!v) return;
    setManualOpen(false);
    setManualCode('');
    lockRef.current = true;
    runAddPoint(v);
  };

  if (!permission) return <Screen />;
  if (!permission.granted) {
    return (
      <Screen style={{ justifyContent: 'center', alignItems: 'center' }}>
        <Text style={{ fontSize: 15, color: colors.ink, textAlign: 'center', marginBottom: 16 }}>
          L’accès à la caméra est nécessaire pour scanner les cartes clients.
        </Text>
        <Button title="Autoriser la caméra" onPress={requestPermission} />
      </Screen>
    );
  }

  return (
    <View style={{ flex: 1, backgroundColor: '#000' }}>
      {active && (
        <CameraView
          style={StyleSheet.absoluteFill}
          facing="back"
          barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
          onBarcodeScanned={onBarcodeScanned}
        />
      )}
      <View style={styles.frameBox}>
        <View style={styles.frame} />
        <Text style={styles.hint}>Centrez le QR du client dans le cadre</Text>
      </View>

      <Pressable style={styles.manualBtn} onPress={() => setManualOpen(true)}>
        <Text style={styles.manualBtnText}>⌨️ Saisir le code manuellement</Text>
      </Pressable>

      <Modal visible={manualOpen} transparent animationType="fade">
        <View style={styles.modalWrap}>
          <View style={styles.modalCard}>
            <Text style={{ fontSize: 16, fontWeight: '700', color: colors.ink, marginBottom: 4 }}>
              Code manuel
            </Text>
            <Text style={{ fontSize: 12.5, color: colors.muted, marginBottom: 14 }}>
              Le code figure sous le QR de la carte du client (FIDELO:…).
            </Text>
            <Field
              placeholder="FIDELO:XXXXXXXX"
              value={manualCode}
              onChangeText={setManualCode}
              autoCapitalize="characters"
            />
            <Button title="Valider" onPress={submitManual} />
            <View style={{ height: 8 }} />
            <Button title="Annuler" variant="secondary" onPress={() => setManualOpen(false)} />
          </View>
        </View>
      </Modal>

      <Modal visible={!!outcome} transparent animationType="slide">
        <View style={styles.modalWrap}>
          <View style={styles.modalCard}>
            {outcome?.kind === 'success' && (
              <>
                <Text style={styles.resultEmoji}>✅</Text>
                <Text style={styles.resultName}>{outcome.client.name}</Text>
                <Text style={styles.resultSub}>{outcome.client.points} points</Text>
                {outcome.unlocked && (
                  <View style={styles.rewardBanner}>
                    <Text style={{ color: colors.white, fontWeight: '700' }}>
                      🎁 Récompense débloquée : {outcome.unlocked.t}
                    </Text>
                  </View>
                )}
                <Button title="Scanner suivant" onPress={reset} />
              </>
            )}
            {outcome?.kind === 'recent' && (
              <>
                <Text style={styles.resultEmoji}>⏱️</Text>
                <Text style={styles.resultName}>Déjà scanné à l’instant</Text>
                <Text style={styles.resultSub}>il y a {outcome.seconds}s — ajouter quand même ?</Text>
                <Button title="Ajouter le point quand même" loading={busy} onPress={() => runAddPoint(outcome.card, true)} />
                <View style={{ height: 8 }} />
                <Button title="Annuler" variant="secondary" onPress={reset} />
              </>
            )}
            {outcome?.kind === 'blank' && <BlankCardForm card={outcome.card} onDone={reset} onCancel={reset} />}
            {outcome?.kind === 'notfound' && (
              <>
                <Text style={styles.resultEmoji}>❓</Text>
                <Text style={styles.resultName}>Carte inconnue</Text>
                <Text style={styles.resultSub}>Ce QR ne correspond à aucun client de ce commerce.</Text>
                <Button title="Réessayer" onPress={reset} />
              </>
            )}
            {outcome?.kind === 'error' && (
              <>
                <Text style={styles.resultEmoji}>⚠️</Text>
                <Text style={styles.resultName}>{outcome.message}</Text>
                <Button title="Réessayer" onPress={reset} />
              </>
            )}
          </View>
        </View>
      </Modal>
    </View>
  );
}

/* Carte vierge jamais remise à un client : on demande son nom pour
   l'activer (compte comme son premier point, api.php blank_activate). */
function BlankCardForm({ card, onDone, onCancel }: { card: string; onDone: () => void; onCancel: () => void }) {
  const [name, setName] = useState('');
  const [tel, setTel] = useState('');
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const submit = async () => {
    if (!name.trim()) {
      setErr('Le nom est obligatoire.');
      return;
    }
    setLoading(true);
    const r = await api.activateBlankCard(card, name.trim(), tel.trim());
    setLoading(false);
    if (r.ok) {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
      onDone();
    } else {
      setErr(r.message ?? 'Erreur — réessayez.');
    }
  };

  return (
    <>
      <Text style={styles.resultEmoji}>🎫</Text>
      <Text style={styles.resultName}>Nouvelle carte vierge</Text>
      <Text style={styles.resultSub}>Cette carte n’a pas encore été remise — à qui appartient-elle ?</Text>
      <Field
        label="Nom du client"
        value={name}
        onChangeText={setName}
        placeholder="Prénom Nom"
        style={{ alignSelf: 'stretch' }}
      />
      <Field
        label="Téléphone (optionnel)"
        value={tel}
        onChangeText={setTel}
        keyboardType="phone-pad"
        style={{ alignSelf: 'stretch' }}
      />
      {err && <Text style={{ color: colors.danger, fontSize: 13, marginBottom: 8 }}>{err}</Text>}
      <Button title="Activer la carte" onPress={submit} loading={loading} />
      <View style={{ height: 8 }} />
      <Button title="Annuler" variant="secondary" onPress={onCancel} />
    </>
  );
}

const styles = StyleSheet.create({
  frameBox: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  frame: { width: 240, height: 240, borderWidth: 3, borderColor: colors.peach, borderRadius: radius.md },
  hint: { color: '#fff', marginTop: spacing(4), fontSize: 13.5, fontWeight: '600' },
  manualBtn: {
    position: 'absolute',
    bottom: 40,
    alignSelf: 'center',
    backgroundColor: 'rgba(0,0,0,0.55)',
    paddingVertical: 12,
    paddingHorizontal: 20,
    borderRadius: radius.pill,
  },
  manualBtnText: { color: '#fff', fontWeight: '600', fontSize: 13.5 },
  modalWrap: { flex: 1, backgroundColor: 'rgba(0,0,0,0.5)', justifyContent: 'flex-end' },
  modalCard: {
    backgroundColor: colors.bg,
    borderTopLeftRadius: radius.lg,
    borderTopRightRadius: radius.lg,
    padding: spacing(6),
  },
  resultEmoji: { fontSize: 44, marginBottom: 8, textAlign: 'center' },
  resultName: { fontSize: 19, fontWeight: '700', color: colors.ink, textAlign: 'center' },
  resultSub: { fontSize: 13.5, color: colors.muted, marginTop: 4, marginBottom: 20, textAlign: 'center' },
  rewardBanner: {
    backgroundColor: colors.green,
    borderRadius: radius.sm,
    paddingVertical: 10,
    paddingHorizontal: 14,
    marginBottom: 18,
    alignSelf: 'stretch',
    alignItems: 'center',
  },
});
