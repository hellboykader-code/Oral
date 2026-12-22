import React, { useMemo } from 'react';
import { View } from 'react-native';
import Svg, { Path, Rect } from 'react-native-svg';
import qrcodeGen from 'qrcode-generator';

/* QR code dessiné en SVG (même bibliothèque que l'espace web : qrcode-generator,
   correction « M »). Toujours noir sur fond blanc + marge : lisible par
   n'importe quel appareil photo, y compris sur le thème sombre de l'app. */
export function QrCode({ value, size = 240 }: { value: string; size?: number }) {
  const { d, n } = useMemo(() => {
    const q = qrcodeGen(0, 'M');
    q.addData(value);
    q.make();
    const count = q.getModuleCount();
    let path = '';
    for (let r = 0; r < count; r++) {
      for (let c = 0; c < count; c++) {
        if (q.isDark(r, c)) path += `M${c} ${r}h1v1h-1z`;
      }
    }
    return { d: path, n: count };
  }, [value]);
  const m = 4; // zone de silence (4 modules)
  return (
    <View style={{ width: size, height: size, borderRadius: 20, overflow: 'hidden', backgroundColor: '#ffffff' }}>
      <Svg width={size} height={size} viewBox={`${-m} ${-m} ${n + 2 * m} ${n + 2 * m}`}>
        <Rect x={-m} y={-m} width={n + 2 * m} height={n + 2 * m} fill="#ffffff" />
        <Path d={d} fill="#000000" />
      </Svg>
    </View>
  );
}
