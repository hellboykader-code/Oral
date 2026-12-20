/* Avantage — le client passe près de la boutique : message automatique. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { Logo } from "../Logo";
import { BOUNCE, C, FONT, ip } from "../theme";
import { EnTete, Notif, Vert } from "../ui";

const ENTRE = 84; // le client entre dans la zone
const CX = 540;
const CY = 1020;

export const Proximite: React.FC = () => {
  const f = useCurrentFrame();
  const t = ip(f, [6, 110], [0, 1], (x) => x);
  // trajet du client : descend la rue de gauche, tourne vers la boutique
  const px = 140 + t * 330;
  const py = 560 + t * 380;
  const dedans = f >= ENTRE;
  const notif = ip(f, [ENTRE + 2, ENTRE + 18], [0, 1], BOUNCE);
  const pulse = (f % 40) / 40;
  return (
    <AbsoluteFill style={{ background: C.bg, fontFamily: FONT }}>
      <EnTete f={f}>
        Il passe tout près ? <Vert>Il reçoit votre message.</Vert>
      </EnTete>
      {/* plan stylisé */}
      <div
        style={{
          position: "absolute",
          left: 60,
          right: 60,
          top: 470,
          height: 1100,
          borderRadius: 60,
          background: "#0b0b0b",
          overflow: "hidden",
          border: `3px solid ${C.surface}`,
        }}
      >
        {[180, 470, 760].map((y) => (
          <div
            key={`h${y}`}
            style={{
              position: "absolute",
              left: 0,
              right: 0,
              top: y,
              height: 46,
              background: "#161616",
            }}
          />
        ))}
        {[200, 620].map((x) => (
          <div
            key={`v${x}`}
            style={{
              position: "absolute",
              top: 0,
              bottom: 0,
              left: x,
              width: 46,
              background: "#161616",
            }}
          />
        ))}
      </div>
      {/* zone autour de la boutique */}
      <div
        style={{
          position: "absolute",
          left: CX - 230,
          top: CY - 230,
          width: 460,
          height: 460,
          borderRadius: "50%",
          background: dedans ? "rgba(0,214,79,.16)" : "rgba(0,214,79,.07)",
          border: `4px dashed ${dedans ? C.accent : "rgba(0,214,79,.5)"}`,
        }}
      />
      <div
        style={{
          position: "absolute",
          left: CX - 230 - pulse * 80,
          top: CY - 230 - pulse * 80,
          width: 460 + pulse * 160,
          height: 460 + pulse * 160,
          borderRadius: "50%",
          border: `3px solid ${C.accent}`,
          opacity: (1 - pulse) * 0.4,
        }}
      />
      <div style={{ position: "absolute", left: CX - 60, top: CY - 60 }}>
        <Logo size={120} />
      </div>
      {/* le client */}
      <div
        style={{
          position: "absolute",
          left: px - 30,
          top: py - 30,
          width: 60,
          height: 60,
          borderRadius: 30,
          background: C.text,
          boxShadow: "0 0 0 10px rgba(255,255,255,.18)",
        }}
      />
      <Notif
        titre="Bonjour Sarah !"
        texte="Vous êtes tout près : votre café vous attend."
        w={900}
        k={1.8}
        style={{
          position: "absolute",
          left: 90,
          top: 1330,
          opacity: notif,
          translate: `0px ${(1 - notif) * 160}px`,
        }}
      />
      <Sequence from={ENTRE + 2} durationInFrames={60}>
        <Audio src={staticFile("sfx/ding.wav")} volume={0.4} />
      </Sequence>
    </AbsoluteFill>
  );
};
