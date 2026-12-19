import React, { useState } from 'react';
import { Pressable, ScrollView, Text, View } from 'react-native';
import { useAuth } from '../context/AuthContext';
import { Button, Field, Heading } from '../components/ui';
import { Logo } from '../components/Logo';
import { colors, fonts, spacing } from '../theme/theme';

const TYPES = ['Café', 'Restaurant', 'Boulangerie', 'Salon', 'Commerce'];

const ERROR_LABELS: Record<string, string> = {
  name: 'Indiquez le nom du commerce.',
  email: 'E-mail invalide.',
  pass: 'Mot de passe : 6 caractères minimum.',
  pin: 'Le code doit contenir 4 chiffres.',
  exists: 'Un compte existe déjà avec cet e-mail.',
  ratelimit: 'Trop de tentatives — réessayez dans quelques minutes.',
  network: 'Connexion impossible. Vérifiez votre réseau.',
};

export default function SignupScreen() {
  const { doSignup, switchToPassword } = useAuth();
  const [name, setName] = useState('');
  const [type, setType] = useState('Café');
  const [email, setEmail] = useState('');
  const [pass, setPass] = useState('');
  const [pin, setPin] = useState('');
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  const submit = async () => {
    if (!name.trim() || !email.trim() || !pass || pin.length !== 4) {
      setErr('Remplissez tous les champs (code = 4 chiffres).');
      return;
    }
    setLoading(true);
    setErr(null);
    const r = await doSignup({ name: name.trim(), email: email.trim(), pass, pin, type });
    setLoading(false);
    if (!r.ok) {
      setErr(ERROR_LABELS[r.error ?? ''] ?? 'Erreur — vérifiez vos informations.');
    }
  };

  return (
    <ScrollView style={{ flex: 1, backgroundColor: colors.bg }} contentContainerStyle={{ padding: spacing(5), paddingTop: spacing(10) }}>
      <View style={{ alignItems: 'center', marginBottom: spacing(8) }}>
        <View style={{ marginBottom: spacing(3) }}>
          <Logo size={48} />
        </View>
        <Heading size="lg">Créer mon compte</Heading>
        <Text style={{ fontFamily: fonts.textMedium, fontSize: 13.5, color: colors.muted, marginTop: 4 }}>
          10 jours d’essai, sans carte bancaire
        </Text>
      </View>

      <Field label="Nom du commerce" value={name} onChangeText={setName} placeholder="ex : Café des Arts" />

      <Text style={{ fontFamily: fonts.textBold, fontSize: 12.5, color: colors.muted, marginBottom: spacing(1.5) }}>
        Type de commerce
      </Text>
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing(2), marginBottom: spacing(3) }}>
        {TYPES.map((t) => (
          <Pressable key={t} onPress={() => setType(t)}>
            <View
              style={{
                paddingVertical: 8,
                paddingHorizontal: 14,
                borderRadius: 999,
                backgroundColor: type === t ? colors.terracotta : colors.card,
                borderWidth: 1,
                borderColor: type === t ? colors.terracotta : colors.line,
              }}
            >
              <Text style={{ fontFamily: fonts.textSemiBold, fontSize: 13, color: type === t ? colors.white : colors.ink }}>
                {t}
              </Text>
            </View>
          </Pressable>
        ))}
      </View>

      <Field
        label="E-mail"
        value={email}
        onChangeText={setEmail}
        autoCapitalize="none"
        keyboardType="email-address"
        placeholder="vous@votre-commerce.fr"
      />
      <Field label="Mot de passe (6 caractères min.)" value={pass} onChangeText={setPass} secureTextEntry />
      <Field
        label="Code à 4 chiffres (déverrouillage rapide)"
        value={pin}
        onChangeText={(v) => setPin(v.replace(/\D/g, '').slice(0, 4))}
        keyboardType="number-pad"
        secureTextEntry
        maxLength={4}
      />

      {err && (
        <Text style={{ fontFamily: fonts.textSemiBold, color: colors.danger, fontSize: 13, marginBottom: 14 }}>
          {err}
        </Text>
      )}

      <Button title="Créer mon compte" onPress={submit} loading={loading} />

      <Pressable onPress={switchToPassword} style={{ marginTop: 20, marginBottom: 20, alignSelf: 'center' }}>
        <Text style={{ fontFamily: fonts.textBold, color: colors.terracotta, fontSize: 13.5 }}>
          J’ai déjà un compte — me connecter
        </Text>
      </Pressable>
    </ScrollView>
  );
}
