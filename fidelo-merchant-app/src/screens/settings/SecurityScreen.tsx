import React, { useState } from 'react';
import { View } from 'react-native';
import * as api from '../../api/client';
import { Button, Field, Label, Message, NavBar, Row, Screen, Title, Toggle } from '../../components/ui';
import { spacing } from '../../theme/theme';
import { clearCachedPin } from '../../storage/secure';

const PASS_ERR: Record<string, string> = {
  old: 'Mot de passe actuel incorrect.',
  short: 'Le nouveau mot de passe doit faire au moins 8 caractères.',
  same: 'Le nouveau mot de passe doit être différent de l’ancien.',
  ratelimit: 'Trop de tentatives — réessayez plus tard.',
};
const PIN_ERR: Record<string, string> = {
  pass: 'Mot de passe incorrect.',
  pin: 'Le code doit faire exactement 4 chiffres.',
  weak: 'Ce code est trop simple (0000, 1234…) — choisissez-en un autre.',
  ratelimit: 'Trop de tentatives — réessayez plus tard.',
};

export default function SecurityScreen() {
  const [oldPass, setOldPass] = useState('');
  const [newPass, setNewPass] = useState('');
  const [revoke, setRevoke] = useState(false);
  const [passLoading, setPassLoading] = useState(false);
  const [passMsg, setPassMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const savePass = async () => {
    setPassLoading(true);
    setPassMsg(null);
    const r = await api.changePassword(oldPass, newPass, revoke);
    setPassLoading(false);
    if (r.ok) {
      setPassMsg({ ok: true, text: revoke ? `Mot de passe changé — ${r.revoked} appareil(s) déconnecté(s).` : 'Mot de passe changé.' });
      setOldPass('');
      setNewPass('');
    } else setPassMsg({ ok: false, text: PASS_ERR[r.error ?? ''] ?? api.errorText(r) });
  };

  const [pinPass, setPinPass] = useState('');
  const [newPin, setNewPin] = useState('');
  const [pinLoading, setPinLoading] = useState(false);
  const [pinMsg, setPinMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const savePin = async () => {
    setPinLoading(true);
    setPinMsg(null);
    const r = await api.changePin(pinPass, newPin);
    setPinLoading(false);
    if (r.ok) {
      await clearCachedPin(); // l'ancien code mémorisé pour l'empreinte ne vaut plus rien
      setPinMsg({ ok: true, text: 'Code changé. Le déverrouillage par visage ou empreinte sera reproposé.' });
      setPinPass('');
      setNewPin('');
    } else setPinMsg({ ok: false, text: PIN_ERR[r.error ?? ''] ?? api.errorText(r) });
  };

  return (
    <Screen scroll>
      <NavBar />
      <Title size="title">Mot de passe & code</Title>

      <Label>Mot de passe</Label>
      <Field label="Mot de passe actuel" value={oldPass} onChangeText={setOldPass} secureTextEntry autoCapitalize="none" />
      <Field label="Nouveau mot de passe" hint="8 caractères minimum." value={newPass} onChangeText={setNewPass} secureTextEntry autoCapitalize="none" />
      <View style={{ marginTop: spacing(2) }}>
        <Row icon="log-out-outline" title="Déconnecter les autres appareils" right={<Toggle value={revoke} onValueChange={setRevoke} />} last />
      </View>
      <Message text={passMsg?.text} ok={passMsg?.ok} />
      <View style={{ marginHorizontal: spacing(6), marginTop: spacing(4) }}>
        <Button title="Changer le mot de passe" size="md" onPress={savePass} loading={passLoading} disabled={!oldPass || !newPass} />
      </View>

      <Label style={{ marginTop: spacing(10) }}>Code à 4 chiffres</Label>
      <Field label="Mot de passe (confirmation)" value={pinPass} onChangeText={setPinPass} secureTextEntry autoCapitalize="none" />
      <Field
        label="Nouveau code"
        value={newPin}
        onChangeText={(v) => setNewPin(v.replace(/\D/g, '').slice(0, 4))}
        keyboardType="number-pad"
        secureTextEntry
        maxLength={4}
      />
      <Message text={pinMsg?.text} ok={pinMsg?.ok} />
      <View style={{ marginHorizontal: spacing(6), marginTop: spacing(4) }}>
        <Button title="Changer le code" size="md" onPress={savePin} loading={pinLoading} disabled={!pinPass || newPin.length !== 4} />
      </View>
    </Screen>
  );
}
