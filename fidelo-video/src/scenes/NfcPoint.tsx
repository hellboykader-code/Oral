/* Avantage — badge NFC « Point » : le commerçant le sort, touche, le range. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { BOUNCE, C, EASE_IN, FONT, SPRING, ip } from "../theme";
import { Appui, BadgeNfc, EnTete, Ondes, Telephone, Vert } from "../ui";

const TOUCHE = 44;

export const NfcPoint: React.FC = () => {
  const f = useCurrentFrame();
  // le badge sort de sous le comptoir (bas), monte jusqu'au téléphone, puis redescend
  const by =
    ip(f, [8, TOUCHE], [1950, 1180], SPRING) +
    ip(f, [TOUCHE + 40, TOUCHE + 70], [0, 800], EASE_IN);
  const point = ip(f, [TOUCHE + 2, TOUCHE + 10], [0, 1]);
  return (
    <AbsoluteFill style={{ background: C.bg, fontFamily: FONT }}>
      <EnTete f={f}>
        Un achat ? <Vert>+1 point en un geste.</Vert>
      </EnTete>
      <Telephone x={320} y={470} w={440}>
        <AbsoluteFill
          style={{
            background: "#050505",
            alignItems: "center",
            justifyContent: "center",
          }}
        >
          <div style={{ fontSize: 30, color: C.muted, letterSpacing: 3 }}>
            MA CARTE
          </div>
          <div
            style={{
              fontSize: 110,
              fontWeight: 800,
              color: C.text,
              marginTop: 10,
            }}
          >
            {f < TOUCHE + 4 ? 7 : 8}
          </div>
          <div style={{ fontSize: 30, color: C.muted }}>points sur 10</div>
        </AbsoluteFill>
        <AbsoluteFill
          style={{
            background: C.accent,
            alignItems: "center",
            justifyContent: "center",
            opacity: point,
          }}
        >
          <div
            style={{
              fontSize: 110,
              fontWeight: 800,
              color: "#000",
              letterSpacing: -3,
              scale: ip(f, [TOUCHE + 2, TOUCHE + 18], [0.6, 1], BOUNCE),
            }}
          >
            +1 point
          </div>
          <div
            style={{
              fontSize: 34,
              fontWeight: 700,
              color: "#000",
              opacity: 0.75,
            }}
          >
            8 / 10 · Sarah
          </div>
        </AbsoluteFill>
      </Telephone>
      <BadgeNfc
        label="POINT"
        sous="Fidelo · commerçant"
        fond="#111"
        encre={C.accent}
        style={{
          position: "absolute",
          left: 390,
          top: by,
          border: `4px solid ${C.accent}`,
        }}
      />
      <Ondes f={f} from={TOUCHE} x={540} y={1330} />
      {/* comptoir devant le badge rangé */}
      <div
        style={{
          position: "absolute",
          left: 0,
          right: 0,
          top: 1600,
          height: 320,
          background: "#0d0d0d",
          borderTop: `4px solid ${C.surface}`,
        }}
      />
      <Appui f={f} from={TOUCHE + 44}>
        Puis le badge retourne sous le comptoir.
      </Appui>
      <Sequence from={TOUCHE} durationInFrames={60}>
        <Audio src={staticFile("sfx/ding.wav")} volume={0.4} />
      </Sequence>
      <Sequence from={TOUCHE + 40} durationInFrames={20}>
        <Audio src={staticFile("sfx/whoosh.wav")} volume={0.35} />
      </Sequence>
    </AbsoluteFill>
  );
};
