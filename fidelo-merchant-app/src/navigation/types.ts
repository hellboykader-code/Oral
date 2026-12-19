import type { NativeStackNavigationProp } from '@react-navigation/native-stack';

export type RootStackParamList = {
  Tabs: undefined;
  ClientDetail: { mode: 'create' } | { mode: 'view'; cid: string };
};

export type RootStackNavigation = NativeStackNavigationProp<RootStackParamList>;

export type TabParamList = {
  Dashboard: undefined;
  Scan: undefined;
  Clients: undefined;
};
