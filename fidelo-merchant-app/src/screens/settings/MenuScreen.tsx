import * as ImagePicker from 'expo-image-picker';
import { ImageManipulator, SaveFormat } from 'expo-image-manipulator';
import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Alert, Image, Linking, Pressable, Text, TextInput, View } from 'react-native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Icon, Label, Message, NavBar, Screen, Sub, Title, Toggle } from '../../components/ui';
import { colors, fonts, radius, spacing } from '../../theme/theme';

const MAX_PHOTOS = 6;

/* Menu FACULTATIF du commerce : le commerçant choisit de prendre son menu en
   photo, de l'écrire (catégories → plats), ou les deux. Rien n'est visible
   chez les clients tant que « Afficher » est désactivé ou que le menu est vide.
   Les photos passent par le sélecteur système (aucune permission « photos »,
   exigence Google Play) et sont réduites à 1600 px sur le téléphone avant
   l'envoi (moins de données mobiles, pas de dépassement de taille serveur). */
export default function MenuScreen() {
  const { shop, refresh } = useAuth();
  const [menu, setMenuState] = useState<api.Menu | null>(null);
  const [cats, setCats] = useState<api.MenuCat[]>([]);
  const [on, setOn] = useState(false);
  const [busy, setBusy] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  useEffect(() => {
    let alive = true;
    api.getMenu().then((r) => {
      if (!alive) return;
      if (r.ok) {
        setMenuState(r.menu);
        setCats(r.menu.cats);
        setOn(r.menu.on);
      } else setMsg({ ok: false, text: api.errorText(r) });
    });
    return () => {
      alive = false;
    };
  }, []);

  const applyResult = (r: Awaited<ReturnType<typeof api.getMenu>>) => {
    setMenuState(r.menu);
    setOn(r.menu.on);
  };

  const addPhoto = async () => {
    const pick = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ['images'], quality: 1 });
    const a = pick.canceled ? null : pick.assets[0];
    if (!a) return;
    setUploading(true);
    setMsg(null);
    try {
      const ctx = ImageManipulator.manipulate(a.uri);
      if (Math.max(a.width, a.height) > 1600) ctx.resize(a.width >= a.height ? { width: 1600 } : { height: 1600 });
      const ref = await ctx.renderAsync();
      const out = await ref.saveAsync({ compress: 0.82, format: SaveFormat.JPEG, base64: true });
      const r = await api.addMenuPhoto(`data:image/jpeg;base64,${out.base64}`);
      if (r.ok) {
        applyResult(r);
        await refresh();
      } else setMsg({ ok: false, text: r.error === 'max' ? `${MAX_PHOTOS} photos maximum.` : 'Image refusée, essayez une autre photo.' });
    } catch {
      setMsg({ ok: false, text: 'Image illisible.' });
    }
    setUploading(false);
  };

  const removePhoto = (pid: string) =>
    Alert.alert('Supprimer cette photo ?', 'Elle disparaît du menu de vos clients.', [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Supprimer',
        style: 'destructive',
        onPress: async () => {
          const r = await api.deleteMenuPhoto(pid);
          if (r.ok) {
            applyResult(r);
            await refresh();
          }
        },
      },
    ]);

  const movePhoto = async (pid: string, dir: -1 | 1) => {
    const r = await api.moveMenuPhoto(pid, dir);
    if (r.ok) applyResult(r);
  };

  const updCat = (ci: number, patch: Partial<api.MenuCat>) => setCats(cats.map((c, i) => (i === ci ? { ...c, ...patch } : c)));
  const updItem = (ci: number, ii: number, patch: Partial<api.MenuItem>) =>
    updCat(ci, { items: cats[ci].items.map((it, j) => (j === ii ? { ...it, ...patch } : it)) });

  const save = async () => {
    setBusy(true);
    setMsg(null);
    const r = await api.setMenu({ on, cats });
    setBusy(false);
    if (r.ok) {
      applyResult(r);
      setCats(r.menu.cats);
      await refresh();
      const empty = !r.menu.photos.length && !r.menu.cats.length;
      setMsg({ ok: true, text: on && empty ? 'Enregistré — ajoutez une photo ou un plat pour qu’il s’affiche.' : 'Menu enregistré.' });
    } else setMsg({ ok: false, text: api.errorText(r) });
  };

  if (!menu) {
    return (
      <Screen>
        <NavBar />
        <ActivityIndicator color={colors.accent} style={{ marginTop: spacing(20) }} />
        <Message text={msg?.text} ok={msg?.ok} />
      </Screen>
    );
  }

  const input = {
    fontFamily: fonts.medium,
    fontSize: 16,
    color: colors.text,
    backgroundColor: colors.bg,
    borderRadius: radius.sm,
    paddingHorizontal: spacing(3.5),
    paddingVertical: spacing(3),
  } as const;

  return (
    <Screen scroll dock={<Button title="Enregistrer le menu" onPress={save} loading={busy} />}>
      <NavBar />
      <Title>Mon menu</Title>
      <Sub>Facultatif. Vos clients le voient depuis leur carte (« Voir le menu »). Prenez votre menu en photo, écrivez-le, ou les deux.</Sub>

      <View style={{ flexDirection: 'row', alignItems: 'center', marginHorizontal: spacing(6), marginTop: spacing(6), padding: spacing(4), borderRadius: radius.md, backgroundColor: colors.surface }}>
        <Text style={{ flex: 1, fontFamily: fonts.semibold, fontSize: 17, color: colors.text }}>Afficher le menu à mes clients</Text>
        <Toggle value={on} onValueChange={setOn} />
      </View>

      <Label>Photos du menu ({menu.photos.length}/{MAX_PHOTOS})</Label>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2.5), marginHorizontal: spacing(6) }}>
        {shop
          ? menu.photos.map((pid, i) => (
              <View key={pid} style={{ width: '31%', aspectRatio: 3 / 4, borderRadius: radius.sm, overflow: 'hidden', backgroundColor: colors.surface }}>
                <Image source={{ uri: `${api.menuPhotoUrl(shop.id, pid)}&v=${menu.at}` }} style={{ width: '100%', height: '100%' }} resizeMode="cover" accessibilityLabel={`Menu, page ${i + 1}`} />
                <Pressable onPress={() => removePhoto(pid)} hitSlop={8} accessibilityLabel="Supprimer la photo" style={{ position: 'absolute', top: 6, right: 6, width: 30, height: 30, borderRadius: 15, backgroundColor: '#000c', alignItems: 'center', justifyContent: 'center' }}>
                  <Icon name="close" size={18} color={colors.white} />
                </Pressable>
                <View style={{ position: 'absolute', left: 6, bottom: 6, flexDirection: 'row', gap: 4 }}>
                  {i > 0 ? (
                    <Pressable onPress={() => movePhoto(pid, -1)} accessibilityLabel="Avancer la photo" style={{ width: 30, height: 30, borderRadius: 15, backgroundColor: '#000c', alignItems: 'center', justifyContent: 'center' }}>
                      <Icon name="chevron-back" size={18} color={colors.white} />
                    </Pressable>
                  ) : null}
                  {i < menu.photos.length - 1 ? (
                    <Pressable onPress={() => movePhoto(pid, 1)} accessibilityLabel="Reculer la photo" style={{ width: 30, height: 30, borderRadius: 15, backgroundColor: '#000c', alignItems: 'center', justifyContent: 'center' }}>
                      <Icon name="chevron-forward" size={18} color={colors.white} />
                    </Pressable>
                  ) : null}
                </View>
              </View>
            ))
          : null}
        {menu.photos.length < MAX_PHOTOS ? (
          <Pressable onPress={addPhoto} disabled={uploading} accessibilityLabel="Ajouter une photo du menu" style={{ width: '31%', aspectRatio: 3 / 4, borderRadius: radius.sm, borderWidth: 2, borderStyle: 'dashed', borderColor: colors.line, alignItems: 'center', justifyContent: 'center' }}>
            {uploading ? <ActivityIndicator color={colors.accent} /> : <Icon name="camera-outline" size={28} color={colors.muted} />}
            <Text style={{ fontFamily: fonts.semibold, fontSize: 13, color: colors.muted, marginTop: 6 }}>{uploading ? 'Envoi…' : 'Photo'}</Text>
          </Pressable>
        ) : null}
      </View>

      <Label>Carte écrite</Label>
      {cats.map((c, ci) => (
        <View key={ci} style={{ marginHorizontal: spacing(6), marginBottom: spacing(3), padding: spacing(3.5), borderRadius: radius.md, backgroundColor: colors.surface, gap: spacing(2) }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing(2) }}>
            <TextInput value={c.t} onChangeText={(t) => updCat(ci, { t })} placeholder="Catégorie (ex. Entrées)" placeholderTextColor={colors.placeholder} maxLength={60} style={[input, { flex: 1, fontFamily: fonts.bold }]} />
            <Pressable onPress={() => setCats(cats.filter((_, i) => i !== ci))} hitSlop={10} accessibilityLabel="Supprimer la catégorie">
              <Icon name="trash-outline" size={22} color={colors.faint} />
            </Pressable>
          </View>
          {c.items.map((it, ii) => (
            <View key={ii} style={{ gap: 6, paddingTop: spacing(1) }}>
              <View style={{ flexDirection: 'row', gap: spacing(2), alignItems: 'center' }}>
                <TextInput value={it.n} onChangeText={(n) => updItem(ci, ii, { n })} placeholder="Plat" placeholderTextColor={colors.placeholder} maxLength={80} style={[input, { flex: 1 }]} />
                <TextInput value={it.p} onChangeText={(p) => updItem(ci, ii, { p })} placeholder="Prix" placeholderTextColor={colors.placeholder} maxLength={16} keyboardType="decimal-pad" style={[input, { width: 88, textAlign: 'right' }]} />
                <Pressable onPress={() => updCat(ci, { items: c.items.filter((_, j) => j !== ii) })} hitSlop={10} accessibilityLabel="Retirer le plat">
                  <Icon name="close-circle" size={22} color={colors.faint} />
                </Pressable>
              </View>
              <TextInput value={it.d} onChangeText={(d) => updItem(ci, ii, { d })} placeholder="Description (facultatif)" placeholderTextColor={colors.placeholder} maxLength={200} style={[input, { fontSize: 14, marginRight: 30 }]} />
            </View>
          ))}
          <Pressable onPress={() => updCat(ci, { items: [...c.items, { n: '', p: '', d: '' }] })} hitSlop={6}>
            <Text style={{ fontFamily: fonts.semibold, fontSize: 15, color: colors.accent, paddingVertical: spacing(1.5) }}>+ Ajouter un plat</Text>
          </Pressable>
        </View>
      ))}
      <View style={{ marginHorizontal: spacing(6) }}>
        <Button title="Ajouter une catégorie" icon="add" variant="secondary" size="md" onPress={() => setCats([...cats, { t: '', items: [{ n: '', p: '', d: '' }] }])} />
      </View>
      {shop && menu.on && (menu.photos.length || menu.cats.length) ? (
        <Pressable onPress={() => Linking.openURL(api.menuPageUrl(shop.id))} style={{ alignSelf: 'center', marginTop: spacing(5) }}>
          <Text style={{ fontFamily: fonts.semibold, fontSize: 15, color: colors.accent }}>Voir comme un client ↗</Text>
        </Pressable>
      ) : null}
      <Message text={msg?.text} ok={msg?.ok} />
    </Screen>
  );
}
