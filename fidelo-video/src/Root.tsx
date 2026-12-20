import { Composition, Folder } from "remotion";
import { DUREE_TOTALE, FideloPub, SCENES } from "./FideloPub";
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
      {SCENES.map((s) => (
        <Composition
          key={s.id}
          id={s.id}
          component={s.C}
          width={W}
          height={H}
          fps={FPS}
          durationInFrames={s.d}
          calculateMetadata={meta}
        />
      ))}
    </Folder>
    <Composition
      id="FideloPub"
      component={FideloPub}
      width={W}
      height={H}
      fps={FPS}
      durationInFrames={DUREE_TOTALE}
      calculateMetadata={meta}
    />
  </>
);
