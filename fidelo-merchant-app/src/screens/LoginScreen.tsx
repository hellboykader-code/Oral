import React, { useEffect, useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import { useAuth } from '../context/AuthContext';
import { saveLastEmail, getLastEmail } from '../storage/secure';
import { Button, Field, Heading, Screen } from '../components/ui';
import { Logo } from '../components/Logo';
import { SupportButton } from '../components/Support';
import { colors, fonts, spacing } from '../theme/theme';

const ERROR_LABELS: Record<string, string> = {
  bad: 'Identifiant ou mot de passe incorrect.',
  ratelimit: 'Trop de tentatives — réessayez dans quelques minutes.',
  network: 'Connexion impossible. Vérifiez votre réseau.',
};

export default function LoginScreen() {
  const { doLogin, switchToSignup } = useAuth();
  const [email, setEmail] = useState('');
  const [pass, setPass] = useState('');
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  useEffect(() => {
    getLastEmail().then((v) => { if (v) setEmail(v); });
  }, []);

  const submit = async () => {
    if (!email.trim() || !pass) {
      setErr('Remplissez les deux champs.');
      return;
    }
    setLoading(true);
    setErr(null);
    const r = await doLogin(email.trim(), pass);
    setLoading(false);
    if (!r.ok) {
      setErr(ERROR_LABELS[r.error ?? ''] ?? 'Erreur de connexion.');
    } else {
      await saveLastEmail(email.trim());
    }
  };

  return (
    <Screen style={{ justifyContent: 'center' }}>
      <SupportButton floating />
      <View style={{ alignItems: 'center', marginBottom: spacing(10) }}>
        <View style={{ marginBottom: spacing(4) }}>
          <Logo size={56} />
        </View>
        <Heading size="lg" style={{ fontSize: 34 }}>Fidelo</Heading>
        <Text style={{ fontFamily: fonts.textMedium, fontSize: 13.5, color: colors.muted, marginTop: 4 }}>
          Espace commerçant
        </Text>
      </View>

      <Field
        label="E-mail"
        value={email}
        onChangeText={setEmail}
        autoCapitalize="none"
        keyboardType="email-address"
        autoComplete="email"
        placeholder="vous@votre-commerce.fr"
      />
      <Field
        label="Mot de passe"
        value={pass}
        onChangeText={setPass}
        secureTextEntry
        placeholder="••••••••"
      />

      {err ? (
        <Text style={{ fontFamily: fonts.textSemiBold, color: colors.danger, fontSize: 13, marginBottom: 14 }}>
          {err}
        </Text>
      ) : null}

      <Button title="Se connecter" onPress={submit} loading={loading} />

      <Pressable onPress={switchToSignup} style={{ marginTop: 20, alignSelf: 'center' }}>
        <Text style={{ fontFamily: fonts.textBold, color: colors.terracotta, fontSize: 13.5 }}>
          Pas encore de compte ? Créer mon commerce
        </Text>
      </Pressable>

      <Text style={{ fontFamily: fonts.text, fontSize: 12, color: colors.faint, marginTop: 14, textAlign: 'center' }}>
        Même compte que sur fidelo.site — espace commerçant.
      </Text>
    </Screen>
  );
}
