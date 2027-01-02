import React, { useEffect, useState } from 'react';
import { View } from 'react-native';
import * as api from '../api/client';
import { Button, Field, Icon, Message, Screen, Sub, Title } from '../components/ui';
import { useAuth } from '../context/AuthContext';
import { Bio, bioDuTelephone, cachePinForBiometrics, reconnaitre, refuserBio } from '../storage/secure';
import { colors, spacing } from '../theme/theme';

const ERREURS: Record<string, string> = {
  bad: 'Code incorrect.',
  locked: 'Trop d’essais — réessayez dans quelques minutes.',
  nodevice: 'Reconnectez-vous d’abord avec votre mot de passe.',
};

/* Activer Face ID / l'empreinte : juste après la connexion, ou depuis les réglages.
   Le code est demandé seulement quand on ne vient pas de le taper. */
export default function BioScreen({ pin, onFini }: { pin?: string; onFini: (active: boolean) => void }) {
  const { shop } = useAuth();
  const [bio, setBio] = useState<Bio | null>(null);
  const [code, setCode] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  useEffect(() => {
    void bioDuTelephone().then(setBio);
  }, []);
  const nom = bio?.nom ?? 'votre visage ou votre empreinte';

  const activer = async () => {
    if (!shop) return;
    setEnvoi(true);
    setErr(null);
    const choisi = pin ?? code;
    if (!pin) {
      const r = await api.pinLogin(choisi);
      if (!r.ok) {
        setEnvoi(false);
        setCode('');
        setErr(ERREURS[r.error ?? ''] ?? api.errorText(r));
        return;
      }
      if (r.csrf) api.setCsrf(r.csrf);
    }
    const reconnu = await reconnaitre('Activer l’ouverture de Fidelo');
    if (reconnu) {
      try {
        await cachePinForBiometrics(choisi, shop.id);
        onFini(true);
        return;
      } catch {
        setErr('Impossible de l’enregistrer sur ce téléphone.');
      }
    } else setErr('Non reconnu. Appuyez sur « Activer » pour réessayer.');
    setEnvoi(false);
  };

  return (
    <Screen
      scroll
      dock={
        <>
          <Button title="Activer" icon={bio?.icone ?? 'finger-print'} onPress={activer} loading={envoi} disabled={!pin && code.length !== 4} />
          <Button
            title="Plus tard"
            variant="ghost"
            onPress={async () => {
              await refuserBio().catch(() => {});
              onFini(false);
            }}
          />
        </>
      }
    >
      <View style={{ alignItems: 'center', marginTop: spacing(pin ? 30 : 14), marginBottom: spacing(8) }}>
        <View style={{ width: 120, height: 120, borderRadius: 60, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center' }}>
          <Icon name={bio?.icone ?? 'finger-print'} size={60} color={colors.accentInk} />
        </View>
      </View>
      <Title style={{ textAlign: 'center' }}>Ouvrir avec{'\n'}{nom} ?</Title>
      <Sub style={{ textAlign: 'center' }}>La prochaine fois, plus besoin de taper votre code sur ce téléphone. Vous pourrez changer d’avis dans « Mot de passe & code ».</Sub>
      {!pin && (
        <View style={{ marginTop: spacing(4) }}>
          <Field
            label="Votre code à 4 chiffres"
            value={code}
            onChangeText={(v) => setCode(v.replace(/\D/g, '').slice(0, 4))}
            keyboardType="number-pad"
            secureTextEntry
            maxLength={4}
          />
        </View>
      )}
      <Message text={err} />
    </Screen>
  );
}
