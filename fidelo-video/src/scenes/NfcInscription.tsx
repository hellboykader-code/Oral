/* 4 · Badge « Bienvenue » : le client approche son téléphone → carte créée. */
import { AbsoluteFill, useCurrentFrame } from "remotion";
import { arrivee, Badge, Contact, Etiquette, Mots, Plan, Sfx, Tel3D } from "../cine";
import { BOUNCE, C, EASE_IN_OUT, FONT, ip } from "../theme";

export const TOUCHE = 96;

export const NfcInscription: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 4, 30);
  const vers = ip(f, [TOUCHE - 34, TOUCHE], [0, 1], EASE_IN_OUT);
  const recule = ip(f, [TOUCHE + 6, TOUCHE + 30], [0, 1], EASE_IN_OUT);
  const b = ip(f, [10, 30], [0, 1], BOUNCE);
  const p = vers * (1 - recule * 0.85);
  return (
    <AbsoluteFill>
      <Plan clip="41222" sombre={0.5} flou={7} zoom={[1.1, 1.18]} />
      <Etiquette n="01" texte="Badge d'inscription" />
      <Mots texte="Un nouveau client ?" top={250} from={2} taille={92} sortie={TOUCHE + 14} />
      <Mots
        texte={"Un geste :\nsa carte est *créée.*"}
        top={230}
        from={TOUCHE + 22}
        taille={92}
      />
      <Badge
        label="BIENVENUE"
        fond={C.accent}
        encre="#000"
        x={290}
        y={1500}
        taille={270}
        rot={-8}
        style={{ scale: b, opacity: b > 0.02 ? 1 : 0 }}
      />
      <Contact from={TOUCHE} x={290} y={1500} />
      <Tel3D
        ecrans={[
          { src: "rejoindre", a: 0 },
          { src: "bienvenue", a: TOUCHE + 6 },
        ]}
        x={700 - p * 130}
        y={1150 + (1 - a) * 900 + p * 120}
        w={460}
        rotY={-24 + a * 10 + p * 10}
        rotX={18 - a * 10}
        rotZ={8 - p * 20}
        echelle={1 - p * 0.12}
      />
      <div
        style={{
          position: "absolute",
          top: 1770,
          left: 0,
          right: 0,
          textAlign: "center",
          fontFamily: FONT,
          fontSize: 44,
          fontWeight: 600,
          color: "#e8e8e8",
          opacity: ip(f, [TOUCHE + 62, TOUCHE + 74], [0, 1]),
        }}
      >
        Sans application · sans carte papier
      </div>
      <Sfx a={TOUCHE} son="ding" vol={0.45} />
    </AbsoluteFill>
  );
};
