import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import * as api from '../api/client';
import { clearExports } from '../storage/exports';
import { clearQueue } from '../storage/queue';
import { bioDuTelephone, bioRefusee, cachePinForBiometrics, clearCachedPin, getCachedPin } from '../storage/secure';

type AuthStatus = 'loading' | 'needLogin' | 'needSignup' | 'needPin' | 'authed';

interface AuthContextValue {
  status: AuthStatus;
  shop: api.Shop | null;
  deviceKnown: boolean;
  error: string | null;
  refresh: (auDepart?: boolean) => Promise<void>;
  doLogin: (email: string, pass: string) => Promise<api.LoginResult>;
  doSignup: (fields: Parameters<typeof api.signup>[0]) => Promise<api.LoginResult>;
  doPin: (pin: string, parBio?: boolean) => Promise<api.LoginResult>;
  /* Proposer le visage / l'empreinte juste après la connexion ; `pin` connu ou à demander. */
  offreBio: { pin?: string } | null;
  fermerOffreBio: () => void;
  doLogout: () => Promise<void>;
  afterAccountDeleted: () => Promise<void>;
  switchToPassword: () => void;
  switchToSignup: () => void;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [status, setStatus] = useState<AuthStatus>('loading');
  const [shop, setShop] = useState<api.Shop | null>(null);
  const [deviceKnown, setDeviceKnown] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [offreBio, setOffreBio] = useState<{ pin?: string } | null>(null);
  const fermerOffreBio = useCallback(() => setOffreBio(null), []);

  /* À appeler AVANT de passer à « authed » : l'écran de connexion disparaît à cet
     instant, et une proposition affichée par lui ne se voyait jamais. */
  const preparerBio = useCallback(async (shopId: string, pin?: string) => {
    try {
      const garde = await getCachedPin();
      if (garde && garde.shop === shopId) {
        if (pin && pin !== garde.pin) await cachePinForBiometrics(pin, shopId); // code changé ailleurs
        return;
      }
      if (garde) await clearCachedPin(); // code d'un autre commerce
      if (!(await bioRefusee()) && (await bioDuTelephone())) setOffreBio({ pin });
    } catch {
      /* trousseau indisponible : la connexion ne doit jamais en dépendre */
    }
  }, []);

  const refresh = useCallback(async (auDepart = false) => {
    const r = await api.me();
    if (!r.ok) {
      setStatus('needLogin');
      return;
    }
    api.setCsrf(r.csrf);
    setDeviceKnown(r.deviceKnown);
    if (r.auth && r.shop) {
      if (auDepart) await preparerBio(r.shop.id); // session encore ouverte : proposé une fois aussi
      setShop(r.shop);
      setStatus('authed');
    } else if (r.deviceKnown) {
      setStatus('needPin');
    } else {
      setStatus('needLogin');
    }
  }, [preparerBio]);

  useEffect(() => {
    void (async () => {
      await refresh(true);
    })();
  }, [refresh]);

  const doLogin = useCallback(async (email: string, pass: string) => {
    setError(null);
    const r = await api.login(email, pass);
    if (r.ok && r.shop) {
      if (r.csrf) api.setCsrf(r.csrf);
      await preparerBio(r.shop.id);
      setShop(r.shop);
      setDeviceKnown(true);
      setStatus('authed');
    } else {
      setError(r.error ?? 'bad');
    }
    return r;
  }, [preparerBio]);

  const doSignup = useCallback(async (fields: Parameters<typeof api.signup>[0]) => {
    setError(null);
    const r = await api.signup(fields);
    if (r.ok && r.shop) {
      if (r.csrf) api.setCsrf(r.csrf);
      await preparerBio(r.shop.id, fields.pin);
      setShop(r.shop);
      setDeviceKnown(true);
      setStatus('authed');
    } else {
      setError(r.error ?? 'bad');
    }
    return r;
  }, [preparerBio]);

  const doPin = useCallback(async (pin: string, parBio = false) => {
    setError(null);
    const r = await api.pinLogin(pin);
    if (r.ok && r.shop) {
      if (r.csrf) api.setCsrf(r.csrf);
      if (!parBio) await preparerBio(r.shop.id, pin);
      setShop(r.shop);
      setStatus('authed');
    } else {
      setError(r.error ?? 'bad');
      // code mémorisé qui ne vaut plus rien (changé ailleurs) : l'effacer. Une simple
      // faute de frappe au clavier, elle, ne doit pas désactiver le visage.
      if (parBio && r.error === 'bad') await clearCachedPin();
    }
    return r;
  }, [preparerBio]);

  const doLogout = useCallback(async () => {
    await api.logout();
    // le code mémorisé RESTE : c'est à la prochaine ouverture que le visage sert.
    setOffreBio(null);
    clearExports();
    setShop(null);
    setStatus(deviceKnown ? 'needPin' : 'needLogin');
  }, [deviceKnown]);

  /* Compte supprimé côté serveur (session + appareil de confiance déjà effacés) :
     on oublie tout localement et on revient à l'écran de connexion. */
  const afterAccountDeleted = useCallback(async () => {
    await clearCachedPin();
    if (shop) clearQueue(shop.id);
    clearExports();
    setShop(null);
    setDeviceKnown(false);
    setError(null);
    setStatus('needLogin');
  }, [shop]);

  const switchToPassword = useCallback(() => setStatus('needLogin'), []);
  const switchToSignup = useCallback(() => setStatus('needSignup'), []);

  const value = useMemo<AuthContextValue>(
    () => ({ status, shop, deviceKnown, error, refresh, doLogin, doSignup, doPin, offreBio, fermerOffreBio, doLogout, afterAccountDeleted, switchToPassword, switchToSignup }),
    [status, shop, deviceKnown, error, refresh, doLogin, doSignup, doPin, offreBio, fermerOffreBio, doLogout, afterAccountDeleted, switchToPassword, switchToSignup]
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth doit être utilisé dans un AuthProvider');
  return ctx;
}
