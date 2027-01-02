import React, { useEffect, useState } from 'react';
import { Linking, Pressable, Text, View } from 'react-native';
import { BASE_URL } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { saveLastEmail, getLastEmail } from '../storage/secure';
import { Button, Field, Icon, Message, Screen, Sub, Title } from '../components/ui';
import { Logo } from '../components/Logo';
import { SupportButton } from '../components/Support';
import { espaceClientDisponible, ouvrirEspaceClient } from '../../modules/fidelo-client';
import { colors, fonts, spacing } from '../theme/theme';

const ERROR_LABELS: Record<string, string> = {
  bad: 'E-mail ou mot de passe incorrect.',
  ratelimit: 'Trop de tentatives — réessayez dans quelques minutes.',
  network: 'Connexion impossible. Vérifiez votre réseau.',
  suspended: 'Ce compte est suspendu. Contactez le support.',
};

export default function LoginScreen() {
  const { doLogin, switchToSignup } = useAuth();
  const [email, setEmail] = useState('');
  const [pass, setPass] = useState('');
  const [show, setShow] = useState(false);
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  useEffect(() => {
    getLastEmail().then((v) => {
      if (v) setEmail(v);
    });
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
    if (!r.ok) setErr(ERROR_LABELS[r.error ?? ''] ?? 'Erreur de connexion.');
    else await saveLastEmail(email.trim());
  };

  return (
    <Screen
      scroll
      dock={
        <>
          <Button title="Se connecter" onPress={submit} loading={loading} />
          <Button title="Créer mon commerce" variant="ghost" onPress={switchToSignup} />
        </>
      }
    >
      <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', paddingHorizontal: spacing(6), paddingTop: spacing(6) }}>
        <Logo size={60} />
        <SupportButton />
      </View>
      <Title style={{ marginTop: spacing(8), fontSize: 46, lineHeight: 48 }}>Content de{'\n'}vous revoir</Title>
      <Sub>Gérez vos cartes de fidélité en quelques gestes.</Sub>

      <Field
        label="E-mail"
        value={email}
        onChangeText={setEmail}
        autoCapitalize="none"
        keyboardType="email-address"
        autoComplete="email"
        textContentType="emailAddress"
        placeholder="vous@votre-commerce.fr"
      />
      <Field
        label="Mot de passe"
        value={pass}
        onChangeText={setPass}
        secureTextEntry={!show}
        autoComplete="current-password"
        textContentType="password"
        placeholder="••••••••"
        onSubmitEditing={submit}
        right={
          <Pressable onPress={() => setShow((v) => !v)} hitSlop={10} accessibilityLabel={show ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}>
            <Icon name={show ? 'eye-off-outline' : 'eye-outline'} size={22} color={colors.faint} />
          </Pressable>
        }
      />
      <Message text={err} />

      <Pressable accessibilityRole="link" onPress={() => Linking.openURL(`${BASE_URL}/motdepasse.php`)} style={{ alignSelf: 'flex-end', paddingHorizontal: spacing(7), paddingTop: spacing(4) }}>
        <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: colors.accent }}>Mot de passe oublié ?</Text>
      </Pressable>

      {espaceClientDisponible && (
        <Pressable accessibilityRole="button" onPress={() => ouvrirEspaceClient()} style={{ marginTop: spacing(8), paddingHorizontal: spacing(7), paddingVertical: spacing(3) }}>
          <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: colors.text }}>Vous êtes client d’un commerce ? Voir mes cartes</Text>
        </Pressable>
      )}
    </Screen>
  );
}
