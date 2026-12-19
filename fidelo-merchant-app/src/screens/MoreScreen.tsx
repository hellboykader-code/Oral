import { useNavigation } from '@react-navigation/native';
import React, { useState } from 'react';
import { Alert, Pressable, ScrollView, Text, View } from 'react-native';
import { useAuth } from '../context/AuthContext';
import { Card, Screen } from '../components/ui';
import { colors, spacing } from '../theme/theme';
import type { RootStackNavigation } from '../navigation/types';
import { SupportSheet } from '../components/Support';

export default function MoreScreen() {
  const navigation = useNavigation<RootStackNavigation>();
  const { shop, doLogout } = useAuth();
  const [support, setSupport] = useState(false);

  const items: {
    route: 'ShopInfo' | 'Security' | 'Devices' | 'Trash' | 'Rewards' | 'Logo' | 'Inbox' | 'Parrainage' | 'BlankCards';
    icon: string;
    title: string;
    sub: string;
  }[] = [
    { route: 'Inbox', icon: '📨', title: 'Messages & annonces', sub: 'Messages clients, envoi groupé, historique' },
    { route: 'ShopInfo', icon: '🏪', title: 'Infos du commerce', sub: 'Nom, ville, objectif, avis Google' },
    { route: 'Rewards', icon: '🎁', title: 'Récompenses', sub: 'Le catalogue proposé à vos clients' },
    { route: 'Logo', icon: '🖼️', title: 'Logo', sub: 'Affiché sur la carte et Google Wallet' },
    { route: 'Security', icon: '🔐', title: 'Mot de passe & code PIN', sub: 'Sécurité de votre accès' },
    { route: 'Devices', icon: '📱', title: 'Appareils connectés', sub: 'Voir et révoquer les appareils de confiance' },
    { route: 'BlankCards', icon: '🎫', title: 'Cartes vierges', sub: 'Générer un lot de cartes à imprimer' },
    { route: 'Parrainage', icon: '🤝', title: 'Parrainage', sub: 'Invitez d’autres commerçants' },
    { route: 'Trash', icon: '🗑️', title: 'Corbeille', sub: 'Clients supprimés (30 jours)' },
  ];

  const logout = () => {
    Alert.alert('Se déconnecter ?', undefined, [
      { text: 'Annuler', style: 'cancel' },
      { text: 'Se déconnecter', style: 'destructive', onPress: () => doLogout() },
    ]);
  };

  return (
    <Screen>
      <Text style={{ fontSize: 24, fontWeight: '700', color: colors.ink, marginBottom: 2 }}>Plus</Text>
      <Text style={{ fontSize: 13, color: colors.muted, marginBottom: spacing(5) }}>{shop?.name}</Text>
      <ScrollView showsVerticalScrollIndicator={false}>
        {items.map((it) => (
          <Pressable key={it.route} onPress={() => navigation.navigate(it.route)}>
            <Card style={{ marginBottom: spacing(2.5), flexDirection: 'row', alignItems: 'center' }}>
              <Text style={{ fontSize: 22, marginRight: spacing(3) }}>{it.icon}</Text>
              <View style={{ flex: 1 }}>
                <Text style={{ fontWeight: '700', color: colors.ink }}>{it.title}</Text>
                <Text style={{ fontSize: 12, color: colors.muted, marginTop: 2 }}>{it.sub}</Text>
              </View>
              <Text style={{ color: colors.faint, fontSize: 18 }}>›</Text>
            </Card>
          </Pressable>
        ))}

        <Pressable onPress={() => setSupport(true)}>
          <Card style={{ marginBottom: spacing(2.5), flexDirection: 'row', alignItems: 'center' }}>
            <Text style={{ fontSize: 22, marginRight: spacing(3) }}>🎧</Text>
            <View style={{ flex: 1 }}>
              <Text style={{ fontWeight: '700', color: colors.ink }}>Aide & support</Text>
              <Text style={{ fontSize: 12, color: colors.muted, marginTop: 2 }}>Téléphone, WhatsApp ou e-mail</Text>
            </View>
            <Text style={{ color: colors.faint, fontSize: 18 }}>›</Text>
          </Card>
        </Pressable>

        <Pressable onPress={logout} style={{ marginTop: spacing(3), marginBottom: spacing(10) }}>
          <Card style={{ alignItems: 'center' }}>
            <Text style={{ color: colors.danger, fontWeight: '700' }}>Se déconnecter</Text>
          </Card>
        </Pressable>
      </ScrollView>
      <SupportSheet visible={support} onClose={() => setSupport(false)} shopName={shop?.name} />
    </Screen>
  );
}
