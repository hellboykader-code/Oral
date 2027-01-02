import React, { useState } from 'react';
import { Linking, Platform, Text, View } from 'react-native';
import { useAuth } from '../context/AuthContext';
import { BASE_URL, type Place } from '../api/client';
import { PlaceSearch } from '../components/PlaceSearch';
import { Button, Chip, Field, Label, Message, NavBar, Screen, Sub, Title } from '../components/ui';
import { colors, fonts, spacing } from '../theme/theme';

/* iPhone : les codes promo passent par l'App Store, l'app ne prend que le code parrain (règle Apple 3.1.1). */
const IOS = Platform.OS === 'ios';
const TYPES = ['Café', 'Restaurant', 'Boulangerie', 'Boucherie', 'Salon', 'Commerce'];

const ERROR_LABELS: Record<string, string> = {
  owner: 'Indiquez votre nom.',
  name: 'Indiquez le nom du commerce.',
  email: 'E-mail invalide.',
  pass: 'Mot de passe : 8 caractères minimum, et pas une suite facile (12345678…).',
  pin: 'Le code doit contenir 4 chiffres.',
  weak: 'Ce code est trop facile à deviner (1234, 0000…).',
  closed: 'Les inscriptions sont momentanément fermées.',
  exists: 'Un compte existe déjà avec cet e-mail.',
  ratelimit: 'Trop de tentatives — réessayez dans quelques minutes.',
  network: 'Connexion impossible. Vérifiez votre réseau.',
};

export default function SignupScreen() {
  const { doSignup, switchToPassword } = useAuth();
  const [owner, setOwner] = useState('');
  const [name, setName] = useState('');
  const [place, setPlace] = useState<Place | null>(null);
  const [type, setType] = useState('Café');
  const [email, setEmail] = useState('');
  const [pass, setPass] = useState('');
  const [pin, setPin] = useState('');
  const [promo, setPromo] = useState('');
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const submit = async () => {
    if (!owner.trim() || !name.trim() || !email.trim() || !pass || pin.length !== 4) {
      setErr('Remplissez tous les champs (code = 4 chiffres).');
      return;
    }
    setLoading(true);
    setErr(null);
    const r = await doSignup({ owner: owner.trim(), placeId: place?.id, name: name.trim(), email: email.trim(), pass, pin, type, promo: IOS ? undefined : promo.trim() || undefined, p: promo.trim() || undefined });
    setLoading(false);
    if (!r.ok) setErr(ERROR_LABELS[r.error ?? ''] ?? 'Erreur — vérifiez vos informations.');
  };

  return (
    <Screen
      scroll
      dock={
        <>
          <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted, textAlign: 'center', paddingHorizontal: spacing(4) }}>
            En continuant, vous acceptez la{' '}
            <Text style={{ color: colors.accent }} onPress={() => Linking.openURL(`${BASE_URL}/confidentialite.php`)}>
              politique de confidentialité
            </Text>
            .
          </Text>
          <Button title="Créer mon commerce" onPress={submit} loading={loading} />
        </>
      }
    >
      <NavBar onLeft={switchToPassword} />
      <Title>Créez votre{'\n'}commerce</Title>
      <Sub>Premier mois offert, jusqu’à 20 clients. Sans carte bancaire.</Sub>

      <Field label="Votre nom" value={owner} onChangeText={setOwner} placeholder="Prénom Nom" autoComplete="name" maxLength={60} />
      <Field label="Nom du commerce" value={name} onChangeText={setName} placeholder="ex : Café des Arts" />
      <PlaceSearch initialQuery={name} picked={place} onPick={setPlace} onChange={() => setPlace(null)} />

      <Label>Type de commerce</Label>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2), paddingHorizontal: spacing(6) }}>
        {TYPES.map((t) => (
          <Chip key={t} label={t} selected={type === t} onPress={() => setType(t)} />
        ))}
      </View>

      <Field
        label="E-mail"
        value={email}
        onChangeText={setEmail}
        autoCapitalize="none"
        keyboardType="email-address"
        autoComplete="email"
        placeholder="vous@commerce.fr"
      />
      <Field label="Mot de passe" value={pass} onChangeText={setPass} secureTextEntry autoComplete="new-password" placeholder="8 caractères minimum" />
      <Field
        label="Code à 4 chiffres"
        hint="Pour déverrouiller l’app rapidement sur ce téléphone."
        value={pin}
        onChangeText={(v) => setPin(v.replace(/\D/g, '').slice(0, 4))}
        keyboardType="number-pad"
        secureTextEntry
        maxLength={4}
        placeholder="••••"
      />
      <Field label={IOS ? 'Code parrain (facultatif)' : 'Code promo ou parrain (facultatif)'} value={promo} onChangeText={setPromo} autoCapitalize="characters" placeholder="—" />
      <Message text={err} />
    </Screen>
  );
}
