import { LinearGradient } from 'expo-linear-gradient';
import React from 'react';
import {
  ActivityIndicator,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  TextInputProps,
  View,
} from 'react-native';
import { colors, fonts, radius, shadow, spacing } from '../theme/theme';

export function Button({
  title,
  onPress,
  loading,
  disabled,
  variant = 'primary',
  style,
}: {
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
  variant?: 'primary' | 'secondary' | 'danger';
  style?: object;
}) {
  const isSecondary = variant === 'secondary';
  const isDanger = variant === 'danger';
  const inner = loading ? (
    <ActivityIndicator color={isSecondary ? colors.ink : colors.white} />
  ) : (
    <Text style={[styles.btnText, isSecondary && { color: colors.ink }]}>{title}</Text>
  );

  if (isSecondary) {
    return (
      <Pressable
        onPress={onPress}
        disabled={disabled || loading}
        style={({ pressed }) => [
          styles.btn,
          styles.btnSecondary,
          (disabled || loading) && { opacity: 0.55 },
          pressed && { transform: [{ scale: 0.98 }] },
          style,
        ]}
      >
        {inner}
      </Pressable>
    );
  }

  const gradientColors: [string, string] = isDanger
    ? [colors.danger, '#8c1d16']
    : [colors.terracottaLight, colors.terracottaDark];

  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || loading}
      style={({ pressed }) => [
        (disabled || loading) && { opacity: 0.55 },
        pressed && { transform: [{ scale: 0.98 }] },
        style,
      ]}
    >
      <LinearGradient colors={gradientColors} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={[styles.btn, shadow.button]}>
        {inner}
      </LinearGradient>
    </Pressable>
  );
}

export function Field(props: TextInputProps & { label?: string; containerStyle?: object }) {
  const { label, style, containerStyle, ...rest } = props;
  return (
    <View style={[{ marginBottom: spacing(3) }, containerStyle]}>
      {label ? <Text style={styles.label}>{label}</Text> : null}
      <TextInput
        placeholderTextColor={colors.faint}
        style={[styles.input, style]}
        {...rest}
      />
    </View>
  );
}

export function Card({ children, style }: { children?: React.ReactNode; style?: object }) {
  return <View style={[styles.card, shadow.sm, style]}>{children}</View>;
}

export function Screen({ children, style }: { children?: React.ReactNode; style?: object }) {
  return <View style={[styles.screen, style]}>{children}</View>;
}

export function Pill({ text, tone = 'ink' }: { text: string; tone?: 'ink' | 'green' | 'terracotta' }) {
  const bg = tone === 'green' ? '#e7efe3' : tone === 'terracotta' ? '#f6e3da' : '#ecece6';
  const fg = tone === 'green' ? colors.greenDark : tone === 'terracotta' ? colors.terracottaDark : colors.muted;
  return (
    <View style={[styles.pill, { backgroundColor: bg }]}>
      <Text style={[styles.pillText, { color: fg }]}>{text}</Text>
    </View>
  );
}

/* Titre de marque — Young Serif, comme chaque titre de section sur le site. */
export function Heading({ children, style, size = 'lg' }: { children: React.ReactNode; style?: object; size?: 'lg' | 'md' }) {
  return <Text style={[size === 'lg' ? styles.h1 : styles.h2, style]}>{children}</Text>;
}

const styles = StyleSheet.create({
  screen: {
    flex: 1,
    backgroundColor: colors.bg,
    padding: spacing(5),
  },
  card: {
    backgroundColor: colors.card,
    borderRadius: radius.md,
    padding: spacing(4),
    borderWidth: 1,
    borderColor: colors.line,
  },
  label: {
    fontFamily: fonts.textBold,
    fontSize: 12.5,
    color: colors.muted,
    marginBottom: spacing(1.5),
  },
  input: {
    borderWidth: 1.5,
    borderColor: colors.line,
    backgroundColor: colors.white,
    borderRadius: radius.sm,
    paddingVertical: spacing(3.25),
    paddingHorizontal: spacing(3.5),
    fontSize: 16,
    fontFamily: fonts.text,
    color: colors.ink,
  },
  btn: {
    paddingVertical: spacing(3.5),
    paddingHorizontal: spacing(5),
    borderRadius: radius.pill,
    alignItems: 'center',
    justifyContent: 'center',
  },
  btnSecondary: {
    backgroundColor: colors.bgSoft,
    borderWidth: 1.5,
    borderColor: colors.lineStrong,
  },
  btnText: {
    fontFamily: fonts.textBold,
    fontSize: 15,
    color: colors.white,
    letterSpacing: 0.1,
  },
  pill: {
    paddingVertical: 4,
    paddingHorizontal: 10,
    borderRadius: radius.pill,
    alignSelf: 'flex-start',
  },
  pillText: {
    fontFamily: fonts.textExtraBold,
    fontSize: 11,
  },
  h1: {
    fontFamily: fonts.serif,
    fontSize: 28,
    color: colors.ink,
    letterSpacing: -0.3,
  },
  h2: {
    fontFamily: fonts.serif,
    fontSize: 21,
    color: colors.ink,
    letterSpacing: -0.2,
  },
});
