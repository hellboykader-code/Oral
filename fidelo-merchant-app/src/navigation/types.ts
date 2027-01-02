import type { NativeStackNavigationProp } from '@react-navigation/native-stack';

export type RootStackParamList = {
  Tabs: undefined;
  Scan: { manual?: boolean } | undefined;
  ClientDetail: { mode: 'create' } | { mode: 'view'; cid: string };
  Broadcast: undefined;
  BroadcastHistory: undefined;
  ShopInfo: undefined;
  Security: undefined;
  Devices: undefined;
  Trash: undefined;
  Rewards: undefined;
  Logo: undefined;
  CardPhoto: undefined;
  Nfc: undefined;
  Menu: undefined;
  Offers: undefined;
  Kit: undefined;
  Bilan: undefined;
  Stats: undefined;
  QrShare: { title: string; sub: string; url: string; caption?: string; printUrl?: string; printLabel?: string; shareText?: string };
  Parrainage: undefined;
  BlankCards: undefined;
  DeleteAccount: undefined;
};

export type RootStackNavigation = NativeStackNavigationProp<RootStackParamList>;

export type TabParamList = {
  Dashboard: undefined;
  Clients: undefined;
  ScanTab: undefined;
  Inbox: undefined;
  More: undefined;
};
