import React, { useState } from 'react';
import { ScrollView, Switch, Text, View } from 'react-native';
import * as api from '../../api/client';
import { Button, Field } from '../../components/ui';
import { colors, spacing } from '../../theme/theme';
import { clearCachedPin } from '../../storage/secure';

const PASS_ERR: Record<string, string> = {
  old: 'Ancien mot de passe incorrect.',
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
  // --- Mot de passe ---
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
      setPassMsg({ ok: true, text: revoke ? `✓ Mot de passe changé — ${r.revoked} appareil(s) déconnecté(s).` : '✓ Mot de passe changé.' });
      setOldPass('');
      setNewPass('');
    } else {
      setPassMsg({ ok: false, text: PASS_ERR[r.error ?? ''] ?? 'Erreur.' });
    }
  };

  // --- Code PIN ---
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
      await clearCachedPin(); // l'ancien PIN en cache (empreinte) ne vaut plus rien
      setPinMsg({ ok: true, text: '✓ Code changé. Le déverrouillage par empreinte sera redemandé.' });
      setPinPass('');
      setNewPin('');
    } else {
      setPinMsg({ ok: false, text: PIN_ERR[r.error ?? ''] ?? 'Erreur.' });
    }
  };

  return (
    <ScrollView style={{ backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing(5) }}>
      <Text style={{ fontSize: 18, fontWeight: '700', color: colors.ink, marginBottom: spacing(3) }}>
        Mot de passe
      </Text>
      <Field label="Mot de passe actuel" value={oldPass} onChangeText={setOldPass} secureTextEntry />
      <Field label="Nouveau mot de passe (8 caractères min.)" value={newPass} onChangeText={setNewPass} secureTextEntry />
      <View style={{ flexDirection: 'row', alignItems: 'center', marginBottom: spacing(3) }}>
        <Switch value={revoke} onValueChange={setRevoke} trackColor={{ true: colors.terracotta }} />
        <Text style={{ marginLeft: spacing(2.5), fontSize: 13, color: colors.ink, flex: 1 }}>
          Déconnecter tous les autres appareils
        </Text>
      </View>
      {passMsg && (
        <Text style={{ color: passMsg.ok ? colors.green : colors.danger, fontSize: 13, marginBottom: 10 }}>
          {passMsg.text}
        </Text>
      )}
      <Button title="Changer le mot de passe" onPress={savePass} loading={passLoading} />

      <View style={{ height: spacing(8) }} />

      <Text style={{ fontSize: 18, fontWeight: '700', color: colors.ink, marginBottom: spacing(3) }}>
        Code à 4 chiffres
      </Text>
      <Field label="Mot de passe (confirmation)" value={pinPass} onChangeText={setPinPass} secureTextEntry />
      <Field
        label="Nouveau code"
        value={newPin}
        onChangeText={(v) => setNewPin(v.replace(/\D/g, '').slice(0, 4))}
        keyboardType="number-pad"
        secureTextEntry
        maxLength={4}
      />
      {pinMsg && (
        <Text style={{ color: pinMsg.ok ? colors.green : colors.danger, fontSize: 13, marginBottom: 10 }}>
          {pinMsg.text}
        </Text>
      )}
      <Button title="Changer le code" onPress={savePin} loading={pinLoading} />
    </ScrollView>
  );
}
