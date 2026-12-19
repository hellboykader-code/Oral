import React, { useState } from 'react';
import { Modal, Pressable, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { SUPPORT, callSupport, mailSupport, whatsappSupport } from '../config/support';
import { colors, fonts, radius, spacing } from '../theme/theme';
import { Icon, IconName, RoundButton } from './ui';

type Action = { icon: IconName; bg: string; fg: string; title: string; sub: string; run: () => void };

/* Feuille « Contacter le support » : téléphone, WhatsApp, e-mail. */
export function SupportSheet({ visible, onClose, shopName }: { visible: boolean; onClose: () => void; shopName?: string }) {
  const insets = useSafeAreaInsets();
  const actions: Action[] = [
    { icon: 'call', bg: colors.accent, fg: colors.accentInk, title: 'Appeler', sub: SUPPORT.phoneDisplay, run: callSupport },
    { icon: 'logo-whatsapp', bg: colors.whatsapp, fg: colors.white, title: 'WhatsApp', sub: SUPPORT.phoneDisplay, run: () => whatsappSupport(shopName) },
    { icon: 'mail', bg: colors.white, fg: colors.black, title: 'E-mail', sub: SUPPORT.email, run: () => mailSupport(shopName) },
  ];

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose} statusBarTranslucent>
      <Pressable onPress={onClose} style={{ flex: 1, backgroundColor: 'rgba(0,0,0,0.6)' }} accessibilityLabel="Fermer" />
      <View
        style={{
          backgroundColor: colors.surface,
          borderTopLeftRadius: radius.lg,
          borderTopRightRadius: radius.lg,
          paddingHorizontal: spacing(6),
          paddingTop: spacing(3),
          paddingBottom: Math.max(insets.bottom, spacing(4)) + spacing(2),
        }}
      >
        <View style={{ alignSelf: 'center', width: 40, height: 5, borderRadius: 3, backgroundColor: colors.track, marginBottom: spacing(5) }} />
        <Text style={{ fontFamily: fonts.bold, fontSize: 30, letterSpacing: -1, color: colors.text }}>Besoin d’aide ?</Text>
        <Text style={{ fontFamily: fonts.regular, fontSize: 15, color: colors.muted, marginTop: 4, marginBottom: spacing(4) }}>
          Notre équipe vous répond rapidement.
        </Text>
        {actions.map((a) => (
          <Pressable
            key={a.title}
            onPress={() => {
              onClose();
              a.run();
            }}
            accessibilityRole="button"
            style={({ pressed }) => ({
              flexDirection: 'row',
              alignItems: 'center',
              backgroundColor: colors.card,
              borderRadius: radius.md,
              padding: spacing(3.5),
              marginBottom: spacing(2.5),
              opacity: pressed ? 0.7 : 1,
            })}
          >
            <View style={{ width: 46, height: 46, borderRadius: 23, backgroundColor: a.bg, alignItems: 'center', justifyContent: 'center', marginRight: spacing(3.5) }}>
              <Icon name={a.icon} size={22} color={a.fg} />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={{ fontFamily: fonts.semibold, fontSize: 17, color: colors.text }}>{a.title}</Text>
              <Text style={{ fontFamily: fonts.regular, fontSize: 14, color: colors.muted, marginTop: 2 }}>{a.sub}</Text>
            </View>
            <Icon name="chevron-forward" size={20} color={colors.faint} />
          </Pressable>
        ))}
        <Pressable onPress={onClose} style={{ alignItems: 'center', paddingVertical: spacing(3) }}>
          <Text style={{ fontFamily: fonts.semibold, fontSize: 15, color: colors.muted }}>Fermer</Text>
        </Pressable>
      </View>
    </Modal>
  );
}

/* Bouton rond « casque » qui ouvre la feuille de support. */
export function SupportButton({ shopName }: { shopName?: string }) {
  const [open, setOpen] = useState(false);
  return (
    <>
      <RoundButton icon="headset-outline" label="Contacter le support" onPress={() => setOpen(true)} />
      <SupportSheet visible={open} onClose={() => setOpen(false)} shopName={shopName} />
    </>
  );
}
