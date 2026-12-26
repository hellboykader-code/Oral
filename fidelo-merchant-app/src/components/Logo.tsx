import React from 'react';
import Svg, { Circle, Path } from 'react-native-svg';

/* Marque Fidelo (version « Cash ») : pastille verte, F noir dessiné à la
   main (mêmes tracés que le logo du site), point blanc. */
export function Logo({ size = 40 }: { size?: number }) {
  return (
    <Svg width={size} height={size} viewBox="0 0 32 32">
      <Circle cx={16} cy={16} r={15} fill="#00d64f" />
      <Path d="M11 8h11v3.6h-7v3.4h5v3.5h-5V24h-4z" fill="#000000" />
      <Circle cx={22} cy={16.8} r={2.1} fill="#ffffff" />
    </Svg>
  );
}
