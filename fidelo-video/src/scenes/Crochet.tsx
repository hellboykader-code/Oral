/* 1 · Crochet — vrais passants, texte cinétique. */
import { AbsoluteFill } from "remotion";
import { Mots, Plan, Sfx } from "../cine";

export const Crochet: React.FC = () => (
  <AbsoluteFill>
    <Plan clip="982" zoom={[1.02, 1.2]} sombre={0.2} />
    <Mots texte="Ce client…" top={1180} from={6} taille={120} sortie={92} />
    <Mots
      texte={"vous ne le reverrez\n*jamais.*"}
      top={1330}
      from={34}
      taille={96}
      sortie={92}
    />
    <Sfx a={30} son="whoosh" vol={0.35} />
  </AbsoluteFill>
);
