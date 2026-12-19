/* Palette Fidelo (design v3-light du site : crème / terracotta / vert,
   métaphore de culture — vérifiée dans accueil.php). */
export const colors = {
  bg: '#f3e7d3',
  bgSoft: '#fbf6ec',
  card: '#fffdf8',
  ink: '#1f2a1c',
  muted: '#5d6152',
  faint: '#8a8f7c',
  line: 'rgba(31,42,28,0.12)',
  lineStrong: 'rgba(31,42,28,0.22)',
  terracotta: '#c4532d',
  terracottaDark: '#a8431f',
  terracottaLight: '#e07a4f',
  green: '#5f7d52',
  greenDark: '#45603a',
  peach: '#e8a27c',
  danger: '#b3261e',
  white: '#ffffff',
};

export const spacing = (n: number) => n * 4;

export const radius = {
  sm: 12,
  md: 18,
  lg: 26,
  pill: 999,
};

/* Typographie Fidelo : Young Serif pour les titres (chaleur, signature de
   marque), Figtree pour le texte — exactement la paire utilisée sur le site
   (accueil.php). C'est ce qui évite le look "app générée" : pas de police
   système par défaut. */
export const fonts = {
  serif: 'YoungSerif_400Regular',
  text: 'Figtree_400Regular',
  textMedium: 'Figtree_500Medium',
  textSemiBold: 'Figtree_600SemiBold',
  textBold: 'Figtree_700Bold',
  textExtraBold: 'Figtree_800ExtraBold',
};

export const shadow = {
  sm: {
    shadowColor: '#2b2110',
    shadowOpacity: 0.08,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 3 },
    elevation: 2,
  },
  md: {
    shadowColor: '#2b2110',
    shadowOpacity: 0.12,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 5,
  },
  button: {
    shadowColor: colors.terracottaDark,
    shadowOpacity: 0.3,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: 7 },
    elevation: 6,
  },
};
