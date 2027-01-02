import { useRoute, type RouteProp } from '@react-navigation/native';
import * as Clipboard from 'expo-clipboard';
import React, { useState } from 'react';
import { Linking, Share, Text, View } from 'react-native';
import { QrCode } from '../components/QrCode';
import { Button, Message, NavBar, Screen, Sub, Title } from '../components/ui';
import type { RootStackParamList } from '../navigation/types';
import { colors, fonts, spacing } from '../theme/theme';

/* Écran QR générique : QR d'inscription des clients (rejoindre.php) ou carte
   d'un client (carte.php). Mêmes liens et mêmes pages d'impression publiques
   (affiche.php / carteimp.php) que l'espace web. */
export default function QrShareScreen() {
  const { params } = useRoute<RouteProp<RootStackParamList, 'QrShare'>>();
  const [msg, setMsg] = useState<string | null>(null);

  const copy = async () => {
    await Clipboard.setStringAsync(params.url);
    setMsg('Lien copié ✓');
  };
  const share = () => Share.share({ message: params.shareText ? `${params.shareText} ${params.url}` : params.url });

  return (
    <Screen scroll>
      <NavBar left="close" />
      <Title size="title">{params.title}</Title>
      <Sub>{params.sub}</Sub>
      <View style={{ alignItems: 'center', marginTop: spacing(7) }}>
        <QrCode value={params.url} size={260} />
        {params.caption ? (
          <Text style={{ fontFamily: fonts.medium, fontSize: 14, color: colors.muted, marginTop: spacing(4), textAlign: 'center' }} selectable>
            {params.caption}
          </Text>
        ) : null}
      </View>
      <View style={{ paddingHorizontal: spacing(6), marginTop: spacing(7), gap: spacing(3) }}>
        {params.printUrl ? <Button title={params.printLabel ?? 'Imprimer'} icon="print-outline" onPress={() => Linking.openURL(params.printUrl as string)} /> : null}
        <View style={{ flexDirection: 'row', gap: spacing(3) }}>
          <Button title="Partager" icon="share-outline" variant="secondary" size="md" style={{ flex: 1 }} onPress={share} />
          <Button title="Copier le lien" icon="copy-outline" variant="secondary" size="md" style={{ flex: 1 }} onPress={copy} />
        </View>
      </View>
      <Message text={msg} ok />
    </Screen>
  );
}
