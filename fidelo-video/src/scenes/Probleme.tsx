/* 2 · Problème — coupes rapides sur de vrais commerces, puis la terrasse. */
import { AbsoluteFill, Sequence } from "remotion";
import { Mots, Plan } from "../cine";

const METIERS: [string, string][] = [
  ["42467", "Boulangerie."],
  ["3574", "Café."],
  ["43232", "Coiffeur."],
  ["4653", "Épicerie."],
];
export const PAS = 24;

export const Probleme: React.FC = () => (
  <AbsoluteFill style={{ background: "#000" }}>
    {METIERS.map(([clip, mot], i) => (
      <Sequence key={clip} from={i * PAS} durationInFrames={PAS}>
        <Plan clip={clip} zoom={[1.12, 1.02]} sombre={0.05} duree={PAS} />
        <Mots texte={mot} top={1420} taille={150} pas={1} />
      </Sequence>
    ))}
    <Sequence from={METIERS.length * PAS}>
      <Plan clip="4350" zoom={[1.0, 1.14]} sombre={0.3} duree={240} />
      <Mots texte="Partout, la même histoire." top={260} taille={64} poids={600} sortie={140} />
      <Mots
        texte={"Sa carte papier ?\n*Perdue.*"}
        top={360}
        from={70}
        taille={110}
        sortie={140}
      />
      <Mots
        texte={"En face, on lui donne\nune *raison*\nde *revenir.*"}
        top={1240}
        from={150}
        taille={100}
      />
    </Sequence>
  </AbsoluteFill>
);
