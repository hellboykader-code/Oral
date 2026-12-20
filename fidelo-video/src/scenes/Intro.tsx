/* 3 · Fidelo entre en scène — logo puis téléphone 3D (vraie app). */
import { AbsoluteFill, useCurrentFrame } from "remotion";
import { Logo } from "../Logo";
import { arrivee, Mots, Sfx, Tel3D } from "../cine";
import { BOUNCE, C, EASE_IN_OUT, FONT, ip } from "../theme";

export const Intro: React.FC = () => {
  const f = useCurrentFrame();
  const pop = ip(f, [0, 22], [0, 1], BOUNCE);
  const monte = ip(f, [40, 62], [0, 1], EASE_IN_OUT);
  const a = arrivee(f, 48, 34);
  return (
    <AbsoluteFill
      style={{
        background: `radial-gradient(70% 45% at 50% ${ip(f, [0, 60], [50, 62])}%, rgba(0,214,79,${0.45 - monte * 0.2}) 0%, #000 70%)`,
      }}
    >
      <div
        style={{
          position: "absolute",
          left: 0,
          right: 0,
          top: 820 - monte * 680,
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          gap: 30 - monte * 12,
          scale: (0.4 + pop * 0.6) * (1 - monte * 0.45),
          opacity: pop,
        }}
      >
        <Logo size={170} />
        <div
          style={{
            fontFamily: FONT,
            fontSize: 150,
            fontWeight: 800,
            color: C.text,
            letterSpacing: -5,
          }}
        >
          Fidelo
        </div>
      </div>
      <Mots
        texte={"Chaque passage\ndevient un *retour.*"}
        top={330}
        from={54}
        taille={96}
      />
      <Tel3D
        ecrans={[{ src: "s03", a: 0 }]}
        x={540}
        y={1310 + (1 - a) * 900}
        w={500}
        rotY={-28 + a * 20 + ip(f, [82, 120], [0, 6])}
        rotX={24 - a * 18}
        rotZ={6 - a * 6}
      />
      <Sfx a={0} son="whoosh" vol={0.55} />
    </AbsoluteFill>
  );
};
