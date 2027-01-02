/* 6 · 10 points → récompense : écran commerçant + carte du client (vrais écrans). */
import { AbsoluteFill, useCurrentFrame } from "remotion";
import { arrivee, Mots, Plan, Sfx, Tel3D } from "../cine";
import { ip } from "../theme";

export const Cadeau: React.FC = () => {
  const f = useCurrentFrame();
  const g = arrivee(f, 0, 28);
  const d = arrivee(f, 10, 28);
  return (
    <AbsoluteFill>
      <Plan clip="3574" sombre={0.55} flou={10} zoom={[1.15, 1.25]} />
      <Mots texte={"À 10 points,\nle *cadeau.*"} top={200} from={4} taille={104} />
      <Tel3D
        ecrans={[{ src: "s06", a: 0 }]}
        x={330 - (1 - g) * 600}
        y={1180}
        w={400}
        rotY={26 - ip(f, [0, 130], [0, 8])}
        rotZ={-4}
      />
      <Tel3D
        ecrans={[{ src: "carte10", a: 0 }]}
        x={750 + (1 - d) * 600}
        y={1260}
        w={400}
        rotY={-26 + ip(f, [0, 130], [0, 8])}
        rotZ={4}
      />
      <Mots texte="Alors il *revient.*" top={1720} from={64} taille={92} />
      <Sfx a={64} son="switch" vol={0.5} />
    </AbsoluteFill>
  );
};
