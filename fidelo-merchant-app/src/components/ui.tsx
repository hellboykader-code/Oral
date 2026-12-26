import { Ionicons } from '@expo/vector-icons';
import { useNavigation } from '@react-navigation/native';
import React, { useState } from 'react';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  TextInput,
  TextInputProps,
  View,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { colors, fonts, radius, spacing, type } from '../theme/theme';

export type IconName = keyof typeof Ionicons.glyphMap;

export function Icon({ name, size = 24, color = colors.text }: { name: IconName; size?: number; color?: string }) {
  return <Ionicons name={name} size={size} color={color} />;
}

export function initials(name?: string | null): string {
  const parts = (name ?? '').trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return '?';
  const a = parts[0][0] ?? '';
  const b = parts.length > 1 ? parts[parts.length - 1][0] : parts[0][1] ?? '';
  return (a + b).toUpperCase();
}

/* ---------------- Mise en page ---------------- */

/* Écran plein noir qui respecte les zones système (encoche, barre d'état,
   barre de gestes) — indispensable en edge-to-edge sur Android 15+.
   `scroll` : contenu défilant ; `dock` : boutons collés en bas. */
export function Screen({
  children,
  scroll,
  dock,
  bg = colors.bg,
  padTop = true,
  tabBar = false,
  refreshControl,
  style,
}: {
  children?: React.ReactNode;
  scroll?: boolean;
  dock?: React.ReactNode;
  bg?: string;
  padTop?: boolean;
  tabBar?: boolean;
  refreshControl?: React.ComponentProps<typeof ScrollView>['refreshControl'];
  style?: object;
}) {
  const insets = useSafeAreaInsets();
  const bottomPad = tabBar ? spacing(6) : Math.max(insets.bottom, spacing(3)) + spacing(3);
  const body = scroll ? (
    <ScrollView
      style={{ flex: 1 }}
      contentContainerStyle={[{ paddingBottom: dock ? spacing(4) : bottomPad }, style]}
      keyboardShouldPersistTaps="handled"
      showsVerticalScrollIndicator={false}
      refreshControl={refreshControl}
    >
      {children}
    </ScrollView>
  ) : (
    <View style={[{ flex: 1 }, style]}>{children}</View>
  );
  return (
    <KeyboardAvoidingView
      style={{ flex: 1, backgroundColor: bg, paddingTop: padTop ? insets.top : 0 }}
      behavior={Platform.OS === 'ios' ? 'padding' : undefined}
    >
      {body}
      {dock ? <View style={{ paddingHorizontal: spacing(6), paddingTop: spacing(2), paddingBottom: bottomPad, gap: spacing(2.5) }}>{dock}</View> : null}
    </KeyboardAvoidingView>
  );
}

export function RoundButton({
  icon,
  onPress,
  variant = 'dark',
  size = 46,
  label,
}: {
  icon: IconName;
  onPress?: () => void;
  variant?: 'dark' | 'accent' | 'black';
  size?: number;
  label: string;
}) {
  const bg = variant === 'accent' ? colors.accent : variant === 'black' ? colors.black : colors.surface;
  const fg = variant === 'accent' ? colors.accentInk : variant === 'black' ? colors.accent : colors.text;
  return (
    <Pressable
      onPress={onPress}
      hitSlop={8}
      accessibilityRole="button"
      accessibilityLabel={label}
      style={({ pressed }) => ({
        width: size,
        height: size,
        borderRadius: size / 2,
        backgroundColor: bg,
        alignItems: 'center',
        justifyContent: 'center',
        opacity: pressed ? 0.7 : 1,
      })}
    >
      <Icon name={icon} size={Math.round(size * 0.48)} color={fg} />
    </Pressable>
  );
}

/* Barre du haut des écrans secondaires : rond retour/fermer + actions. */
export function NavBar({ left = 'back', right, onLeft }: { left?: 'back' | 'close' | null; right?: React.ReactNode; onLeft?: () => void }) {
  const navigation = useNavigation();
  return (
    <View style={styles.nav}>
      {left ? (
        <RoundButton
          icon={left === 'back' ? 'arrow-back' : 'close'}
          label={left === 'back' ? 'Retour' : 'Fermer'}
          onPress={onLeft ?? (() => navigation.goBack())}
        />
      ) : (
        <View />
      )}
      <View style={{ flexDirection: 'row', gap: spacing(2.5) }}>{right}</View>
    </View>
  );
}

export function Title({ children, size = 'hero', style }: { children: React.ReactNode; size?: 'hero' | 'title'; style?: object }) {
  return <Text style={[size === 'hero' ? type.hero : type.title, { paddingHorizontal: spacing(6) }, style]}>{children}</Text>;
}

export function Sub({ children, style }: { children: React.ReactNode; style?: object }) {
  return <Text style={[type.body, { paddingHorizontal: spacing(6), marginTop: spacing(2) }, style]}>{children}</Text>;
}

export function Label({ children, style }: { children: React.ReactNode; style?: object }) {
  return <Text style={[type.label, { paddingHorizontal: spacing(6), marginTop: spacing(6), marginBottom: spacing(1.5) }, style]}>{children}</Text>;
}

/* ---------------- Boutons ---------------- */

type BtnVariant = 'primary' | 'secondary' | 'white' | 'black' | 'ghost' | 'danger';

export function Button({
  title,
  onPress,
  loading,
  disabled,
  variant = 'primary',
  icon,
  size = 'lg',
  style,
}: {
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
  variant?: BtnVariant;
  icon?: IconName;
  size?: 'lg' | 'md';
  style?: object;
}) {
  const bg: Record<BtnVariant, string> = {
    primary: colors.accent,
    secondary: colors.surface,
    white: colors.white,
    black: colors.black,
    ghost: 'transparent',
    danger: colors.surface,
  };
  const fg: Record<BtnVariant, string> = {
    primary: colors.accentInk,
    secondary: colors.text,
    white: colors.black,
    black: colors.white,
    ghost: colors.text,
    danger: colors.danger,
  };
  const h = size === 'lg' ? 64 : 54;
  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || loading}
      accessibilityRole="button"
      style={({ pressed }) => [
        {
          height: h,
          borderRadius: h / 2,
          backgroundColor: bg[variant],
          flexDirection: 'row',
          alignItems: 'center',
          justifyContent: 'center',
          gap: spacing(2.5),
          paddingHorizontal: spacing(5),
          opacity: disabled ? 0.4 : 1,
        },
        pressed && { transform: [{ scale: 0.98 }], opacity: 0.85 },
        style,
      ]}
    >
      {loading ? (
        <ActivityIndicator color={fg[variant]} />
      ) : (
        <>
          {icon ? <Icon name={icon} size={size === 'lg' ? 22 : 20} color={fg[variant]} /> : null}
          <Text
            numberOfLines={1}
            style={{ fontFamily: variant === 'ghost' ? fonts.semibold : fonts.bold, fontSize: size === 'lg' ? 19 : 17, letterSpacing: -0.3, color: fg[variant] }}
          >
            {title}
          </Text>
        </>
      )}
    </Pressable>
  );
}

/* ---------------- Champs ---------------- */

export function Field(
  props: TextInputProps & { label?: string; hint?: string; right?: React.ReactNode; containerStyle?: object; flush?: boolean }
) {
  const { label, hint, right, containerStyle, style, multiline, flush, onFocus, onBlur, ...rest } = props;
  const [focus, setFocus] = useState(false);
  return (
    <View style={[{ marginTop: spacing(3.5), marginHorizontal: flush ? 0 : spacing(6) }, containerStyle]}>
      {label ? <Text style={[type.label, { marginBottom: spacing(2), paddingLeft: 4 }]}>{label}</Text> : null}
      <View
        style={{
          minHeight: multiline ? 120 : 62,
          borderRadius: radius.md,
          backgroundColor: focus ? colors.bg : colors.surface,
          borderWidth: 2,
          borderColor: focus ? colors.accent : colors.surface,
          flexDirection: 'row',
          alignItems: multiline ? 'flex-start' : 'center',
          paddingHorizontal: spacing(5),
        }}
      >
        <TextInput
          placeholderTextColor={colors.placeholder}
          selectionColor={colors.accent}
          cursorColor={colors.accent}
          multiline={multiline}
          onFocus={(e) => {
            setFocus(true);
            onFocus?.(e);
          }}
          onBlur={(e) => {
            setFocus(false);
            onBlur?.(e);
          }}
          style={[
            {
              flex: 1,
              fontFamily: fonts.medium,
              fontSize: 18,
              color: colors.text,
              paddingVertical: multiline ? spacing(4) : spacing(4),
              textAlignVertical: multiline ? 'top' : 'center',
              minHeight: multiline ? 116 : undefined,
            },
            style,
          ]}
          {...rest}
        />
        {right}
      </View>
      {hint ? <Text style={{ fontFamily: fonts.regular, fontSize: 13.5, color: colors.muted, marginTop: spacing(2), paddingLeft: 4 }}>{hint}</Text> : null}
    </View>
  );
}

/* ---------------- Blocs ---------------- */

export function Card({ children, style }: { children?: React.ReactNode; style?: object }) {
  return <View style={[styles.card, style]}>{children}</View>;
}

export function Row({
  icon,
  title,
  sub,
  right,
  onPress,
  chevron = true,
  danger,
  last,
  leading,
}: {
  icon?: IconName;
  title: string;
  sub?: string;
  right?: React.ReactNode;
  onPress?: () => void;
  chevron?: boolean;
  danger?: boolean;
  last?: boolean;
  leading?: React.ReactNode;
}) {
  const content = (
    <View style={[styles.row, last && { borderBottomWidth: 0 }]}>
      {leading ??
        (icon ? (
          <View style={styles.rowIcon}>
            <Icon name={icon} size={21} color={danger ? colors.danger : colors.text} />
          </View>
        ) : null)}
      <View style={{ flex: 1, minWidth: 0 }}>
        <Text style={[type.rowTitle, danger && { color: colors.danger }]} numberOfLines={1}>
          {title}
        </Text>
        {sub ? (
          <Text style={[type.rowSub, { marginTop: 2 }]} numberOfLines={2}>
            {sub}
          </Text>
        ) : null}
      </View>
      {right ?? (onPress && chevron ? <Icon name="chevron-forward" size={20} color={colors.faint} /> : null)}
    </View>
  );
  if (!onPress) return content;
  return (
    <Pressable onPress={onPress} style={({ pressed }) => ({ opacity: pressed ? 0.6 : 1 })}>
      {content}
    </Pressable>
  );
}

export function Avatar({ name, size = 46, accent }: { name?: string | null; size?: number; accent?: boolean }) {
  return (
    <View
      style={{
        width: size,
        height: size,
        borderRadius: size / 2,
        backgroundColor: accent ? colors.accent : colors.surface,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Text style={{ fontFamily: fonts.bold, fontSize: size * 0.35, color: accent ? colors.accentInk : colors.accent }}>{initials(name)}</Text>
    </View>
  );
}

export function Chip({ label, count, selected, onPress }: { label: string; count?: number; selected?: boolean; onPress?: () => void }) {
  return (
    <Pressable
      onPress={onPress}
      style={({ pressed }) => ({
        height: 42,
        paddingHorizontal: spacing(4.5),
        borderRadius: 21,
        backgroundColor: selected ? colors.accent : colors.surface,
        flexDirection: 'row',
        alignItems: 'center',
        gap: 6,
        opacity: pressed ? 0.75 : 1,
      })}
    >
      <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: selected ? colors.accentInk : colors.text }}>{label}</Text>
      {count !== undefined ? (
        <Text style={{ fontFamily: fonts.medium, fontSize: 16, color: selected ? colors.accentDim : colors.muted }}>{count}</Text>
      ) : null}
    </Pressable>
  );
}

export function Pill({ text, tone = 'accent' }: { text: string; tone?: 'accent' | 'dark' | 'black' }) {
  const bg = tone === 'accent' ? colors.accent : tone === 'black' ? colors.black : colors.surface;
  const fg = tone === 'accent' ? colors.accentInk : tone === 'black' ? colors.accent : colors.text;
  return (
    <View style={{ backgroundColor: bg, borderRadius: radius.pill, paddingVertical: 6, paddingHorizontal: 13, alignSelf: 'flex-start' }}>
      <Text style={{ fontFamily: fonts.bold, fontSize: 14, color: fg }}>{text}</Text>
    </View>
  );
}

export function Toggle({ value, onValueChange }: { value: boolean; onValueChange: (v: boolean) => void }) {
  return (
    <Switch
      value={value}
      onValueChange={onValueChange}
      trackColor={{ false: colors.track, true: colors.accent }}
      thumbColor={colors.white}
      ios_backgroundColor={colors.track}
    />
  );
}

/* Progression vers la prochaine récompense : pastilles jusqu'à 12, barre au-delà. */
export function Progress({ value, target, dark }: { value: number; target: number; dark?: boolean }) {
  const t = Math.max(1, target);
  const v = Math.max(0, Math.min(value, t));
  const on = colors.accent;
  const off = dark ? '#222222' : colors.track;
  if (t <= 12) {
    return (
      <View style={{ flexDirection: 'row', gap: 6 }}>
        {Array.from({ length: t }, (_, i) => (
          <View key={i} style={{ flex: 1, aspectRatio: 1, maxWidth: 30, borderRadius: 999, backgroundColor: i < v ? on : off }} />
        ))}
      </View>
    );
  }
  return (
    <View style={{ height: 12, borderRadius: 6, backgroundColor: off, overflow: 'hidden' }}>
      <View style={{ width: `${(v / t) * 100}%`, height: '100%', borderRadius: 6, backgroundColor: on }} />
    </View>
  );
}

export function Empty({ text }: { text: string }) {
  return <Text style={{ fontFamily: fonts.regular, fontSize: 16, color: colors.muted, textAlign: 'center', marginTop: spacing(10), paddingHorizontal: spacing(8) }}>{text}</Text>;
}

export function Message({ text, ok }: { text: string | null | undefined; ok?: boolean }) {
  if (!text) return null;
  return (
    <Text style={{ fontFamily: fonts.semibold, fontSize: 14.5, color: ok ? colors.accent : colors.danger, marginTop: spacing(3), paddingHorizontal: spacing(6) }}>
      {text}
    </Text>
  );
}

export function BigNumber({ value, size = 130, color = colors.text, style }: { value: React.ReactNode; size?: number; color?: string; style?: object }) {
  return (
    <Text
      adjustsFontSizeToFit
      numberOfLines={1}
      style={[{ fontFamily: fonts.bold, fontSize: size, lineHeight: size * 1.02, letterSpacing: -size * 0.06, color, includeFontPadding: false }, style]}
    >
      {value}
    </Text>
  );
}

const styles = StyleSheet.create({
  nav: {
    height: 60,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: spacing(6),
  },
  card: {
    backgroundColor: colors.card,
    borderRadius: radius.lg,
    padding: spacing(5),
    marginHorizontal: spacing(6),
  },
  row: {
    marginHorizontal: spacing(6),
    paddingVertical: spacing(3.75),
    borderBottomWidth: 1,
    borderBottomColor: colors.line,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing(3.5),
  },
  rowIcon: {
    width: 46,
    height: 46,
    borderRadius: 23,
    backgroundColor: colors.surface,
    alignItems: 'center',
    justifyContent: 'center',
  },
});
