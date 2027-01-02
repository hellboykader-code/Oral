import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, Text, View } from 'react-native';
import * as api from '../api/client';
import { Field, Icon } from './ui';
import { colors, fonts, radius, spacing } from '../theme/theme';

/* « Trouver ma boutique sur Google » : recherche via lieu.php (clé Google
   côté serveur). Invisible si le propriétaire de la plateforme n'a pas encore
   réglé la clé Places dans la console. */
export function PlaceSearch({
  initialQuery = '',
  picked,
  onPick,
  onChange,
}: {
  initialQuery?: string;
  picked: { name?: string; address: string } | null;
  onPick: (p: api.Place) => void | Promise<void>;
  onChange?: () => void;
}) {
  const [enabled, setEnabled] = useState(false);
  const [q, setQ] = useState(initialQuery);
  const [touched, setTouched] = useState(false);
  const [busy, setBusy] = useState(false);
  const [list, setList] = useState<api.Place[] | null>(null);
  const [note, setNote] = useState<string | null>(null);

  useEffect(() => {
    let alive = true;
    api.placesStatus().then((on) => alive && setEnabled(on));
    return () => {
      alive = false;
    };
  }, []);

  const query = touched ? q : q || initialQuery;

  const search = async () => {
    if (query.trim().length < 3) return;
    setBusy(true);
    setNote(null);
    const r = await api.placesSearch(query.trim());
    setBusy(false);
    if (!r.ok || !r.places) {
      setList(null);
      setNote(r.error === 'ratelimit' ? 'Trop de recherches, réessayez plus tard.' : 'Recherche indisponible pour le moment.');
      return;
    }
    setList(r.places);
    if (!r.places.length) setNote('Aucun résultat. Ajoutez la ville ou la rue.');
  };

  if (!enabled) return null;

  if (picked) {
    return (
      <View style={{ marginHorizontal: spacing(6), marginTop: spacing(3.5), flexDirection: 'row', alignItems: 'center', gap: spacing(3), padding: spacing(4), borderRadius: radius.md, borderWidth: 2, borderColor: colors.accent, backgroundColor: colors.surface }}>
        <View style={{ width: 30, height: 30, borderRadius: 15, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center' }}>
          <Icon name="checkmark" size={18} color={colors.accentInk} />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: colors.text }} numberOfLines={1}>
            {picked.name || 'Trouvée sur Google'}
          </Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted }} numberOfLines={2}>
            {picked.address}
          </Text>
        </View>
        {onChange ? (
          <Pressable onPress={onChange} hitSlop={8}>
            <Text style={{ fontFamily: fonts.semibold, fontSize: 14, color: colors.accent }}>Modifier</Text>
          </Pressable>
        ) : null}
      </View>
    );
  }

  return (
    <View>
      <Field
        label="📍 Votre boutique sur Google"
        hint="Remplit l’adresse et le lien « Laisser un avis Google » de vos cartes."
        value={query}
        onChangeText={(v) => {
          setTouched(true);
          setQ(v);
        }}
        placeholder="Nom de la boutique + ville"
        returnKeyType="search"
        onSubmitEditing={search}
        right={
          <Pressable onPress={search} hitSlop={10} accessibilityLabel="Chercher sur Google">
            {busy ? <ActivityIndicator color={colors.accent} /> : <Icon name="search" size={22} color={colors.accent} />}
          </Pressable>
        }
      />
      {list?.map((p) => (
        <Pressable
          key={p.id}
          onPress={() => {
            setList(null);
            onPick(p);
          }}
          style={{ marginHorizontal: spacing(6), marginTop: spacing(2), padding: spacing(3.5), borderRadius: radius.sm, backgroundColor: colors.surface }}
        >
          <Text style={{ fontFamily: fonts.semibold, fontSize: 15, color: colors.text }}>{p.name}</Text>
          <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted, marginTop: 2 }}>{p.address}</Text>
        </Pressable>
      ))}
      {note ? <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted, marginHorizontal: spacing(6), marginTop: spacing(2) }}>{note}</Text> : null}
    </View>
  );
}
