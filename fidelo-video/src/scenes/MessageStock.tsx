/* Avantage — « il me reste de la marchandise » : un message à tous les clients. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { BOUNCE, C, FONT, ip } from "../theme";
import { EnTete, Notif, Telephone, Vert } from "../ui";

const MSG = "Il me reste 12 croissants : -50 % jusqu’à 19 h !";
const ENVOI = 66;

export const MessageStock: React.FC = () => {
  const f = useCurrentFrame();
  const n = Math.round(ip(f, [12, 58], [0, MSG.length], (t) => t));
  const tel = ip(f, [ENVOI, ENVOI + 12], [1, 0]);
  return (
    <AbsoluteFill style={{ background: C.bg, fontFamily: FONT }}>
      <EnTete f={f}>
        Du stock en trop ? <Vert>Prévenez vos clients.</Vert>
      </EnTete>
      {/* téléphone du commerçant : rédaction du message */}
      <div
        style={{ opacity: tel, scale: ip(f, [ENVOI, ENVOI + 12], [1, 0.9]) }}
      >
        <Telephone x={320} y={540} w={440}>
          <AbsoluteFill
            style={{
              background: "#050505",
              padding: 30,
              boxSizing: "border-box",
            }}
          >
            <div
              style={{
                marginTop: 70,
                fontSize: 34,
                fontWeight: 700,
                color: C.text,
              }}
            >
              Message aux clients
            </div>
            <div style={{ marginTop: 8, fontSize: 22, color: C.muted }}>
              Tous les clients · 148
            </div>
            <div
              style={{
                marginTop: 30,
                minHeight: 230,
                borderRadius: 26,
                background: C.surface,
                border: `3px solid ${C.accent}`,
                padding: 24,
                fontSize: 32,
                lineHeight: 1.3,
                color: C.text,
              }}
            >
              {MSG.slice(0, n)}
              <span
                style={{
                  opacity: Math.floor(f / 8) % 2 ? 1 : 0,
                  color: C.accent,
                }}
              >
                |
              </span>
            </div>
            <div
              style={{
                marginTop: 30,
                height: 86,
                borderRadius: 43,
                background: C.accent,
                display: "flex",
                alignItems: "center",
                justifyContent: "center",
                fontSize: 34,
                fontWeight: 800,
                color: "#000",
                scale: f > ENVOI - 6 && f < ENVOI ? 0.94 : 1,
              }}
            >
              Envoyer
            </div>
          </AbsoluteFill>
        </Telephone>
      </div>
      {/* les notifications arrivent chez les clients */}
      {[0, 1, 2].map((i) => {
        const p = ip(
          f,
          [ENVOI + 6 + i * 7, ENVOI + 22 + i * 7],
          [0, 1],
          BOUNCE,
        );
        return (
          <Notif
            key={i}
            titre="Il me reste 12 croissants"
            texte="-50 % jusqu’à 19 h, on vous les garde ?"
            w={860}
            k={1.75}
            style={{
              position: "absolute",
              left: 110,
              top: 560 + i * 340,
              opacity: p,
              translate: `0px ${(1 - p) * -120}px`,
              rotate: `${(i - 1) * 1.5}deg`,
            }}
          />
        );
      })}
      <div
        style={{
          position: "absolute",
          top: 1640,
          left: 80,
          right: 80,
          textAlign: "center",
          fontSize: 50,
          fontWeight: 600,
          color: C.muted,
          opacity: ip(f, [ENVOI + 30, ENVOI + 42], [0, 1]),
        }}
      >
        En un message, plus de gaspillage.
      </div>
      {[0, 1, 2].map((i) => (
        <Sequence key={i} from={ENVOI + 8 + i * 7} durationInFrames={30}>
          <Audio src={staticFile("sfx/mouse-click.wav")} volume={0.5} />
        </Sequence>
      ))}
    </AbsoluteFill>
  );
};
