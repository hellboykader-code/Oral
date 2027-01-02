import * as ImagePicker from 'expo-image-picker';
import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import React, { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, GestureResponderEvent, Image, View } from 'react-native';
import * as api from '../../api/client';
import { Button, Message, NavBar, Screen, Sub, Title } from '../../components/ui';
import { colors, radius, spacing } from '../../theme/theme';

const FORMAT = 375 / 144; // bandeau d'une carte Apple Wallet

/* Photo du commerce sur la carte Wallet des clients. Sélecteur du système :
   aucune permission « photos ». La photo est réduite ici, le commerçant la fait
   glisser pour la cadrer, le serveur la recadre et renvoie le rendu réel. */
export default function CardPhotoScreen() {
  const [current, setCurrent] = useState<{ photo: boolean; apercu: string } | null>(null);
  const [draft, setDraft] = useState<{ uri: string; data: string; ratio: number } | null>(null);
  const [y, setY] = useState(50);
  const [width, setWidth] = useState(0);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  useEffect(() => {
    let alive = true;
    api.getCardPhoto().then((r) => {
      if (!alive) return;
      if (r.ok) setCurrent(r);
      else {
        setCurrent({ photo: false, apercu: '' });
        setMsg({ ok: false, text: api.errorText(r) });
      }
    });
    return () => {
      alive = false;
    };
  }, []);

  const height = width / FORMAT;
  const wide = !!draft && draft.ratio > FORMAT;
  const imgW = draft && wide ? height * draft.ratio : width;
  const imgH = draft && !wide ? width / draft.ratio : height;
  const extra = Math.max(0, imgH - height);

  // Glisser pour cadrer : position du doigt et cadrage au début du geste.
  const from = useRef({ finger: 0, y: 50 });
  const start = (e: GestureResponderEvent) => {
    from.current = { finger: e.nativeEvent.pageY, y };
  };
  const move = (e: GestureResponderEvent) => {
    if (extra <= 0) return;
    const d = e.nativeEvent.pageY - from.current.finger;
    setY(Math.max(0, Math.min(100, from.current.y - (d / extra) * 100)));
  };

  const pick = async () => {
    const p = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 1 });
    const a = p.canceled ? null : p.assets[0];
    if (!a) return;
    setBusy(true);
    setMsg(null);
    try {
      const ctx = ImageManipulator.manipulate(a.uri);
      if (Math.max(a.width, a.height) > 1600) ctx.resize(a.width >= a.height ? { width: 1600 } : { height: 1600 });
      const out = await (await ctx.renderAsync()).saveAsync({ compress: 0.85, format: SaveFormat.JPEG, base64: true });
      setY(50);
      setDraft({ uri: out.uri, data: `data:image/jpeg;base64,${out.base64}`, ratio: out.width / out.height });
    } catch {
      setMsg({ ok: false, text: 'Image illisible. Essayez une autre photo.' });
    }
    setBusy(false);
  };

  const send = async (data: string | 'none', done: string) => {
    setBusy(true);
    setMsg(null);
    const r = await api.setCardPhoto(data, y);
    setBusy(false);
    if (r.ok) {
      setCurrent(r);
      setDraft(null);
      setMsg({ ok: true, text: done });
    } else setMsg({ ok: false, text: r.error === 'petite' ? 'Photo trop petite.' : r.error === 'size' ? 'Photo trop lourde.' : api.errorText(r) });
  };

  return (
    <Screen
      scroll={!draft}
      dock={
        draft ? (
          <>
            <Button title="Utiliser cette photo" onPress={() => send(draft.data, 'Photo enregistrée. Les cartes de vos clients se mettent à jour.')} loading={busy} />
            <Button title="Annuler" variant="ghost" onPress={() => setDraft(null)} disabled={busy} />
          </>
        ) : (
          <>
            <Button title="Choisir une photo" icon="image-outline" onPress={pick} loading={busy} />
            {current?.photo ? <Button title="Revenir à la photo automatique" variant="secondary" onPress={() => send('none', 'Photo automatique rétablie.')} disabled={busy} /> : null}
          </>
        )
      }
    >
      <NavBar />
      <Title>Photo de la carte</Title>
      <Sub>
        {draft
          ? 'Faites glisser la photo pour la cadrer. Placez le plus beau en haut : les tampons s’affichent en bas.'
          : 'Votre vitrine, votre salle ou un produit : elle décore la carte de vos clients dans Apple Wallet et Google Wallet.'}
      </Sub>
      <View
        onLayout={(e) => setWidth(e.nativeEvent.layout.width)}
        style={{ aspectRatio: FORMAT, marginTop: spacing(8), marginHorizontal: spacing(6), borderRadius: radius.md, overflow: 'hidden', backgroundColor: colors.surface, alignItems: 'center', justifyContent: draft ? 'flex-start' : 'center' }}
        onStartShouldSetResponder={() => !!draft}
        onMoveShouldSetResponder={() => !!draft}
        onResponderTerminationRequest={() => false}
        onResponderGrant={start}
        onResponderMove={move}
      >
        {draft ? (
          <Image source={{ uri: draft.uri }} style={{ width: imgW, height: imgH, transform: [{ translateY: (-extra * y) / 100 }] }} accessibilityLabel="Photo à cadrer" />
        ) : current ? (
          current.apercu ? <Image source={{ uri: current.apercu }} style={{ width: '100%', height: '100%' }} accessibilityLabel="Aperçu du bandeau de la carte" /> : null
        ) : (
          <ActivityIndicator color={colors.accent} />
        )}
      </View>
      <Message text={msg?.text} ok={msg?.ok} />
    </Screen>
  );
}
