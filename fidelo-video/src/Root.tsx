import { Composition, Folder } from "remotion";
import { DUREE_TOTALE, DUREES, FideloPub } from "./FideloPub";
import { Hook } from "./scenes/Hook";
import { Offre } from "./scenes/Offre";
import { Probleme } from "./scenes/Probleme";
import { Solution } from "./scenes/Solution";
import { fontsPrets } from "./theme";

const W = 1080;
const H = 1920;
const FPS = 30;
const meta = async () => {
  await fontsPrets;
  return {};
};

export const RemotionRoot: React.FC = () => (
  <>
    <Folder name="Scenes">
      <Composition id="Crochet" component={Hook} width={W} height={H} fps={FPS} durationInFrames={DUREES.hook} calculateMetadata={meta} />
      <Composition id="Probleme" component={Probleme} width={W} height={H} fps={FPS} durationInFrames={DUREES.probleme} calculateMetadata={meta} />
      <Composition id="Solution" component={Solution} width={W} height={H} fps={FPS} durationInFrames={DUREES.solution} calculateMetadata={meta} />
      <Composition id="Offre" component={Offre} width={W} height={H} fps={FPS} durationInFrames={DUREES.offre} calculateMetadata={meta} />
    </Folder>
    <Composition id="FideloPub" component={FideloPub} width={W} height={H} fps={FPS} durationInFrames={DUREE_TOTALE} calculateMetadata={meta} />
  </>
);
