/* Avantage — badge NFC « Inscription » posé sur le comptoir. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { BOUNCE, C, FONT, SPRING, ip } from "../theme";
import {
  Appui,
  BadgeNfc,
  EnTete,
  Ondes,
  Telephone,
  Verrouille,
  Vert,
} from "../ui";

const TOUCHE = 50;

export const NfcInscription: React.FC = () => {
  const f = useCurrentFrame();
  // le téléphone descend vers le badge, le touche, puis remonte un peu
  const y =
    ip(f, [10, TOUCHE], [440, 530], SPRING) -
    ip(f, [TOUCHE + 10, TOUCHE + 30], [0, 60], SPRING);
  const cree = ip(f, [TOUCHE + 4, TOUCHE + 14], [0, 1]);
  return (
    <AbsoluteFill style={{ background: C.bg, fontFamily: FONT }}>
      <EnTete f={f}>
        Nouveau client ? <Vert>Sa carte en un geste.</Vert>
      </EnTete>
      {/* comptoir + badge */}
      <div
        style={{
          position: "absolute",
          left: 0,
          right: 0,
          top: 1560,
          height: 360,
          background: "#0d0d0d",
          borderTop: `4px solid ${C.surface}`,
        }}
      />
      <BadgeNfc
        label="BIENVENUE"
        sous="Approchez votre téléphone"
        fond={C.accent}
        encre="#000"
        style={{
          position: "absolute",
          left: 390,
          top: 1330,
          width: 300,
          height: 300,
          scale: ip(f, [0, 12], [0.8, 1], BOUNCE),
        }}
      />
      <Ondes f={f} from={TOUCHE} x={540} y={1420} />
      <Telephone x={340} y={y} w={400}>
        <Verrouille>
          <div
            style={{
              marginTop: 40,
              width: 340,
              borderRadius: 30,
              background: C.accent,
              padding: 26,
              boxSizing: "border-box",
              opacity: cree,
              scale: ip(f, [TOUCHE + 4, TOUCHE + 18], [0.85, 1], BOUNCE),
            }}
          >
            <div
              style={{
                fontSize: 26,
                fontWeight: 700,
                color: "#000",
                opacity: 0.7,
              }}
            >
              VOTRE COMMERCE
            </div>
            <div
              style={{
                fontSize: 34,
                fontWeight: 800,
                color: "#000",
                marginTop: 6,
              }}
            >
              Bienvenue Sarah !
            </div>
            <div
              style={{
                fontSize: 23,
                fontWeight: 600,
                color: "#000",
                marginTop: 6,
              }}
            >
              Votre carte est créée · 1 point
            </div>
          </div>
        </Verrouille>
      </Telephone>
      <Appui f={f} from={TOUCHE + 20}>
        Sans application. Sans carte en papier.
      </Appui>
      <Sequence from={TOUCHE} durationInFrames={60}>
        <Audio src={staticFile("sfx/ding.wav")} volume={0.4} />
      </Sequence>
    </AbsoluteFill>
  );
};
