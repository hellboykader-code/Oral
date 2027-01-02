import React, { useCallback, useState } from 'react';
import { Linking, Pressable, Text, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import * as api from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { Button, Icon, Label, Message, NavBar, Screen, Sub, Title } from '../../components/ui';
import { colors, fonts, spacing } from '../../theme/theme';

type Kit = {
  id: string;
  st: string;
  dl: string;
  at: number;
  track: string;
} | null;

const ST: Record<string, string> = {
  paye: 'Payé — en préparation',
  expedie: 'En route',
  pret: 'Prêt à retirer',
  remis: 'Reçu',
};

/* Kit comptoir (1 badge NFC + 1 carte de comptoir NFC), 19 €. Bien PHYSIQUE :
   payé par carte sur la page Stripe (navigateur), hors facturation Google
   Play — autorisé pour les biens physiques. La commande n'est enregistrée
   qu'après confirmation du paiement par le serveur (webhook). */
function Option({
  v,
  icon,
  title,
  sub,
  dl,
  setDl,
}: {
  v: 'livraison' | 'retrait';
  icon: 'car-outline' | 'storefront-outline';
  title: string;
  sub: string;
  dl: string;
  setDl: (v: 'livraison' | 'retrait') => void;
}) {
  return (
    <Pressable
      onPress={() => setDl(v)}
      style={{
        marginHorizontal: spacing(6),
        marginTop: spacing(3),
        padding: spacing(5),
        borderRadius: 26,
        backgroundColor: colors.card,
        borderWidth: 2,
        borderColor: dl === v ? colors.accent : colors.card,
        flexDirection: 'row',
        gap: spacing(4),
        alignItems: 'center',
      }}
    >
      <Icon name={icon} size={26} color={dl === v ? colors.accent : colors.muted} />
      <View style={{ flex: 1 }}>
        <Text style={{ fontFamily: fonts.bold, fontSize: 17, color: colors.text }}>{title}</Text>
        <Text
          style={{
            fontFamily: fonts.regular,
            fontSize: 13.5,
            color: colors.muted,
            marginTop: 2,
          }}
        >
          {sub}
        </Text>
      </View>
    </Pressable>
  );
}

export default function KitScreen() {
  const { shop, refresh } = useAuth();
  const kit = (shop?.kit as Kit) ?? null;
  const [dl, setDl] = useState<'livraison' | 'retrait'>('livraison');
  const [loading, setLoading] = useState(false);
  const [err, setErr] = useState<string | null>(null);

  // Au retour du paiement (l'app revient au premier plan), on relit le statut.
  useFocusEffect(
    useCallback(() => {
      void refresh();
    }, [refresh]),
  );

  const pay = async () => {
    setLoading(true);
    setErr(null);
    const r = await api.kitCheckout(dl);
    setLoading(false);
    if (r.ok && r.url) {
      await Linking.openURL(r.url);
      return;
    }
    if (r.error === 'deja') setErr('Votre kit est déjà commandé.');
    else if (r.error === 'stripe_off') setErr('Paiement indisponible pour le moment — contactez le support.');
    else setErr(api.errorText(r));
  };

  if (kit) {
    return (
      <Screen scroll>
        <NavBar />
        <Title>Mon kit comptoir</Title>
        <Sub>1 badge NFC + 1 carte de comptoir NFC avec votre QR code.</Sub>
        <View
          style={{
            marginHorizontal: spacing(6),
            marginTop: spacing(4),
            backgroundColor: colors.card,
            borderRadius: 26,
            padding: spacing(5),
            gap: spacing(2),
          }}
        >
          <Text
            style={{
              fontFamily: fonts.bold,
              fontSize: 22,
              color: colors.accent,
            }}
          >
            {ST[kit.st] ?? kit.st}
          </Text>
          <Text
            style={{
              fontFamily: fonts.regular,
              fontSize: 15,
              color: colors.muted,
            }}
          >
            {kit.dl === 'retrait' ? 'Retrait à Créteil, sur rendez-vous.' : 'Livraison offerte en France.'}
          </Text>
          {kit.st === 'expedie' && kit.track ? (
            <Text
              onPress={() => Linking.openURL(`https://www.laposte.fr/outils/suivre-vos-envois?code=${encodeURIComponent(kit.track)}`)}
              style={{
                fontFamily: fonts.medium,
                fontSize: 15,
                color: colors.text,
                textDecorationLine: 'underline',
              }}
            >
              Suivi La Poste : {kit.track}
            </Text>
          ) : null}
        </View>
      </Screen>
    );
  }

  return (
    <Screen scroll dock={<Button title="Payer 19 € par carte" icon="card-outline" onPress={pay} loading={loading} />}>
      <NavBar />
      <Title>Votre kit comptoir</Title>
      <Sub>
        Tout pour démarrer : 1 badge NFC (un point à chaque achat) et 1 carte de comptoir NFC avec votre QR code (inscription d’un geste), préparés pour votre commerce.
      </Sub>
      <Text
        style={{
          fontFamily: fonts.bold,
          fontSize: 44,
          color: colors.text,
          marginHorizontal: spacing(6),
          marginTop: spacing(4),
        }}
      >
        19 €
        <Text
          style={{
            fontFamily: fonts.regular,
            fontSize: 15,
            color: colors.muted,
          }}
        >
          {' '}
          · paiement unique
        </Text>
      </Text>
      <Label>Réception</Label>
      <Option
        dl={dl}
        setDl={setDl}
        v="livraison"
        icon="car-outline"
        title="Livraison offerte en France"
        sub="Adresse demandée au paiement · suivi par e-mail"
      />
      <Option
        dl={dl}
        setDl={setDl}
        v="retrait"
        icon="storefront-outline"
        title="Retrait à Créteil"
        sub="Sur rendez-vous, nous vous prévenons quand il est prêt"
      />
      <Message text={err} />
      <Text
        style={{
          fontFamily: fonts.regular,
          fontSize: 12.5,
          color: colors.muted,
          marginHorizontal: spacing(6),
          marginTop: spacing(5),
          lineHeight: 18,
        }}
      >
        Paiement sécurisé par Stripe dans votre navigateur. TVA non applicable, art. 293 B du CGI.
      </Text>
    </Screen>
  );
}
