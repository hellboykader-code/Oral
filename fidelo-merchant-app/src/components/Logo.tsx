import React from 'react';
import Svg, { Circle, Path, Rect } from 'react-native-svg';

/* Marque Fidelo exacte, reprise du SVG du site (accueil.php) : carré vert
   arrondi, "F" blanc dessiné à la main, pastille pêche — pas un glyphe
   d'icône générique. */
export function Logo({ size = 40 }: { size?: number }) {
  return (
    <Svg width={size} height={size} viewBox="0 0 32 32">
      <Rect x={1} y={1} width={30} height={30} rx={15} fill="#5f7d52" />
      <Path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#fff8ee" />
      <Circle cx={22} cy={16.8} r={2.1} fill="#e8a27c" />
    </Svg>
  );
}
