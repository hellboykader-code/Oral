/* Scène — entrée de Fidelo : prise de pouvoir verte puis promesse. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { Logo } from "../Logo";
import { BOUNCE, C, EASE_IN, FONT, ip } from "../theme";

export const Intro: React.FC = () => {
  const f = useCurrentFrame();
  const vert = ip(f, [0, 14], [0, 1]) * ip(f, [44, 58], [1, 0], EASE_IN);
  return (
    <AbsoluteFill
      style={{
        background: C.bg,
        fontFamily: FONT,
        alignItems: "center",
        justifyContent: "center",
      }}
    >
      <div
        style={{
          display: "flex",
          alignItems: "center",
          gap: 26,
          opacity: ip(f, [50, 62], [0, 1]),
          scale: ip(f, [50, 70], [0.7, 1], BOUNCE),
        }}
      >
        <Logo size={130} />
        <div
          style={{
            fontSize: 120,
            fontWeight: 800,
            color: C.text,
            letterSpacing: -3,
          }}
        >
          Fidelo
        </div>
      </div>
      <div
        style={{
          marginTop: 60,
          fontSize: 92,
          fontWeight: 700,
          lineHeight: 1.06,
          color: C.text,
          textAlign: "center",
          padding: "0 80px",
          opacity: ip(f, [58, 70], [0, 1]),
          translate: `0px ${ip(f, [58, 74], [40, 0])}px`,
        }}
      >
        Chaque passage devient{" "}
        <span style={{ color: C.accent }}>un retour.</span>
      </div>

      <AbsoluteFill
        style={{
          background: C.accent,
          clipPath: `circle(${vert * 120}% at 50% 50%)`,
          alignItems: "center",
          justifyContent: "center",
        }}
      >
        <div
          style={{
            fontSize: 230,
            fontWeight: 800,
            color: "#000",
            letterSpacing: -8,
            scale: ip(f, [6, 24], [0.6, 1], BOUNCE),
          }}
        >
          Fidelo
        </div>
        <div
          style={{
            fontSize: 56,
            fontWeight: 600,
            color: "#000",
            opacity: ip(f, [18, 28], [0, 0.8]),
          }}
        >
          la carte de fidélité moderne
        </div>
      </AbsoluteFill>
      <Sequence durationInFrames={20}>
        <Audio src={staticFile("sfx/whoosh.wav")} volume={0.6} />
      </Sequence>
    </AbsoluteFill>
  );
};
