import { useFocusEffect, useNavigation, useRoute, type RouteProp } from '@react-navigation/native';
import { CameraView, useCameraPermissions, type BarcodeScanningResult } from 'expo-camera';
import * as Haptics from 'expo-haptics';
import { StatusBar } from 'expo-status-bar';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { KeyboardAvoidingView, Linking, Modal, Platform, Pressable, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import * as api from '../api/client';
import { enqueueScan } from '../storage/queue';
import { useAuth } from '../context/AuthContext';
import { BigNumber, Button, Field, Icon, Message, NavBar, Progress, RoundButton, Screen, Sub, Title } from '../components/ui';
import type { RootStackNavigation, RootStackParamList } from '../navigation/types';
import { colors, fonts, radius, spacing } from '../theme/theme';

/* Même contrat que le scanner web (index.php) : le QR de la carte client
   encode littéralement "FIDELO:<jeton>" — on vérifie le préfixe puis on
   envoie le jeton nu à add_point (card). */
const PREFIX = /^FIDELO:/i;

type Outcome =
  | { kind: 'success'; client: api.Client; unlocked: api.Reward | null }
  | { kind: 'reward'; client: api.Client; reward: api.Reward }
  | { kind: 'recent'; card: string; seconds: number }
  | { kind: 'blank'; card: string }
  | { kind: 'notfound' }
  | { kind: 'error'; message: string };

function Corner({ style }: { style: object }) {
  return <View style={[{ position: 'absolute', width: 56, height: 56, borderColor: colors.accent, borderRadius: 26 }, style]} />;
}

export default function ScanScreen() {
  const navigation = useNavigation<RootStackNavigation>();
  const route = useRoute<RouteProp<RootStackParamList, 'Scan'>>();
  const insets = useSafeAreaInsets();
  const { shop } = useAuth();
  const shopId = shop?.id ?? '';
  const [permission, requestPermission] = useCameraPermissions();
  const [active, setActive] = useState(true);
  const [torch, setTorch] = useState(false);
  const [outcome, setOutcome] = useState<Outcome | null>(null);
  const [busy, setBusy] = useState(false);
  const [manualOpen, setManualOpen] = useState(!!route.params?.manual);
  const [manualCode, setManualCode] = useState('');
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
    } else if (r.error === 'network' && !force) {
      enqueueScan(card, shopId);
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Warning);
      setOutcome({ kind: 'error', message: 'Hors ligne — le point est mémorisé et sera crédité automatiquement au retour du réseau.' });
    } else {
      Haptics.notificationAsync(Haptics.NotificationFeedbackType.Error);
      setOutcome({ kind: 'error', message: api.errorText(r) });
    }
  }, [shopId]);

  const onBarcodeScanned = useCallback(
    (result: BarcodeScanningResult) => {
      if (lockRef.current || outcome || manualOpen) return;
      const data = result.data?.trim() ?? '';
      if (!PREFIX.test(data)) return; // pas une carte Fidelo : on continue à scanner
      lockRef.current = true;
      runAddPoint(data.replace(PREFIX, ''));
    },
    [outcome, manualOpen, runAddPoint]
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

  useEffect(() => {
    if (!outcome) lockRef.current = false;
  }, [outcome]);

  /* ---------- Autorisation caméra ---------- */
  if (!permission) return <Screen />;
  if (!permission.granted) {
    /* Résultat en plein écran, pas dans <Screen> : il passerait sous les boutons du bas. */
    if (outcome) {
      return (
        <View style={{ flex: 1, backgroundColor: colors.bg }}>
          <OutcomeView outcome={outcome} busy={busy} onReset={reset} onSet={setOutcome} onForce={(c) => runAddPoint(c, true)} />
        </View>
      );
    }
    return (
      <Screen
        dock={
          <>
            {permission.canAskAgain ? (
              <Button title="Autoriser la caméra" icon="camera-outline" onPress={requestPermission} />
            ) : (
              <Button title="Ouvrir les réglages" icon="settings-outline" onPress={() => Linking.openSettings()} />
            )}
            <Button title="Saisir le code à la main" variant="secondary" icon="keypad-outline" onPress={() => setManualOpen(true)} />
          </>
        }
      >
        <NavBar left="close" />
        <View style={{ flex: 1, justifyContent: 'center' }}>
          <View style={{ alignItems: 'center', marginBottom: spacing(8) }}>
            <View style={{ width: 120, height: 120, borderRadius: 60, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' }}>
              <Icon name="camera-outline" size={54} color={colors.accent} />
            </View>
          </View>
          <Title size="title" style={{ textAlign: 'center' }}>
            Accès à la caméra
          </Title>
          <Sub style={{ textAlign: 'center' }}>Fidelo utilise la caméra uniquement pour lire le QR code de la carte de vos clients. Aucune image n’est enregistrée.</Sub>
        </View>
        <ManualSheet open={manualOpen} value={manualCode} onChange={setManualCode} onSubmit={submitManual} onClose={() => setManualOpen(false)} />
      </Screen>
    );
  }

  /* ---------- Scanner ---------- */
  return (
    <View style={{ flex: 1, backgroundColor: '#0c0c0c' }}>
      <StatusBar style="light" />
      {active && (
        <CameraView
          style={StyleSheet.absoluteFill}
          facing="back"
          enableTorch={torch}
          barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
          onBarcodeScanned={onBarcodeScanned}
        />
      )}
      <View style={{ paddingTop: insets.top }}>
        <View style={styles.nav}>
          <RoundButton icon="close" label="Fermer" onPress={() => navigation.goBack()} />
          <RoundButton icon={torch ? 'flash' : 'flash-outline'} label="Lampe" variant={torch ? 'accent' : 'dark'} onPress={() => setTorch((t) => !t)} />
        </View>
      </View>

      <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center' }}>
        <View style={{ width: 270, height: 270 }}>
          <Corner style={{ left: 0, top: 0, borderLeftWidth: 7, borderTopWidth: 7 }} />
          <Corner style={{ right: 0, top: 0, borderRightWidth: 7, borderTopWidth: 7 }} />
          <Corner style={{ left: 0, bottom: 0, borderLeftWidth: 7, borderBottomWidth: 7 }} />
          <Corner style={{ right: 0, bottom: 0, borderRightWidth: 7, borderBottomWidth: 7 }} />
        </View>
        <Text style={styles.scanTitle}>Scannez la carte du client</Text>
        <Text style={styles.scanSub}>{busy ? 'Ajout du point…' : 'Le point est ajouté dès la lecture.'}</Text>
      </View>

      <View style={{ paddingHorizontal: spacing(6), paddingBottom: Math.max(insets.bottom, spacing(3)) + spacing(3), gap: spacing(2.5) }}>
        <Button title="Saisir le code" variant="white" icon="keypad-outline" onPress={() => setManualOpen(true)} />
        <Text style={{ fontFamily: fonts.regular, fontSize: 14, color: colors.muted, textAlign: 'center' }}>Carte vierge ? Elle s’active au premier scan.</Text>
      </View>

      <ManualSheet open={manualOpen} value={manualCode} onChange={setManualCode} onSubmit={submitManual} onClose={() => setManualOpen(false)} />
      {outcome ? <OutcomeView outcome={outcome} busy={busy} onReset={reset} onSet={setOutcome} onForce={(c) => runAddPoint(c, true)} /> : null}
    </View>
  );
}

/* ---------- Saisie manuelle (feuille du bas) ---------- */
function ManualSheet({ open, value, onChange, onSubmit, onClose }: { open: boolean; value: string; onChange: (v: string) => void; onSubmit: () => void; onClose: () => void }) {
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={open} transparent animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={{ flex: 1, justifyContent: 'flex-end' }}>
        <Pressable style={StyleSheet.absoluteFill} onPress={onClose} />
        <View style={[styles.sheet, { paddingBottom: Math.max(insets.bottom, spacing(3)) + spacing(3) }]}>
          <View style={styles.grip} />
          <Title size="title">Saisir le code</Title>
          <Sub>Le code est imprimé sous le QR de la carte du client.</Sub>
          <Field value={value} onChangeText={onChange} autoCapitalize="characters" autoCorrect={false} placeholder="FIDELO:XXXXXXXX" autoFocus onSubmitEditing={onSubmit} returnKeyType="done" />
          <View style={{ paddingHorizontal: spacing(6), gap: spacing(2.5), marginTop: spacing(5) }}>
            <Button title="Ajouter le point" onPress={onSubmit} disabled={!value.trim()} />
            <Button title="Annuler" variant="ghost" onPress={onClose} />
          </View>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

/* ---------- Résultats ---------- */
function OutcomeView({
  outcome,
  busy,
  onReset,
  onSet,
  onForce,
}: {
  outcome: Outcome;
  busy: boolean;
  onReset: () => void;
  onSet: (o: Outcome | null) => void;
  onForce: (card: string) => void;
}) {
  const navigation = useNavigation<RootStackNavigation>();
  const insets = useSafeAreaInsets();
  const [redeeming, setRedeeming] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  if (outcome.kind === 'success') {
    const c = outcome.client;
    const target = c.next?.pts ?? c.claim?.pts ?? 10;
    return (
      <View style={[StyleSheet.absoluteFill, { backgroundColor: colors.accent, paddingTop: insets.top }]}>
        <StatusBar style="dark" />
        <View style={styles.nav}>
          <RoundButton icon="close" label="Fermer" variant="black" onPress={() => navigation.goBack()} />
        </View>
        <View style={{ flex: 1, alignItems: 'center' }}>
          <View style={{ width: 68, height: 68, borderRadius: 34, backgroundColor: colors.black, alignItems: 'center', justifyContent: 'center', marginTop: spacing(2) }}>
            <Icon name="checkmark" size={36} color={colors.accent} />
          </View>
          <BigNumber value="+1" size={200} color={colors.black} style={{ fontFamily: fonts.extrabold, marginTop: spacing(1) }} />
          <Text style={{ fontFamily: fonts.bold, fontSize: 46, letterSpacing: -1.5, color: colors.black, marginTop: -spacing(2) }}>point</Text>
          <Text style={{ fontFamily: fonts.medium, fontSize: 20, color: 'rgba(0,0,0,0.7)', marginTop: spacing(1.5), paddingHorizontal: spacing(6), textAlign: 'center' }} numberOfLines={2}>
            pour {c.name}
          </Text>
        </View>
        <View style={{ marginHorizontal: spacing(6), backgroundColor: colors.black, borderRadius: radius.lg, padding: spacing(5), marginBottom: spacing(4) }}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: spacing(3) }}>
            <Text style={{ flexShrink: 1, marginRight: spacing(3), fontFamily: fonts.semibold, fontSize: 16, color: colors.accent }} numberOfLines={1}>
              {c.claim ? `Récompense dispo : ${c.claim.t}` : c.next ? `Prochain : ${c.next.t}` : 'Carte fidélité'}
            </Text>
            <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: colors.accent }}>
              {c.points} / {target}
            </Text>
          </View>
          <Progress value={c.points} target={target} dark />
        </View>
        <View style={{ paddingHorizontal: spacing(6), paddingBottom: Math.max(insets.bottom, spacing(3)) + spacing(2), gap: spacing(1) }}>
          {outcome.unlocked ? (
            <Button title="Récompense débloquée !" icon="gift" variant="black" onPress={() => onSet({ kind: 'reward', client: c, reward: outcome.unlocked as api.Reward })} />
          ) : (
            <Button title="Scanner la suivante" variant="black" onPress={onReset} />
          )}
          <Button
            title="Voir la fiche"
            variant="ghost"
            style={{ backgroundColor: 'transparent' }}
            onPress={() => navigation.replace('ClientDetail', { mode: 'view', cid: c.id })}
          />
        </View>
      </View>
    );
  }

  if (outcome.kind === 'reward') {
    const redeem = async () => {
      setRedeeming(true);
      setErr(null);
      const r = await api.redeemReward(outcome.client.id, outcome.reward.pts, outcome.reward.t);
      setRedeeming(false);
      if (r.ok) {
        Haptics.notificationAsync(Haptics.NotificationFeedbackType.Success);
        onReset();
      } else setErr(api.errorText(r, 'Impossible de valider la récompense.'));
    };
    return (
      <View style={[StyleSheet.absoluteFill, { backgroundColor: colors.bg }]}>
        <Screen
          dock={
            <>
              <Button title="Offrir maintenant" onPress={redeem} loading={redeeming} />
              <Button title="Plus tard" variant="ghost" onPress={onReset} />
            </>
          }
        >
          <NavBar left="close" onLeft={onReset} />
          <View style={{ alignItems: 'center', marginTop: spacing(6) }}>
            <View style={{ width: 132, height: 132, borderRadius: 66, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center' }}>
              <Icon name="gift" size={62} color={colors.accentInk} />
            </View>
          </View>
          <Title style={{ textAlign: 'center', fontSize: 50, lineHeight: 52, marginTop: spacing(6) }}>Récompense{'\n'}prête</Title>
          <Sub style={{ textAlign: 'center' }}>{outcome.client.name} a atteint {outcome.reward.pts} points.</Sub>
          <View style={{ marginHorizontal: spacing(6), marginTop: spacing(8), backgroundColor: colors.card, borderRadius: radius.lg, padding: spacing(5) }}>
            <Text style={{ fontFamily: fonts.medium, fontSize: 12.5, letterSpacing: 1.5, color: colors.muted, marginBottom: spacing(3) }}>RÉCOMPENSE</Text>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: spacing(3) }}>
              <Text style={{ flex: 1, fontFamily: fonts.bold, fontSize: 26, letterSpacing: -0.8, color: colors.text }}>{outcome.reward.t}</Text>
              <View style={{ backgroundColor: colors.accent, borderRadius: 20, paddingVertical: 6, paddingHorizontal: 13 }}>
                <Text style={{ fontFamily: fonts.bold, fontSize: 15, color: colors.accentInk }}>{outcome.reward.pts} pts</Text>
              </View>
            </View>
            <View style={{ height: 1, backgroundColor: '#222', marginVertical: spacing(4) }} />
            <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}>
              <Text style={{ fontFamily: fonts.regular, fontSize: 16, color: colors.muted }}>Solde après remise</Text>
              <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: colors.text }}>
                {Math.max(0, outcome.client.points - outcome.reward.pts)} points
              </Text>
            </View>
          </View>
          <Message text={err} />
        </Screen>
      </View>
    );
  }

  /* recent / blank / notfound / error : feuille sombre en bas */
  return (
    <Modal visible transparent animationType="slide" onRequestClose={onReset} statusBarTranslucent>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : 'height'} style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.55)' }}>
        <View style={[styles.sheet, { paddingBottom: Math.max(insets.bottom, spacing(3)) + spacing(3) }]}>
          <View style={styles.grip} />
          {outcome.kind === 'recent' && (
            <>
              <Title size="title">Déjà scannée</Title>
              <Sub>Cette carte a reçu un point il y a {outcome.seconds} s. Ajouter quand même ?</Sub>
              <View style={styles.sheetBtns}>
                <Button title="Ajouter le point" onPress={() => onForce(outcome.card)} loading={busy} />
                <Button title="Annuler" variant="ghost" onPress={onReset} />
              </View>
            </>
          )}
          {outcome.kind === 'blank' && <BlankCardForm card={outcome.card} onDone={onReset} />}
          {outcome.kind === 'notfound' && (
            <>
              <Title size="title">Carte inconnue</Title>
              <Sub>Ce QR ne correspond à aucun client de votre commerce.</Sub>
              <View style={styles.sheetBtns}>
                <Button title="Réessayer" onPress={onReset} />
              </View>
            </>
          )}
          {outcome.kind === 'error' && (
            <>
              <Title size="title">Point non ajouté</Title>
              <Sub>{outcome.message}</Sub>
              <View style={styles.sheetBtns}>
                <Button title="Réessayer" onPress={onReset} />
              </View>
            </>
          )}
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

/* Carte vierge jamais remise : on demande le nom du client pour l'activer
   (compte comme son premier point, api.php blank_activate). */
function BlankCardForm({ card, onDone }: { card: string; onDone: () => void }) {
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
    } else setErr(api.errorText(r));
  };

  return (
    <>
      <Title size="title">Nouvelle carte</Title>
      <Sub>Cette carte vierge n’a pas encore de propriétaire. À qui la remettez-vous ?</Sub>
      <Field label="Nom du client" value={name} onChangeText={setName} placeholder="Prénom Nom" autoFocus />
      <Field label="Téléphone (facultatif)" value={tel} onChangeText={setTel} keyboardType="phone-pad" placeholder="06 12 34 56 78" />
      <Message text={err} />
      <View style={styles.sheetBtns}>
        <Button title="Activer la carte" onPress={submit} loading={loading} />
        <Button title="Annuler" variant="ghost" onPress={onDone} />
      </View>
    </>
  );
}

const styles = StyleSheet.create({
  nav: { height: 60, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: spacing(6) },
  scanTitle: { fontFamily: fonts.bold, fontSize: 28, letterSpacing: -1, color: colors.text, marginTop: spacing(12), textAlign: 'center' },
  scanSub: { fontFamily: fonts.regular, fontSize: 16, color: colors.muted, marginTop: spacing(2), textAlign: 'center' },
  sheet: { backgroundColor: '#0f0f0f', borderTopLeftRadius: radius.lg, borderTopRightRadius: radius.lg, paddingTop: spacing(3) },
  grip: { alignSelf: 'center', width: 40, height: 5, borderRadius: 3, backgroundColor: '#333', marginBottom: spacing(5) },
  sheetBtns: { paddingHorizontal: spacing(6), gap: spacing(2), marginTop: spacing(6) },
});
