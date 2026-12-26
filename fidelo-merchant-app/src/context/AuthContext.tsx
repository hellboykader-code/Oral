import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import * as api from '../api/client';
import { clearExports } from '../storage/exports';
import { clearQueue } from '../storage/queue';
import { clearCachedPin, getCachedPin } from '../storage/secure';

type AuthStatus = 'loading' | 'needLogin' | 'needSignup' | 'needPin' | 'authed';

interface AuthContextValue {
  status: AuthStatus;
  shop: api.Shop | null;
  deviceKnown: boolean;
  error: string | null;
  refresh: () => Promise<void>;
  doLogin: (email: string, pass: string) => Promise<api.LoginResult>;
  doSignup: (fields: Parameters<typeof api.signup>[0]) => Promise<api.LoginResult>;
  doPin: (pin: string) => Promise<api.LoginResult>;
  doPinFromBiometrics: () => Promise<api.LoginResult | null>;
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

  const refresh = useCallback(async () => {
    const r = await api.me();
    if (!r.ok) {
      setStatus('needLogin');
      return;
    }
    api.setCsrf(r.csrf);
    setDeviceKnown(r.deviceKnown);
    if (r.auth && r.shop) {
      setShop(r.shop);
      setStatus('authed');
    } else if (r.deviceKnown) {
      setStatus('needPin');
    } else {
      setStatus('needLogin');
    }
  }, []);

  useEffect(() => {
    void (async () => {
      await refresh();
    })();
  }, [refresh]);

  const doLogin = useCallback(async (email: string, pass: string) => {
    setError(null);
    const r = await api.login(email, pass);
    if (r.ok && r.shop) {
      if (r.csrf) api.setCsrf(r.csrf);
      setShop(r.shop);
      setDeviceKnown(true);
      setStatus('authed');
    } else {
      setError(r.error ?? 'bad');
    }
    return r;
  }, []);

  const doSignup = useCallback(async (fields: Parameters<typeof api.signup>[0]) => {
    setError(null);
    const r = await api.signup(fields);
    if (r.ok && r.shop) {
      if (r.csrf) api.setCsrf(r.csrf);
      setShop(r.shop);
      setDeviceKnown(true);
      setStatus('authed');
    } else {
      setError(r.error ?? 'bad');
    }
    return r;
  }, []);

  const doPin = useCallback(async (pin: string) => {
    setError(null);
    const r = await api.pinLogin(pin);
    if (r.ok && r.shop) {
      if (r.csrf) api.setCsrf(r.csrf);
      setShop(r.shop);
      setStatus('authed');
    } else {
      setError(r.error ?? 'bad');
      // un PIN en cache qui ne marche plus (changé depuis, ou appareil révoqué) : l'effacer.
      if (r.error === 'nodevice' || r.error === 'bad') await clearCachedPin();
    }
    return r;
  }, []);

  const doPinFromBiometrics = useCallback(async () => {
    const pin = await getCachedPin();
    if (!pin) return null;
    return doPin(pin);
  }, [doPin]);

  const doLogout = useCallback(async () => {
    await api.logout();
    await clearCachedPin();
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
    () => ({ status, shop, deviceKnown, error, refresh, doLogin, doSignup, doPin, doPinFromBiometrics, doLogout, afterAccountDeleted, switchToPassword, switchToSignup }),
    [status, shop, deviceKnown, error, refresh, doLogin, doSignup, doPin, doPinFromBiometrics, doLogout, afterAccountDeleted, switchToPassword, switchToSignup]
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth doit être utilisé dans un AuthProvider');
  return ctx;
}
