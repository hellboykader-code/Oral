/* Scène 2 — le problème : tous les commerces, même histoire ; la carte papier se perd. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { C, EASE_IN, FONT, ip } from "../theme";

const METIERS = [
  "Boulangerie.",
  "Boucherie.",
  "Restaurant.",
  "Coiffeur.",
  "Épicerie.",
];
const PAS = 18; // images par métier

const CartePapier: React.FC<{ f: number }> = ({ f }) => {
  const chute = ip(f, [128, 160], [0, 1], EASE_IN);
  return (
    <div
      style={{
        position: "absolute",
        left: 190,
        top: 980,
        width: 700,
        height: 420,
        borderRadius: 26,
        background: C.paper,
        padding: 44,
        boxSizing: "border-box",
        opacity: ip(f, [92, 104], [0, 1]) * (1 - chute),
        translate: `${ip(f, [92, 110], [-120, 0])}px ${ip(f, [92, 110], [60, 0]) + chute * 700}px`,
        rotate: `${ip(f, [92, 110], [-14, -4]) + chute * 38}deg`,
        boxShadow: "0 30px 60px rgba(0,0,0,.5)",
      }}
    >
      <div
        style={{
          fontFamily: FONT,
          fontWeight: 700,
          fontSize: 44,
          color: "#3d3326",
        }}
      >
        CARTE DE FIDÉLITÉ
      </div>
      <div
        style={{
          fontFamily: FONT,
          fontSize: 30,
          color: "#7b6d58",
          marginTop: 6,
        }}
      >
        10 tampons = 1 cadeau
      </div>
      <div
        style={{ display: "flex", flexWrap: "wrap", gap: 22, marginTop: 40 }}
      >
        {Array.from({ length: 10 }).map((_, i) => (
          <div
            key={i}
            style={{
              width: 96,
              height: 96,
              borderRadius: 48,
              border: "4px dashed #b9a988",
              background: i < 3 ? "rgba(163,74,42,.55)" : "transparent",
            }}
          />
        ))}
      </div>
    </div>
  );
};

export const Probleme: React.FC = () => {
  const f = useCurrentFrame();
  const idx = Math.min(METIERS.length - 1, Math.floor(f / PAS));
  const local = f - idx * PAS;

  return (
    <AbsoluteFill style={{ background: C.bg, fontFamily: FONT }}>
      {/* 1. défilement des métiers */}
      <div
        style={{
          position: "absolute",
          top: 760,
          left: 90,
          right: 90,
          opacity: ip(f, [80, 92], [1, 0]),
        }}
      >
        <div style={{ height: 130, overflow: "hidden" }}>
          <div
            key={idx}
            style={{
              fontSize: 112,
              fontWeight: 800,
              color: C.text,
              lineHeight: "130px",
              translate: `0px ${ip(local, [0, 8], [110, 0])}px`,
              opacity: ip(local, [0, 6], [0, 1]),
            }}
          >
            {METIERS[idx]}
          </div>
        </div>
        <div
          style={{
            fontSize: 64,
            fontWeight: 500,
            color: C.muted,
            marginTop: 26,
            opacity: ip(f, [12, 24], [0, 1]),
          }}
        >
          Partout, la même histoire.
        </div>
      </div>

      {/* 2. la carte papier */}
      <div
        style={{
          position: "absolute",
          top: 300,
          left: 90,
          right: 90,
          fontSize: 96,
          fontWeight: 700,
          lineHeight: 1.05,
          color: C.text,
          opacity: ip(f, [92, 104], [0, 1]) * ip(f, [160, 170], [1, 0]),
        }}
      >
        Sa carte papier{"\u00a0"}?
        <div style={{ color: C.danger, opacity: ip(f, [124, 134], [0, 1]) }}>
          Perdue.
        </div>
      </div>
      <CartePapier f={f} />

      {/* 3. la chute */}
      <div
        style={{
          position: "absolute",
          top: 640,
          left: 90,
          right: 90,
          fontSize: 116,
          fontWeight: 800,
          lineHeight: 1.05,
          color: C.text,
          opacity: ip(f, [168, 180], [0, 1]),
          translate: `0px ${ip(f, [168, 184], [50, 0])}px`,
        }}
      >
        En face,
        <br />
        on lui donne
        <div style={{ color: C.accent }}>
          une raison
          <br />
          de revenir.
        </div>
      </div>

      <Sequence from={126} durationInFrames={30}>
        <Audio src={staticFile("sfx/page-turn.wav")} volume={0.7} />
      </Sequence>
    </AbsoluteFill>
  );
};
