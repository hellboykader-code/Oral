/* 10 · Offre : premier mois offert, jusqu'à 20 clients + appel à l'action. */
import { AbsoluteFill, useCurrentFrame } from "remotion";
import { Logo } from "../Logo";
import { arrivee, Mots, Plan, Sfx, Tel3D } from "../cine";
import { C, FONT, ip } from "../theme";

export const Offre: React.FC<{ sous?: string }> = ({
  sous = "Sans carte bancaire · kit comptoir 19 €",
}) => {
  const f = useCurrentFrame();
  const a = arrivee(f, 0, 34);
  const pouls = 1 + Math.sin(Math.max(0, f - 120) / 6) * 0.03 * ip(f, [120, 130], [0, 1]);
  return (
    <AbsoluteFill>
      <Plan clip="813" sombre={0.6} flou={12} zoom={[1.1, 1.2]} />
      <div
        style={{
          position: "absolute",
          top: 120,
          left: 0,
          right: 0,
          display: "flex",
          justifyContent: "center",
          alignItems: "center",
          gap: 20,
          opacity: ip(f, [0, 12], [0, 1]),
        }}
      >
        <Logo size={88} />
        <div
          style={{
            fontFamily: FONT,
            fontSize: 80,
            fontWeight: 800,
            color: C.text,
            letterSpacing: -2,
          }}
        >
          Fidelo
        </div>
      </div>
      <Tel3D
        ecrans={[{ src: "s03", a: 0 }]}
        x={540}
        y={790 + (1 - a) * 1000}
        w={370}
        rotY={-20 + ip(f, [0, 240], [0, 34])}
        rotX={10}
      />
      <Mots texte="*1 mois offert*" top={1270} from={26} taille={140} pas={1} />
      <Mots texte="jusqu'à 20 clients." top={1450} from={40} taille={76} poids={700} />
      <Mots
        texte={sous}
        top={1560}
        from={56}
        taille={36}
        poids={500}
        pas={1}
      />
      <div
        style={{
          position: "absolute",
          top: 1680,
          left: 0,
          right: 0,
          display: "flex",
          justifyContent: "center",
          opacity: ip(f, [90, 104], [0, 1]),
          translate: `0px ${ip(f, [90, 108], [40, 0])}px`,
        }}
      >
        <div
          style={{
            scale: pouls,
            background: C.accent,
            color: "#000",
            fontFamily: FONT,
            fontSize: 64,
            fontWeight: 800,
            padding: "26px 64px",
            borderRadius: 999,
            boxShadow: "0 0 80px rgba(0,214,79,.5)",
          }}
        >
          fidelo.site →
        </div>
      </div>
      <Sfx a={26} son="whoosh" vol={0.4} />
      <Sfx a={92} son="ding" vol={0.45} />
    </AbsoluteFill>
  );
};
