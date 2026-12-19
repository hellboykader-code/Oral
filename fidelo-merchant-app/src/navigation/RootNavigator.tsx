import { Ionicons } from '@expo/vector-icons';
import { NavigationContainer } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import React from 'react';
import { ActivityIndicator, View } from 'react-native';
import { useAuth } from '../context/AuthContext';
import LoginScreen from '../screens/LoginScreen';
import SignupScreen from '../screens/SignupScreen';
import PinScreen from '../screens/PinScreen';
import DashboardScreen from '../screens/DashboardScreen';
import ScanScreen from '../screens/ScanScreen';
import ClientsScreen from '../screens/ClientsScreen';
import ClientDetailScreen from '../screens/ClientDetailScreen';
import MoreScreen from '../screens/MoreScreen';
import InboxScreen from '../screens/InboxScreen';
import ParrainageScreen from '../screens/ParrainageScreen';
import BlankCardsScreen from '../screens/BlankCardsScreen';
import ShopInfoScreen from '../screens/settings/ShopInfoScreen';
import SecurityScreen from '../screens/settings/SecurityScreen';
import DevicesScreen from '../screens/settings/DevicesScreen';
import TrashScreen from '../screens/settings/TrashScreen';
import RewardsScreen from '../screens/settings/RewardsScreen';
import LogoScreen from '../screens/settings/LogoScreen';
import { colors, fonts } from '../theme/theme';
import type { RootStackParamList, TabParamList } from './types';

const Stack = createNativeStackNavigator<RootStackParamList>();
const Tab = createBottomTabNavigator<TabParamList>();

const TAB_ICON: Record<keyof TabParamList, { on: keyof typeof Ionicons.glyphMap; off: keyof typeof Ionicons.glyphMap }> = {
  Dashboard: { on: 'home', off: 'home-outline' },
  Scan: { on: 'qr-code', off: 'qr-code-outline' },
  Clients: { on: 'people', off: 'people-outline' },
  More: { on: 'ellipsis-horizontal-circle', off: 'ellipsis-horizontal-circle-outline' },
};

function Tabs() {
  return (
    <Tab.Navigator
      screenOptions={({ route }) => ({
        headerShown: false,
        tabBarActiveTintColor: colors.terracotta,
        tabBarInactiveTintColor: colors.faint,
        tabBarLabelStyle: { fontFamily: fonts.textSemiBold, fontSize: 11 },
        tabBarStyle: { backgroundColor: colors.card, borderTopColor: colors.line, height: 86, paddingTop: 8 },
        tabBarIcon: ({ focused, color }) => (
          <Ionicons name={focused ? TAB_ICON[route.name as keyof TabParamList].on : TAB_ICON[route.name as keyof TabParamList].off} size={23} color={color} />
        ),
      })}
    >
      <Tab.Screen name="Dashboard" component={DashboardScreen} options={{ title: 'Accueil' }} />
      <Tab.Screen name="Scan" component={ScanScreen} options={{ title: 'Scanner' }} />
      <Tab.Screen name="Clients" component={ClientsScreen} options={{ title: 'Clients' }} />
      <Tab.Screen name="More" component={MoreScreen} options={{ title: 'Plus' }} />
    </Tab.Navigator>
  );
}

function AuthedStack() {
  return (
    <Stack.Navigator
      screenOptions={{
        headerStyle: { backgroundColor: colors.bg },
        headerShadowVisible: false,
        headerTitleStyle: { fontFamily: fonts.textBold, color: colors.ink, fontSize: 17 },
        headerTintColor: colors.terracotta,
        headerBackTitle: '',
      }}
    >
      <Stack.Screen name="Tabs" component={Tabs} options={{ headerShown: false }} />
      <Stack.Screen
        name="ClientDetail"
        component={ClientDetailScreen}
        options={({ route }) => ({
          title: route.params.mode === 'create' ? 'Nouveau client' : 'Fiche client',
        })}
      />
      <Stack.Screen name="ShopInfo" component={ShopInfoScreen} options={{ title: 'Infos du commerce' }} />
      <Stack.Screen name="Security" component={SecurityScreen} options={{ title: 'Sécurité' }} />
      <Stack.Screen name="Devices" component={DevicesScreen} options={{ title: 'Appareils' }} />
      <Stack.Screen name="Trash" component={TrashScreen} options={{ title: 'Corbeille' }} />
      <Stack.Screen name="Rewards" component={RewardsScreen} options={{ title: 'Récompenses' }} />
      <Stack.Screen name="Logo" component={LogoScreen} options={{ title: 'Logo' }} />
      <Stack.Screen name="Inbox" component={InboxScreen} options={{ title: 'Messages' }} />
      <Stack.Screen name="Parrainage" component={ParrainageScreen} options={{ title: 'Parrainage' }} />
      <Stack.Screen name="BlankCards" component={BlankCardsScreen} options={{ title: 'Cartes vierges' }} />
    </Stack.Navigator>
  );
}

export default function RootNavigator() {
  const { status } = useAuth();

  return (
    <NavigationContainer>
      {status === 'loading' && (
        <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.bg }}>
          <ActivityIndicator color={colors.terracotta} size="large" />
        </View>
      )}
      {status === 'needLogin' && <LoginScreen />}
      {status === 'needSignup' && <SignupScreen />}
      {status === 'needPin' && <PinScreen />}
      {status === 'authed' && <AuthedStack />}
    </NavigationContainer>
  );
}
