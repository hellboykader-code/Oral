import { NavigationContainer } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import React from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { useAuth } from '../context/AuthContext';
import LoginScreen from '../screens/LoginScreen';
import PinScreen from '../screens/PinScreen';
import DashboardScreen from '../screens/DashboardScreen';
import ScanScreen from '../screens/ScanScreen';
import ClientsScreen from '../screens/ClientsScreen';
import ClientDetailScreen from '../screens/ClientDetailScreen';
import { colors } from '../theme/theme';
import type { RootStackParamList, TabParamList } from './types';

const Stack = createNativeStackNavigator<RootStackParamList>();
const Tab = createBottomTabNavigator<TabParamList>();

const TAB_ICON: Record<keyof TabParamList, string> = {
  Dashboard: '🏠',
  Scan: '📷',
  Clients: '👥',
};

function Tabs() {
  return (
    <Tab.Navigator
      screenOptions={({ route }) => ({
        headerShown: false,
        tabBarActiveTintColor: colors.terracotta,
        tabBarInactiveTintColor: colors.faint,
        tabBarStyle: { backgroundColor: colors.card, borderTopColor: colors.line },
        tabBarIcon: () => <Text style={{ fontSize: 20 }}>{TAB_ICON[route.name as keyof TabParamList]}</Text>,
      })}
    >
      <Tab.Screen name="Dashboard" component={DashboardScreen} options={{ title: 'Accueil' }} />
      <Tab.Screen name="Scan" component={ScanScreen} options={{ title: 'Scanner' }} />
      <Tab.Screen name="Clients" component={ClientsScreen} options={{ title: 'Clients' }} />
    </Tab.Navigator>
  );
}

function AuthedStack() {
  return (
    <Stack.Navigator>
      <Stack.Screen name="Tabs" component={Tabs} options={{ headerShown: false }} />
      <Stack.Screen
        name="ClientDetail"
        component={ClientDetailScreen}
        options={({ route }) => ({
          title: route.params.mode === 'create' ? 'Nouveau client' : 'Fiche client',
        })}
      />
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
      {status === 'needPin' && <PinScreen />}
      {status === 'authed' && <AuthedStack />}
    </NavigationContainer>
  );
}
