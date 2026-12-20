/* Scène 1 — le crochet : un client sort de chez vous… et entre en face. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { C, EASE_IN, FONT, ip } from "../theme";

const Boutique: React.FC<{
  x: number;
  label: string;
  color: string;
  lit: number;
}> = ({ x, label, color, lit }) => (
  <div
    style={{
      position: "absolute",
      left: x,
      top: 1080,
      width: 400,
      height: 470,
    }}
  >
    {/* store (auvent) */}
    <div
      style={{
        height: 90,
        borderRadius: "28px 28px 0 0",
        background: `repeating-linear-gradient(90deg, ${color} 0 50px, ${C.surface} 50px 100px)`,
      }}
    />
    <div
      style={{
        height: 380,
        background: C.card,
        border: `3px solid ${C.surface}`,
        borderTop: "none",
        position: "relative",
      }}
    >
      <div
        style={{
          position: "absolute",
          top: 26,
          left: 0,
          right: 0,
          textAlign: "center",
          fontFamily: FONT,
          fontWeight: 700,
          fontSize: 40,
          letterSpacing: 4,
          color,
        }}
      >
        {label}
      </div>
      {/* porte */}
      <div
        style={{
          position: "absolute",
          bottom: 0,
          left: 125,
          width: 150,
          height: 230,
          borderRadius: "75px 75px 0 0",
          background: `rgba(255,255,255,${0.06 + lit * 0.5})`,
          border: `3px solid ${C.track}`,
          borderBottom: "none",
        }}
      />
    </div>
  </div>
);

const Client: React.FC<{ x: number; opacity: number; bob: number }> = ({
  x,
  opacity,
  bob,
}) => (
  <div
    style={{
      position: "absolute",
      left: x,
      top: 1330 + bob,
      width: 90,
      height: 220,
      opacity,
    }}
  >
    <div
      style={{
        width: 70,
        height: 70,
        borderRadius: 35,
        background: C.text,
        margin: "0 auto",
      }}
    />
    <div
      style={{
        width: 90,
        height: 140,
        marginTop: 10,
        borderRadius: "45px 45px 12px 12px",
        background: C.text,
      }}
    />
    {/* sac de courses */}
    <div
      style={{
        position: "absolute",
        right: -34,
        top: 120,
        width: 44,
        height: 54,
        borderRadius: 8,
        background: C.paper,
      }}
    />
  </div>
);

export const Hook: React.FC = () => {
  const f = useCurrentFrame();
  // le client marche de la porte gauche (x≈205) à la porte droite (x≈755)
  const x = ip(f, [22, 78], [205, 760], (t) => t);
  const bob = Math.abs(Math.sin(f / 3.2)) * -14 * (f > 22 && f < 78 ? 1 : 0);
  const opacity = ip(f, [8, 20], [0, 1]) * ip(f, [80, 92], [1, 0], EASE_IN);

  return (
    <AbsoluteFill style={{ background: C.bg, fontFamily: FONT }}>
      <div style={{ position: "absolute", top: 250, left: 90, right: 90 }}>
        <div
          style={{
            fontSize: 96,
            fontWeight: 700,
            color: C.text,
            lineHeight: 1.05,
            opacity: ip(f, [0, 10], [0, 1]),
            translate: `0px ${ip(f, [0, 14], [40, 0])}px`,
          }}
        >
          Ce client,
        </div>
        <div
          style={{
            fontSize: 96,
            fontWeight: 700,
            color: C.text,
            lineHeight: 1.05,
            marginTop: 14,
            opacity: ip(f, [34, 46], [0, 1]),
            translate: `0px ${ip(f, [34, 50], [40, 0])}px`,
          }}
        >
          vous ne le reverrez <span style={{ color: C.danger }}>jamais.</span>
        </div>
      </div>

      <Boutique x={40} label="VOUS" color={C.muted} lit={0} />
      <Boutique
        x={640}
        label="EN FACE"
        color={C.text}
        lit={ip(f, [70, 90], [0, 1])}
      />
      <div
        style={{
          position: "absolute",
          top: 1550,
          left: 0,
          right: 0,
          height: 3,
          background: C.surface,
        }}
      />
      <Client x={x} opacity={opacity} bob={bob} />

      <Sequence from={34} durationInFrames={20}>
        <Audio src={staticFile("sfx/whoosh.wav")} volume={0.5} />
      </Sequence>
    </AbsoluteFill>
  );
};
