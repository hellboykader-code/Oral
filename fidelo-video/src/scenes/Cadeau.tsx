/* Avantage — la carte se remplit, le cadeau se débloque. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { Logo } from "../Logo";
import { BOUNCE, C, FONT, SPRING, ip } from "../theme";
import { EnTete, Telephone, Vert } from "../ui";

const PLEIN = 26;

export const Cadeau: React.FC = () => {
  const f = useCurrentFrame();
  const remplis = Math.min(
    10,
    8 + Math.floor(ip(f, [8, PLEIN], [0, 2.99], (t) => t)),
  );
  const banniere = ip(f, [PLEIN + 8, PLEIN + 22], [0, 1], SPRING);
  return (
    <AbsoluteFill style={{ background: C.bg, fontFamily: FONT }}>
      <EnTete f={f}>
        À 10 points, <Vert>son cadeau l’attend.</Vert>
      </EnTete>
      <Telephone x={320} y={470} w={440}>
        <AbsoluteFill style={{ background: "#050505", alignItems: "center" }}>
          <div
            style={{
              marginTop: 100,
              fontSize: 24,
              color: C.muted,
              letterSpacing: 3,
            }}
          >
            MA CARTE
          </div>
          <div
            style={{
              marginTop: 24,
              width: 380,
              borderRadius: 34,
              background: C.surface,
              padding: 28,
              boxSizing: "border-box",
            }}
          >
            <div style={{ display: "flex", alignItems: "center", gap: 14 }}>
              <Logo size={54} />
              <div>
                <div style={{ fontSize: 28, fontWeight: 700, color: C.text }}>
                  Votre commerce
                </div>
                <div style={{ fontSize: 20, color: C.muted }}>
                  Carte de fidélité
                </div>
              </div>
            </div>
            <div
              style={{
                display: "grid",
                gridTemplateColumns: "repeat(5, 1fr)",
                gap: 12,
                marginTop: 28,
              }}
            >
              {Array.from({ length: 10 }).map((_, i) => (
                <div
                  key={i}
                  style={{
                    aspectRatio: "1",
                    borderRadius: "50%",
                    background: i < remplis ? C.accent : C.track,
                    scale:
                      i >= 8 && i < remplis
                        ? ip(
                            f,
                            [8 + (i - 8) * 9, 20 + (i - 8) * 9],
                            [0.3, 1],
                            BOUNCE,
                          )
                        : 1,
                  }}
                />
              ))}
            </div>
            <div
              style={{
                marginTop: 22,
                fontSize: 26,
                fontWeight: 700,
                color: C.text,
              }}
            >
              {remplis} / 10 points
            </div>
          </div>
          <div
            style={{
              marginTop: 30,
              width: 380,
              borderRadius: 28,
              background: C.accent,
              padding: "24px 26px",
              boxSizing: "border-box",
              opacity: banniere,
              translate: `0px ${(1 - banniere) * 70}px`,
            }}
          >
            <div style={{ fontSize: 36, fontWeight: 800, color: "#000" }}>
              Cadeau débloqué{"\u00a0"}!
            </div>
            <div
              style={{
                fontSize: 24,
                fontWeight: 500,
                color: "#000",
                opacity: 0.75,
                marginTop: 4,
              }}
            >
              Un café offert, à retirer en caisse
            </div>
          </div>
        </AbsoluteFill>
      </Telephone>
      <div
        style={{
          position: "absolute",
          top: 1440,
          left: 80,
          right: 80,
          textAlign: "center",
          fontSize: 76,
          fontWeight: 800,
          color: C.text,
          opacity: ip(f, [PLEIN + 20, PLEIN + 32], [0, 1]),
          scale: ip(f, [PLEIN + 20, PLEIN + 36], [0.8, 1], BOUNCE),
        }}
      >
        Alors il revient.
      </div>
      <Sequence from={PLEIN} durationInFrames={20}>
        <Audio src={staticFile("sfx/switch.wav")} volume={0.6} />
      </Sequence>
    </AbsoluteFill>
  );
};
