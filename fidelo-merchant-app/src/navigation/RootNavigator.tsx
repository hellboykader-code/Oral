import { DarkTheme, NavigationContainer } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import React, { useEffect } from 'react';
import { ActivityIndicator, Linking, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useAuth } from '../context/AuthContext';
import { Icon, type IconName } from '../components/ui';
import LoginScreen from '../screens/LoginScreen';
import SignupScreen from '../screens/SignupScreen';
import BioScreen from '../screens/BioScreen';
import PinScreen from '../screens/PinScreen';
import DashboardScreen from '../screens/DashboardScreen';
import ScanScreen from '../screens/ScanScreen';
import ClientsScreen from '../screens/ClientsScreen';
import ClientDetailScreen from '../screens/ClientDetailScreen';
import MoreScreen from '../screens/MoreScreen';
import InboxScreen from '../screens/InboxScreen';
import BroadcastScreen from '../screens/BroadcastScreen';
import BroadcastHistoryScreen from '../screens/BroadcastHistoryScreen';
import ParrainageScreen from '../screens/ParrainageScreen';
import BlankCardsScreen from '../screens/BlankCardsScreen';
import NfcScreen from '../screens/settings/NfcScreen';
import ShopInfoScreen from '../screens/settings/ShopInfoScreen';
import SecurityScreen from '../screens/settings/SecurityScreen';
import DevicesScreen from '../screens/settings/DevicesScreen';
import TrashScreen from '../screens/settings/TrashScreen';
import RewardsScreen from '../screens/settings/RewardsScreen';
import LogoScreen from '../screens/settings/LogoScreen';
import CardPhotoScreen from '../screens/settings/CardPhotoScreen';
import MenuScreen from '../screens/settings/MenuScreen';
import OffersScreen from '../screens/settings/OffersScreen';
import KitScreen from '../screens/settings/KitScreen';
import BilanScreen from '../screens/settings/BilanScreen';
import StatsScreen from '../screens/StatsScreen';
import QrShareScreen from '../screens/QrShareScreen';
import DeleteAccountScreen from '../screens/settings/DeleteAccountScreen';
import { estLienClient, ouvrirEspaceClient } from '../../modules/fidelo-client';
import { colors } from '../theme/theme';
import type { RootStackParamList, TabParamList } from './types';

const Stack = createNativeStackNavigator<RootStackParamList>();
const Tab = createBottomTabNavigator<TabParamList>();

const navTheme = {
  ...DarkTheme,
  colors: { ...DarkTheme.colors, background: colors.bg, card: colors.bg, primary: colors.accent, text: colors.text, border: colors.line },
};

const TAB_ICON: Record<Exclude<keyof TabParamList, 'ScanTab'>, { on: IconName; off: IconName; label: string }> = {
  Dashboard: { on: 'home', off: 'home-outline', label: 'Accueil' },
  Clients: { on: 'people', off: 'people-outline', label: 'Clients' },
  Inbox: { on: 'chatbubble', off: 'chatbubble-outline', label: 'Messages' },
  More: { on: 'options', off: 'options-outline', label: 'Réglages' },
};

/* Onglet central : un rond vert qui ouvre le scanner plein écran. */
function ScanPlaceholder() {
  return <View style={{ flex: 1, backgroundColor: colors.bg }} />;
}

function Tabs() {
  const insets = useSafeAreaInsets();
  return (
    <Tab.Navigator
      screenOptions={({ route }) => ({
        headerShown: false,
        tabBarShowLabel: false,
        tabBarActiveTintColor: colors.text,
        tabBarInactiveTintColor: colors.faint,
        tabBarStyle: {
          backgroundColor: colors.bg,
          borderTopColor: '#151515',
          height: 64 + insets.bottom,
          paddingTop: 10,
        },
        tabBarAccessibilityLabel: route.name === 'ScanTab' ? 'Scanner une carte' : TAB_ICON[route.name as keyof typeof TAB_ICON].label,
        tabBarIcon: ({ focused, color }) => {
          if (route.name === 'ScanTab') {
            return (
              <View style={{ width: 58, height: 58, borderRadius: 29, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center', marginTop: 6 }}>
                <Icon name="scan" size={28} color={colors.accentInk} />
              </View>
            );
          }
          const t = TAB_ICON[route.name as keyof typeof TAB_ICON];
          return <Icon name={focused ? t.on : t.off} size={27} color={color} />;
        },
      })}
    >
      <Tab.Screen name="Dashboard" component={DashboardScreen} />
      <Tab.Screen name="Clients" component={ClientsScreen} />
      <Tab.Screen
        name="ScanTab"
        component={ScanPlaceholder}
        listeners={({ navigation }) => ({
          tabPress: (e) => {
            e.preventDefault();
            navigation.getParent()?.navigate('Scan');
          },
        })}
      />
      <Tab.Screen name="Inbox" component={InboxScreen} />
      <Tab.Screen name="More" component={MoreScreen} />
    </Tab.Navigator>
  );
}

function AuthedStack() {
  return (
    <Stack.Navigator screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.bg }, animation: 'slide_from_right' }}>
      <Stack.Screen name="Tabs" component={Tabs} />
      <Stack.Screen name="Scan" component={ScanScreen} options={{ presentation: 'fullScreenModal', animation: 'slide_from_bottom' }} />
      <Stack.Screen name="ClientDetail" component={ClientDetailScreen} />
      <Stack.Screen name="Broadcast" component={BroadcastScreen} options={{ presentation: 'fullScreenModal', animation: 'slide_from_bottom' }} />
      <Stack.Screen name="BroadcastHistory" component={BroadcastHistoryScreen} />
      <Stack.Screen name="ShopInfo" component={ShopInfoScreen} />
      <Stack.Screen name="Nfc" component={NfcScreen} />
      <Stack.Screen name="Security" component={SecurityScreen} />
      <Stack.Screen name="Devices" component={DevicesScreen} />
      <Stack.Screen name="Trash" component={TrashScreen} />
      <Stack.Screen name="Rewards" component={RewardsScreen} />
      <Stack.Screen name="Logo" component={LogoScreen} />
      <Stack.Screen name="CardPhoto" component={CardPhotoScreen} />
      <Stack.Screen name="Menu" component={MenuScreen} />
      <Stack.Screen name="Offers" component={OffersScreen} />
      <Stack.Screen name="Kit" component={KitScreen} />
      <Stack.Screen name="Bilan" component={BilanScreen} />
      <Stack.Screen name="Stats" component={StatsScreen} />
      <Stack.Screen name="QrShare" component={QrShareScreen} options={{ presentation: 'fullScreenModal', animation: 'slide_from_bottom' }} />
      <Stack.Screen name="Parrainage" component={ParrainageScreen} />
      <Stack.Screen name="BlankCards" component={BlankCardsScreen} />
      <Stack.Screen name="DeleteAccount" component={DeleteAccountScreen} />
    </Stack.Navigator>
  );
}

export default function RootNavigator() {
  const { status, offreBio, fermerOffreBio } = useAuth();

  /* Une puce ou un QR de commerce ouvre l'espace client, connecté ou non : une fois
     l'application installée, iOS lui envoie les lectures destinées à l'App Clip. */
  useEffect(() => {
    const lire = (url?: string | null) => {
      if (url && estLienClient(url)) ouvrirEspaceClient(url);
    };
    Linking.getInitialURL().then(lire).catch(() => {});
    const abonnement = Linking.addEventListener('url', (e) => lire(e.url));
    return () => abonnement.remove();
  }, []);

  return (
    <NavigationContainer theme={navTheme}>
      {status === 'loading' && (
        <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.bg }}>
          <ActivityIndicator color={colors.accent} size="large" />
        </View>
      )}
      {status === 'needLogin' && <LoginScreen />}
      {status === 'needSignup' && <SignupScreen />}
      {status === 'needPin' && <PinScreen />}
      {status === 'authed' && (offreBio ? <BioScreen pin={offreBio.pin} onFini={fermerOffreBio} /> : <AuthedStack />)}
    </NavigationContainer>
  );
}
