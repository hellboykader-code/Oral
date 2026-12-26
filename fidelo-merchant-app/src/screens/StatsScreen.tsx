import { useFocusEffect } from '@react-navigation/native';
import { File, Paths } from 'expo-file-system';
import * as Sharing from 'expo-sharing';
import { clearExports } from '../storage/exports';
import React, { useCallback, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import Svg, { Line, Path, Text as SvgText } from 'react-native-svg';
import * as api from '../api/client';
import { useAuth } from '../context/AuthContext';
import { Avatar, Button, Empty, Label, Message, NavBar, Screen, Sub, Title } from '../components/ui';
import { colors, fonts, radius, spacing } from '../theme/theme';

/* Statistiques (parité avec l'onglet Stats de l'espace web) : points des
   8 derniers jours, clients actifs, segments, top 5, export CSV. */
const SEG: { k: 'champions' | 'fideles' | 'nouveaux' | 'endormis'; label: string; color: string }[] = [
  { k: 'champions', label: 'Champions', color: '#f5c518' },
  { k: 'fideles', label: 'Fidèles', color: colors.accent },
  { k: 'nouveaux', label: 'Nouveaux', color: '#7fe3a8' },
  { k: 'endormis', label: 'Endormis', color: '#ff9f43' },
];

function Chart({ pts, xl }: { pts: number[]; xl: string[] }) {
  const W = 340;
  const H = 170;
  const PL = 30;
  const PR = 8;
  const PT = 10;
  const PB = 24;
  const n = pts.length;
  const max = Math.max(5, Math.ceil(Math.max(...pts, 0) / 5) * 5);
  const x = (i: number) => PL + i * ((W - PL - PR) / (n - 1 || 1));
  const y = (v: number) => H - PB - (v / max) * (H - PB - PT);
  const line = pts.map((v, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(v).toFixed(1)}`).join(' ');
  const area = `M${x(0)} ${H - PB} ` + pts.map((v, i) => `L${x(i).toFixed(1)} ${y(v).toFixed(1)}`).join(' ') + ` L${x(n - 1)} ${H - PB} Z`;
  return (
    <Svg width="100%" height={H} viewBox={`0 0 ${W} ${H}`}>
      {[0, 0.5, 1].map((f) => {
        const yy = H - PB - f * (H - PB - PT);
        return (
          <React.Fragment key={f}>
            <Line x1={PL} x2={W - PR} y1={yy} y2={yy} stroke={colors.line} strokeWidth={1} />
            <SvgText x={PL - 6} y={yy + 4} fontSize={10} fill={colors.faint} textAnchor="end">
              {String(Math.round(max * f))}
            </SvgText>
          </React.Fragment>
        );
      })}
      <Path d={area} fill={colors.accent} opacity={0.15} />
      <Path d={line} stroke={colors.accent} strokeWidth={2.5} fill="none" strokeLinejoin="round" />
      {xl.map((l, i) =>
        i % 2 === 1 || i === n - 1 ? (
          <SvgText key={l} x={x(i)} y={H - 6} fontSize={10} fill={colors.faint} textAnchor="middle">
            {l}
          </SvgText>
        ) : null
      )}
    </Svg>
  );
}

export default function StatsScreen() {
  const { shop } = useAuth();
  const [data, setData] = useState<api.StatsResult | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [exporting, setExporting] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);

  useFocusEffect(
    useCallback(() => {
      void (async () => {
        const r = await api.getStats();
        if (r.ok) {
          setData(r);
          setErr(null);
        } else setErr(api.errorText(r));
      })();
    }, [])
  );

  const doExport = async () => {
    setExporting(true);
    setMsg(null);
    const r = await api.exportCsv();
    if (!r.ok) {
      setExporting(false);
      setMsg({ ok: false, text: 'Export impossible pour le moment. Réessayez.' });
      return;
    }
    try {
      const safe = String(shop?.name ?? 'fidelo').replace(/[^A-Za-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'fidelo';
      clearExports();
      const file = new File(Paths.cache, `clients-${safe}-${new Date().toISOString().slice(0, 10)}.csv`);
      file.create();
      file.write(r.csv);
      if (await Sharing.isAvailableAsync()) {
        await Sharing.shareAsync(file.uri, { mimeType: 'text/csv', dialogTitle: 'Exporter mes clients', UTI: 'public.comma-separated-values-text' });
      } else setMsg({ ok: false, text: 'Le partage de fichiers n’est pas disponible sur cet appareil.' });
    } catch {
      setMsg({ ok: false, text: 'Export impossible pour le moment. Réessayez.' });
    }
    setExporting(false);
  };

  const seg = data?.seg;
  const segTotal = seg ? SEG.reduce((a, s) => a + (seg[s.k] ?? 0), 0) : 0;

  return (
    <Screen scroll>
      <NavBar />
      <Title size="title">Statistiques</Title>
      <Sub>L’activité de votre carte de fidélité.</Sub>

      {err ? <Empty text={err} /> : null}
      {!data && !err ? <ActivityIndicator color={colors.accent} style={{ marginTop: spacing(10) }} /> : null}

      {data ? (
        <>
          <View style={{ flexDirection: 'row', gap: spacing(3), paddingHorizontal: spacing(6), marginTop: spacing(6) }}>
            <View style={{ flex: 1, backgroundColor: colors.accent, borderRadius: radius.md, padding: spacing(4) }}>
              <Text style={{ fontFamily: fonts.bold, fontSize: 34, letterSpacing: -1, color: colors.accentInk }}>{data.active}</Text>
              <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.accentInk }}>actifs (30 jours)</Text>
            </View>
            <View style={{ flex: 1, backgroundColor: colors.card, borderRadius: radius.md, padding: spacing(4) }}>
              <Text style={{ fontFamily: fonts.bold, fontSize: 34, letterSpacing: -1, color: colors.text }}>{data.nClients}</Text>
              <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted }}>clients au total</Text>
            </View>
          </View>

          {data.series ? (
            <>
              <Label style={{ marginTop: spacing(7) }}>Points donnés · 8 derniers jours</Label>
              <View style={{ marginHorizontal: spacing(6), backgroundColor: colors.card, borderRadius: radius.md, padding: spacing(3) }}>
                <Chart pts={data.series.pts} xl={data.series.xl} />
              </View>
            </>
          ) : null}

          {seg ? (
            <>
              <Label style={{ marginTop: spacing(7) }}>Vos clients</Label>
              <View style={{ flexDirection: 'row', height: 12, borderRadius: 6, overflow: 'hidden', marginHorizontal: spacing(6), backgroundColor: colors.card }}>
                {SEG.map((s) => (
                  <View key={s.k} style={{ flex: segTotal ? (seg[s.k] ?? 0) : 0.001, backgroundColor: s.color }} />
                ))}
              </View>
              <View style={{ paddingHorizontal: spacing(6), marginTop: spacing(3), gap: spacing(2) }}>
                {SEG.map((s) => (
                  <View key={s.k} style={{ flexDirection: 'row', alignItems: 'center', gap: spacing(2.5) }}>
                    <View style={{ width: 10, height: 10, borderRadius: 5, backgroundColor: s.color }} />
                    <Text style={{ flex: 1, fontFamily: fonts.medium, fontSize: 15, color: colors.text }}>{s.label}</Text>
                    <Text style={{ fontFamily: fonts.bold, fontSize: 15, color: colors.text }}>{seg[s.k] ?? 0}</Text>
                  </View>
                ))}
              </View>
            </>
          ) : null}

          <Label style={{ marginTop: spacing(7) }}>Meilleurs clients</Label>
          {(data.top ?? []).length === 0 ? (
            <Empty text="Pas encore de clients." />
          ) : (
            (data.top ?? []).map((c, i) => (
              <View key={`${c.name}-${i}`} style={{ flexDirection: 'row', alignItems: 'center', gap: spacing(3), marginHorizontal: spacing(6), paddingVertical: spacing(3), borderBottomWidth: 1, borderBottomColor: colors.line }}>
                <Text style={{ width: 24, fontFamily: fonts.bold, fontSize: 17, color: i < 3 ? colors.accent : colors.muted }}>{i + 1}</Text>
                <Avatar name={c.name} size={40} />
                <View style={{ flex: 1 }}>
                  <Text style={{ fontFamily: fonts.semibold, fontSize: 16, color: colors.text }} numberOfLines={1}>
                    {c.name}
                  </Text>
                  <Text style={{ fontFamily: fonts.regular, fontSize: 13, color: colors.muted }}>{`${c.visits} visite${c.visits > 1 ? 's' : ''}`}</Text>
                </View>
                <Text style={{ fontFamily: fonts.bold, fontSize: 17, color: colors.text }}>{`${c.points} pts`}</Text>
              </View>
            ))
          )}

          <Label style={{ marginTop: spacing(7) }}>Export</Label>
          <Sub>Fichier tableur (CSV) de tous vos clients : nom, téléphone, points, visites, dates.</Sub>
          <View style={{ paddingHorizontal: spacing(6), marginTop: spacing(3) }}>
            <Button title="Exporter mes clients" icon="download-outline" variant="secondary" onPress={doExport} loading={exporting} />
          </View>
          <Message text={msg?.text} ok={msg?.ok} />
        </>
      ) : null}
    </Screen>
  );
}
