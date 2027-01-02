import * as ImagePicker from 'expo-image-picker';
import React, { useState } from 'react';
import { Image, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Message, NavBar, Screen, Sub, Title } from '../../components/ui';
import { colors, spacing } from '../../theme/theme';

/* Choix du logo via le sélecteur de photos du système : aucune permission
   « photos/stockage » n'est demandée (exigence Google Play — politique sur
   l'accès aux photos et vidéos). */
export default function LogoScreen() {
  const { shop } = useAuth();
  const [stamp, setStamp] = useState(() => Date.now());
  const [preview, setPreview] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  const current = shop ? `${api.BASE_URL}/brand.php?s=${encodeURIComponent(shop.id)}&v=${stamp}` : null;

  const pick = async () => {
    const result = await ImagePicker.launchImageLibraryAsync({
      mediaTypes: ['images'],
      base64: true,
      quality: 0.7,
      allowsEditing: true,
      aspect: [1, 1],
    });
    if (result.canceled || !result.assets[0]?.base64) return;
    const mime = result.assets[0].mimeType ?? 'image/jpeg';
    setPreview(`data:${mime};base64,${result.assets[0].base64}`);
    setMsg(null);
  };

  const upload = async () => {
    if (!preview) return;
    setSaving(true);
    setMsg(null);
    const r = await api.setLogo(preview);
    setSaving(false);
    if (r.ok) {
      setPreview(null);
      setStamp(Date.now());
      setMsg({ ok: true, text: 'Logo enregistré. Il apparaît sur la carte de vos clients.' });
    } else {
      setMsg({ ok: false, text: r.error === 'size' ? 'Image trop lourde (2 Mo maximum).' : 'Format non pris en charge — choisissez un PNG ou un JPEG.' });
    }
  };

  const reset = async () => {
    setSaving(true);
    const r = await api.setLogo('none');
    setSaving(false);
    if (r.ok) {
      setPreview(null);
      setStamp(Date.now());
      setMsg({ ok: true, text: 'Retour au monogramme automatique.' });
    } else setMsg({ ok: false, text: api.errorText(r) });
  };

  const src = preview ?? current;

  return (
    <Screen
      scroll
      dock={
        preview ? (
          <>
            <Button title="Enregistrer ce logo" onPress={upload} loading={saving} />
            <Button title="Annuler" variant="ghost" onPress={() => setPreview(null)} />
          </>
        ) : (
          <>
            <Button title="Choisir une image" icon="image-outline" onPress={pick} />
            <Button title="Revenir au monogramme" variant="secondary" onPress={reset} disabled={saving} />
          </>
        )
      }
    >
      <NavBar />
      <Title>Logo</Title>
      <Sub>Affiché sur la carte de fidélité de vos clients. Une image carrée donne le meilleur rendu.</Sub>
      <View style={{ alignItems: 'center', marginTop: spacing(10) }}>
        <View style={{ width: 200, height: 200, borderRadius: 100, backgroundColor: colors.white, overflow: 'hidden', alignItems: 'center', justifyContent: 'center', borderWidth: 3, borderColor: preview ? colors.accent : colors.surface }}>
          {src ? <Image source={{ uri: src }} style={{ width: 200, height: 200 }} resizeMode="cover" accessibilityLabel="Logo du commerce" /> : null}
        </View>
      </View>
      <Message text={msg?.text} ok={msg?.ok} />
    </Screen>
  );
}
