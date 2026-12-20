/* Scène 4 — l'offre et l'appel à l'action. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { Logo } from "../Logo";
import { BOUNCE, C, FONT, ip } from "../theme";

export const Offre: React.FC = () => {
  const f = useCurrentFrame();
  const pulse = f > 90 ? 1 + Math.sin((f - 90) / 6) * 0.025 : 1;

  return (
    <AbsoluteFill
      style={{
        background: C.bg,
        fontFamily: FONT,
        alignItems: "center",
      }}
    >
      <AbsoluteFill
        style={{
          background:
            "radial-gradient(60% 40% at 50% 46%, rgba(0,214,79,.28) 0%, rgba(0,0,0,0) 70%)",
          opacity: ip(f, [0, 40], [0, 1]),
        }}
      />
      <div
        style={{
          marginTop: 260,
          display: "flex",
          alignItems: "center",
          gap: 22,
          opacity: ip(f, [0, 12], [0, 1]),
          scale: ip(f, [0, 16], [0.7, 1], BOUNCE),
        }}
      >
        <Logo size={110} />
        <div
          style={{
            fontSize: 92,
            fontWeight: 800,
            color: C.text,
            letterSpacing: -2,
          }}
        >
          Fidelo
        </div>
      </div>

      <div
        style={{
          marginTop: 170,
          fontSize: 220,
          fontWeight: 800,
          color: C.accent,
          letterSpacing: -8,
          lineHeight: 1,
          opacity: ip(f, [10, 20], [0, 1]),
          scale: ip(f, [10, 30], [0.5, 1], BOUNCE),
        }}
      >
        Gratuit
      </div>
      <div
        style={{
          marginTop: 20,
          fontSize: 92,
          fontWeight: 700,
          color: C.text,
          opacity: ip(f, [24, 36], [0, 1]),
          translate: `0px ${ip(f, [24, 40], [30, 0])}px`,
        }}
      >
        jusqu’à 20 clients.
      </div>
      <div
        style={{
          marginTop: 40,
          fontSize: 54,
          fontWeight: 500,
          color: C.muted,
          textAlign: "center",
          lineHeight: 1.35,
          opacity: ip(f, [40, 52], [0, 1]),
        }}
      >
        Sans carte bancaire.
        <br />
        10 jours en illimité offerts.
      </div>

      <div
        style={{
          marginTop: 130,
          height: 160,
          padding: "0 90px",
          borderRadius: 80,
          background: C.accent,
          display: "flex",
          alignItems: "center",
          gap: 24,
          opacity: ip(f, [60, 70], [0, 1]),
          scale: ip(f, [60, 80], [0.6, 1], BOUNCE) * pulse,
        }}
      >
        <div
          style={{
            fontSize: 80,
            fontWeight: 800,
            color: "#000",
            letterSpacing: -1,
          }}
        >
          fidelo.site
        </div>
        <svg width={64} height={64} viewBox="0 0 24 24">
          <path
            d="M5 12h13M13 6l6 6-6 6"
            fill="none"
            stroke="#000"
            strokeWidth={3}
            strokeLinecap="round"
            strokeLinejoin="round"
          />
        </svg>
      </div>

      <Sequence from={12} durationInFrames={20}>
        <Audio src={staticFile("sfx/whoosh.wav")} volume={0.5} />
      </Sequence>
      <Sequence from={62} durationInFrames={60}>
        <Audio src={staticFile("sfx/ding.wav")} volume={0.45} />
      </Sequence>
    </AbsoluteFill>
  );
};
