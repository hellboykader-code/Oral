import * as ImagePicker from 'expo-image-picker';
import React, { useState } from 'react';
import { Image, Text, View } from 'react-native';
import * as api from '../../api/client';
import { Button, Screen } from '../../components/ui';
import { colors, radius, spacing } from '../../theme/theme';

export default function LogoScreen() {
  const [preview, setPreview] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [msg, setMsg] = useState<string | null>(null);

  const pick = async () => {
    const perm = await ImagePicker.requestMediaLibraryPermissionsAsync();
    if (!perm.granted) {
      setMsg('Autorisez l’accès aux photos pour choisir un logo.');
      return;
    }
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'],
      base64: true,
      quality: 0.7,
      allowsEditing: true,
      aspect: [1, 1],
    });
    if (result.canceled || !result.assets[0].base64) return;
    const mime = result.assets[0].mimeType ?? 'image/jpeg';
    const dataUri = `data:${mime};base64,${result.assets[0].base64}`;
    setPreview(dataUri);
    setMsg(null);
  };

  const upload = async () => {
    if (!preview) return;
    setSaving(true);
    setMsg(null);
    const r = await api.setLogo(preview);
    setSaving(false);
    setMsg(r.ok ? '✓ Logo enregistré — il apparaîtra sur la carte client et Google Wallet.' : 'Erreur — image trop lourde ou format non supporté.');
  };

  const removeLogo = async () => {
    setSaving(true);
    const r = await api.setLogo('none');
    setSaving(false);
    if (r.ok) {
      setPreview(null);
      setMsg('✓ Retour au monogramme automatique.');
    }
  };

  return (
    <Screen style={{ alignItems: 'center' }}>
      <Text style={{ fontSize: 20, fontWeight: '700', color: colors.ink, marginBottom: spacing(4), alignSelf: 'flex-start' }}>
        Logo
      </Text>

      <View
        style={{
          width: 140,
          height: 140,
          borderRadius: radius.pill,
          backgroundColor: colors.card,
          borderWidth: 1,
          borderColor: colors.line,
          alignItems: 'center',
          justifyContent: 'center',
          overflow: 'hidden',
          marginBottom: spacing(5),
        }}
      >
        {preview ? (
          <Image source={{ uri: preview }} style={{ width: 140, height: 140 }} />
        ) : (
          <Text style={{ fontSize: 40 }}>🖼️</Text>
        )}
      </View>

      <Button title="Choisir une image" variant="secondary" onPress={pick} />
      <View style={{ height: spacing(2.5) }} />
      {preview && <Button title="Enregistrer ce logo" onPress={upload} loading={saving} />}
      <View style={{ height: spacing(2.5) }} />
      <Button title="Revenir au monogramme" variant="secondary" onPress={removeLogo} />

      {msg && (
        <Text style={{ color: colors.muted, fontSize: 13, marginTop: spacing(4), textAlign: 'center' }}>{msg}</Text>
      )}
    </Screen>
  );
}
