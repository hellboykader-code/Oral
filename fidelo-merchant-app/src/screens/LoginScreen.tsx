import React, { useEffect, useState } from 'react';
import { Text } from 'react-native';
import { useAuth } from '../context/AuthContext';
import { saveLastEmail, getLastEmail } from '../storage/secure';
import { Button, Field, Screen } from '../components/ui';
import { colors } from '../theme/theme';

const ERROR_LABELS: Record<string, string> = {
  bad: 'Identifiant ou mot de passe incorrect.',
  ratelimit: 'Trop de tentatives — réessayez dans quelques minutes.',
  network: 'Connexion impossible. Vérifiez votre réseau.',
};

export default function LoginScreen() {
  const { doLogin } = useAuth();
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
      <Text style={{ fontSize: 30, fontWeight: '700', color: colors.ink, marginBottom: 4 }}>
        Fidelo
      </Text>
      <Text style={{ fontSize: 14, color: colors.muted, marginBottom: 28 }}>
        Espace commerçant
      </Text>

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
        <Text style={{ color: colors.danger, fontSize: 13, fontWeight: '600', marginBottom: 14 }}>
          {err}
        </Text>
      ) : null}

      <Button title="Se connecter" onPress={submit} loading={loading} />

      <Text style={{ fontSize: 12, color: colors.faint, marginTop: 20, textAlign: 'center' }}>
        Même compte que sur fidelo.site — espace commerçant.
      </Text>
    </Screen>
  );
}
