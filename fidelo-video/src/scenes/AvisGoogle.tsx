/* 9 · Demande d'avis Google (sans contrepartie) — vrai écran « +1 point ». */
import { AbsoluteFill, useCurrentFrame } from "remotion";
import { arrivee, Etiquette, Mots, Plan, Sfx, Tel3D } from "../cine";
import { FONT, ip } from "../theme";

export const AvisGoogle: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 20, 30);
  return (
    <AbsoluteFill>
      <Plan clip="41174" sombre={0.2} zoom={[1.0, 1.1]} originX={40} />
      <Etiquette n="05" texte="Avis Google" />
      <Mots
        texte={"Vos clients fidèles\nparlent de vous\nsur *Google.*"}
        top={230}
        from={2}
        taille={88}
      />
      <Tel3D
        ecrans={[{ src: "pt10", a: 0 }]}
        x={800 + (1 - a) * 500}
        y={1300}
        w={380}
        rotY={-22 + ip(f, [20, 140], [0, 8])}
        rotZ={5}
      />
      <div
        style={{
          position: "absolute",
          top: 1720,
          left: 70,
          display: "flex",
          gap: 10,
        }}
      >
        {[0, 1, 2, 3, 4].map((i) => {
          const s = ip(f, [50 + i * 6, 62 + i * 6], [0, 1]);
          return (
            <span
              key={i}
              style={{
                fontFamily: FONT,
                fontSize: 96,
                color: "#fbbc04",
                opacity: 0.25 + s * 0.75,
                scale: 0.7 + s * 0.3,
                display: "inline-block",
                textShadow: "0 4px 30px rgba(0,0,0,.5)",
              }}
            >
              ★
            </span>
          );
        })}
      </div>
      <Sfx a={80} son="switch" vol={0.35} />
    </AbsoluteFill>
  );
};
