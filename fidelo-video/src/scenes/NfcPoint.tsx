/* 5 · Badge « Point » : le commerçant l'approche du téléphone → +1 point,
   puis le badge retourne sous le comptoir. */
import { AbsoluteFill, useCurrentFrame } from "remotion";
import { arrivee, Badge, Contact, Etiquette, Mots, Plan, Sfx, Tel3D } from "../cine";
import { C, EASE_IN, EASE_IN_OUT, FONT, ip } from "../theme";

export const TOUCHE = 100;

export const NfcPoint: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 0, 26);
  const monte = ip(f, [TOUCHE - 38, TOUCHE], [0, 1], EASE_IN_OUT);
  const descend = ip(f, [TOUCHE + 42, TOUCHE + 72], [0, 1], EASE_IN);
  return (
    <AbsoluteFill>
      <Plan clip="41856" sombre={0.45} flou={6} zoom={[1.08, 1.16]} originX={60} />
      <Etiquette n="02" texte="Badge de points" />
      <Mots texte={"À chaque achat :\n*+1 point.*"} top={250} from={2} taille={100} />
      <Tel3D
        ecrans={[
          { src: "carte8", a: 0 },
          { src: "pt10", a: TOUCHE + 4 },
        ]}
        x={540}
        y={1130 + (1 - a) * 900}
        w={440}
        rotY={-16 + a * 16 + ip(f, [TOUCHE, 210], [0, 8])}
        rotX={16 - a * 16}
      />
      <Badge
        label="POINT"
        fond="#111"
        encre={C.accent}
        x={540}
        y={2300 - monte * 680 + descend * 900}
        taille={250}
        rot={-6 + monte * 6}
        style={{ border: `3px solid ${C.accent}` }}
      />
      <Contact from={TOUCHE} x={540} y={1620} />
      <div
        style={{
          position: "absolute",
          top: 1720,
          left: 60,
          right: 60,
          textAlign: "center",
          fontFamily: FONT,
          fontSize: 46,
          fontWeight: 600,
          color: "#e8e8e8",
          lineHeight: 1.2,
          opacity: ip(f, [TOUCHE + 46, TOUCHE + 58], [0, 1]),
        }}
      >
        Puis le badge retourne
        <br />
        sous le comptoir.
      </div>
      <Sfx a={TOUCHE} son="ding" vol={0.45} />
      <Sfx a={TOUCHE + 42} son="whoosh" vol={0.3} />
    </AbsoluteFill>
  );
};
