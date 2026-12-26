/* 7 · Message groupé : stock restant → notification chez les clients. */
import { AbsoluteFill, Sequence, useCurrentFrame } from "remotion";
import { arrivee, Etiquette, Mots, Notification, Plan, Sfx, Tel3D } from "../cine";
import { C, ip } from "../theme";

export const ENVOI = 70;
export const COUPE = 96;

const Composer: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 0, 30);
  const tap = ip(f, [ENVOI, ENVOI + 16], [0, 1]);
  return (
    <AbsoluteFill
      style={{
        background:
          "radial-gradient(70% 45% at 50% 70%, rgba(0,214,79,.22) 0%, #000 70%)",
      }}
    >
      <Etiquette n="03" texte="Messages groupés" />
      <Mots texte={"Il vous reste\ndu *stock* ?"} top={240} from={2} taille={100} />
      <Tel3D
        ecrans={[{ src: "s10-stock", a: 0 }]}
        x={540}
        y={1250 + (1 - a) * 900}
        w={480}
        rotY={20 - a * 26 + ip(f, [30, COUPE], [0, 6])}
        rotX={18 - a * 14}
        echelle={1 + ip(f, [ENVOI - 4, ENVOI], [0, -0.015]) + ip(f, [ENVOI, ENVOI + 6], [0, 0.015])}
      />
      <div
        style={{
          position: "absolute",
          left: 540 - 40 - tap * 160,
          top: 1655 - 40 - tap * 160,
          width: 80 + tap * 320,
          height: 80 + tap * 320,
          borderRadius: "50%",
          border: `5px solid ${C.accent}`,
          opacity: f < ENVOI ? 0 : 1 - tap,
        }}
      />
      <Sfx a={ENVOI} son="mouse-click" vol={0.6} />
    </AbsoluteFill>
  );
};

export const MessageStock: React.FC = () => (
  <AbsoluteFill style={{ background: "#000" }}>
    <Sequence durationInFrames={COUPE}>
      <Composer />
    </Sequence>
    <Sequence from={COUPE}>
      <Plan clip="43270" sombre={0.25} zoom={[1.02, 1.12]} duree={100} />
      <Notification
        from={8}
        top={230}
        titre="Fin de journée 🥐"
        texte="Il me reste 12 croissants : -50 % jusqu’à 19 h !"
      />
      <Mots texte={"Tous vos clients\n*prévenus.*"} top={1560} from={24} taille={96} />
      <Sfx a={8} son="ding" vol={0.4} />
    </Sequence>
  </AbsoluteFill>
);
