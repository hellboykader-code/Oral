/* Avantage — les clients fidèles laissent des avis Google (sans contrepartie). */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { BOUNCE, C, FONT, ip } from "../theme";
import { Appui, EnTete, Telephone, Vert } from "../ui";

const JAUNE = "#fbbc04";

const Etoile: React.FC<{ on: number; size: number }> = ({ on, size }) => (
  <svg
    width={size}
    height={size}
    viewBox="0 0 24 24"
    style={{ scale: 0.7 + on * 0.3 }}
  >
    <path
      d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6L2.5 9.4l6.6-.8z"
      fill={on > 0.5 ? JAUNE : C.track}
    />
  </svg>
);

export const AvisGoogle: React.FC = () => {
  const f = useCurrentFrame();
  return (
    <AbsoluteFill style={{ background: C.bg, fontFamily: FONT }}>
      <EnTete f={f}>
        Vos clients fidèles <Vert>parlent de vous.</Vert>
      </EnTete>
      <Telephone x={320} y={470} w={440}>
        <AbsoluteFill
          style={{
            background: "#050505",
            alignItems: "center",
            padding: 30,
            boxSizing: "border-box",
          }}
        >
          <div
            style={{
              marginTop: 120,
              fontSize: 36,
              fontWeight: 700,
              color: C.text,
              textAlign: "center",
            }}
          >
            Vous avez aimé ?
          </div>
          <div
            style={{
              marginTop: 8,
              fontSize: 24,
              color: C.muted,
              textAlign: "center",
            }}
          >
            Votre avis aide Votre commerce
          </div>
          <div style={{ marginTop: 50, display: "flex", gap: 4 }}>
            {[0, 1, 2, 3, 4].map((i) => (
              <Etoile
                key={i}
                size={70}
                on={ip(f, [20 + i * 5, 26 + i * 5], [0, 1], BOUNCE)}
              />
            ))}
          </div>
          <div
            style={{
              marginTop: 60,
              width: "100%",
              height: 86,
              borderRadius: 43,
              background: C.accent,
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
              fontSize: 30,
              fontWeight: 800,
              color: "#000",
            }}
          >
            Laisser un avis Google
          </div>
        </AbsoluteFill>
      </Telephone>
      <Appui f={f} from={52}>
        Plus de clients fidèles, plus d’avis Google.
      </Appui>
      <Sequence from={20} durationInFrames={40}>
        <Audio src={staticFile("sfx/switch.wav")} volume={0.4} />
      </Sequence>
    </AbsoluteFill>
  );
};
