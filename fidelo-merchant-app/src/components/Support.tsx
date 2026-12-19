import { Ionicons } from '@expo/vector-icons';
import React, { useState } from 'react';
import { Modal, Pressable, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { SUPPORT, callSupport, mailSupport, whatsappSupport } from '../config/support';
import { colors, fonts, radius, shadow, spacing } from '../theme/theme';

type Action = {
  icon: keyof typeof Ionicons.glyphMap;
  tint: string;
  title: string;
  sub: string;
  run: () => void;
};

/* Feuille « Contacter le support » : téléphone, WhatsApp, e-mail. */
export function SupportSheet({ visible, onClose, shopName }: { visible: boolean; onClose: () => void; shopName?: string }) {
  const insets = useSafeAreaInsets();
  const actions: Action[] = [
    { icon: 'call', tint: colors.terracotta, title: 'Appeler', sub: SUPPORT.phoneDisplay, run: callSupport },
    { icon: 'logo-whatsapp', tint: '#25D366', title: 'WhatsApp', sub: SUPPORT.phoneDisplay, run: () => whatsappSupport(shopName) },
    { icon: 'mail', tint: colors.green, title: 'E-mail', sub: SUPPORT.email, run: () => mailSupport(shopName) },
  ];

  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <Pressable onPress={onClose} style={{ flex: 1, backgroundColor: 'rgba(20,24,18,0.45)' }} />
      <View
        style={{
          backgroundColor: colors.bgSoft,
          borderTopLeftRadius: radius.lg,
          borderTopRightRadius: radius.lg,
          paddingHorizontal: spacing(5),
          paddingTop: spacing(3),
          paddingBottom: Math.max(insets.bottom, spacing(4)) + spacing(2),
        }}
      >
        <View style={{ alignSelf: 'center', width: 40, height: 5, borderRadius: 3, backgroundColor: colors.lineStrong, marginBottom: spacing(4) }} />
        <Text style={{ fontFamily: fonts.serif, fontSize: 24, color: colors.ink }}>Besoin d’aide ?</Text>
        <Text style={{ fontFamily: fonts.text, fontSize: 14, color: colors.muted, marginTop: 4, marginBottom: spacing(4) }}>
          Notre équipe vous répond rapidement.
        </Text>
        {actions.map((a) => (
          <Pressable
            key={a.title}
            onPress={() => {
              onClose();
              a.run();
            }}
            style={({ pressed }) => ({
              flexDirection: 'row',
              alignItems: 'center',
              backgroundColor: colors.card,
              borderRadius: radius.md,
              padding: spacing(3.5),
              marginBottom: spacing(2.5),
              opacity: pressed ? 0.75 : 1,
              ...shadow.sm,
            })}
          >
            <View style={{ width: 44, height: 44, borderRadius: 22, backgroundColor: a.tint, alignItems: 'center', justifyContent: 'center', marginRight: spacing(3) }}>
              <Ionicons name={a.icon} size={22} color={colors.white} />
            </View>
            <View style={{ flex: 1 }}>
              <Text style={{ fontFamily: fonts.textBold, fontSize: 16, color: colors.ink }}>{a.title}</Text>
              <Text style={{ fontFamily: fonts.text, fontSize: 13, color: colors.muted, marginTop: 2 }}>{a.sub}</Text>
            </View>
            <Ionicons name="chevron-forward" size={18} color={colors.faint} />
          </Pressable>
        ))}
        <Pressable onPress={onClose} style={{ alignItems: 'center', paddingVertical: spacing(3) }}>
          <Text style={{ fontFamily: fonts.textSemiBold, color: colors.muted }}>Fermer</Text>
        </Pressable>
      </View>
    </Modal>
  );
}

/* Icône ronde « casque » qui ouvre la feuille de support. */
export function SupportButton({ shopName, style, floating }: { shopName?: string; style?: object; floating?: boolean }) {
  const [open, setOpen] = useState(false);
  const insets = useSafeAreaInsets();
  const pos = floating ? { position: 'absolute' as const, top: insets.top + spacing(3), right: spacing(5), zIndex: 2 } : null;
  return (
    <>
      <Pressable
        onPress={() => setOpen(true)}
        accessibilityRole="button"
        accessibilityLabel="Contacter le support"
        hitSlop={8}
        style={({ pressed }) => [
          {
            width: 44,
            height: 44,
            borderRadius: 22,
            backgroundColor: colors.card,
            alignItems: 'center',
            justifyContent: 'center',
            opacity: pressed ? 0.7 : 1,
            ...shadow.sm,
          },
          pos,
          style,
        ]}
      >
        <Ionicons name="headset-outline" size={22} color={colors.terracotta} />
      </Pressable>
      <SupportSheet visible={open} onClose={() => setOpen(false)} shopName={shopName} />
    </>
  );
}
