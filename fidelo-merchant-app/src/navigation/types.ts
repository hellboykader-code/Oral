import type { NativeStackNavigationProp } from '@react-navigation/native-stack';

export type RootStackParamList = {
  Tabs: undefined;
  ClientDetail: { mode: 'create' } | { mode: 'view'; cid: string };
  ShopInfo: undefined;
  Security: undefined;
  Devices: undefined;
  Trash: undefined;
  Rewards: undefined;
  Logo: undefined;
  Inbox: undefined;
  Parrainage: undefined;
  BlankCards: undefined;
};

export type RootStackNavigation = NativeStackNavigationProp<RootStackParamList>;

export type TabParamList = {
  Dashboard: undefined;
  Scan: undefined;
  Clients: undefined;
  More: undefined;
};
