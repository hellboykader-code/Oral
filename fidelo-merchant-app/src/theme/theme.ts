/* Fidelo — design « Cash » : fond noir, accent vert néon, police Outfit,
   gros chiffres, boutons en pilule. Validé par le propriétaire sur les
   20 maquettes (scratchpad cash/). Toutes les couleurs passent par ici. */
export const colors = {
  bg: '#000000',
  surface: '#1b1b1b',      // champs, boutons secondaires, boutons ronds
  card: '#111111',
  cardHi: '#161616',
  text: '#ffffff',
  muted: '#a3a3a3',
  faint: '#8a8a8a',
  placeholder: '#8a8a8a',
  line: '#1c1c1c',
  track: '#2a2a2a',        // pastilles / barres vides
  accent: '#00d64f',
  accentInk: '#000000',    // texte posé sur l'accent
  accentDim: '#004d1b',
  danger: '#ff5a4f',
  white: '#ffffff',
  black: '#000000',
  whatsapp: '#25D366',
};

export const spacing = (n: number) => n * 4;

export const radius = {
  sm: 14,
  md: 22,
  lg: 30,
  pill: 999,
};

export const fonts = {
  regular: 'Outfit_400Regular',
  medium: 'Outfit_500Medium',
  semibold: 'Outfit_600SemiBold',
  bold: 'Outfit_700Bold',
  extrabold: 'Outfit_800ExtraBold',
};

/* Échelle typographique : titres très serrés, chiffres monumentaux. */
export const type = {
  hero: { fontFamily: fonts.bold, fontSize: 42, lineHeight: 44, letterSpacing: -1.8, color: colors.text },
  title: { fontFamily: fonts.bold, fontSize: 30, lineHeight: 34, letterSpacing: -1.1, color: colors.text },
  body: { fontFamily: fonts.regular, fontSize: 17, lineHeight: 24, color: colors.muted },
  label: { fontFamily: fonts.medium, fontSize: 12.5, letterSpacing: 1.5, color: colors.muted, textTransform: 'uppercase' as const },
  rowTitle: { fontFamily: fonts.semibold, fontSize: 17.5, letterSpacing: -0.3, color: colors.text },
  rowSub: { fontFamily: fonts.regular, fontSize: 14, color: colors.muted },
};
