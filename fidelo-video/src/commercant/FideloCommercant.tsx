/* Vidéo n° 2 « Pourquoi Fidelo pour votre commerce » — montage. */
import { Audio } from "@remotion/media";
import { linearTiming, TransitionSeries } from "@remotion/transitions";
import { fade } from "@remotion/transitions/fade";
import { AbsoluteFill, interpolate, Sequence, staticFile, useVideoConfig } from "remotion";
import { LightLeak } from "../cine";
import { Offre } from "../scenes/Offre";
import { CAccroche, CAvis, CBilan, CHabitue, CKit, CPoints, CRelance, CSimple } from "./Scenes";
import { VOIX2 } from "./voix.gen";

const FONDU = 10;
const COffre: React.FC = () => <Offre sous="10 jours illimités offerts · kit comptoir 19 €" />;
const FUITE = 20;
type Entree = null | "fondu" | { seed: number; hue: number };

export const SCENES2: { id: string; C: React.FC; d: number; t: Entree }[] = [
  { id: "CAccroche", C: CAccroche, d: 150, t: null },
  { id: "CHabitue", C: CHabitue, d: 205, t: "fondu" },
  { id: "CPoints", C: CPoints, d: 200, t: { seed: 3, hue: 0 } },
  { id: "CRelance", C: CRelance, d: 215, t: "fondu" },
  { id: "CAvis", C: CAvis, d: 200, t: { seed: 5, hue: 0 } },
  { id: "CBilan", C: CBilan, d: 200, t: "fondu" },
  { id: "CSimple", C: CSimple, d: 225, t: { seed: 8, hue: 10 } },
  { id: "CKit", C: CKit, d: 265, t: "fondu" },
  { id: "COffre", C: COffre, d: 230, t: { seed: 6, hue: 0 } },
];

const estFondu = (t: Entree) => t === "fondu";

export const DUREE2 =
  SCENES2.reduce((s, x) => s + x.d, 0) -
  SCENES2.filter((s) => estFondu(s.t)).length * FONDU;

const DEBUTS: Record<string, number> = {};
SCENES2.reduce((acc, s, i) => {
  const debut = acc - (estFondu(s.t) ? FONDU : 0);
  DEBUTS[s.id] = i === 0 ? 0 : debut;
  return debut + s.d;
}, 0);

const Musique: React.FC = () => {
  const { fps } = useVideoConfig();
  return (
    <Audio
      src={staticFile("musique.wav")}
      volume={(f) =>
        interpolate(f, [0, 10, DUREE2 - fps * 1.2, DUREE2], [0, 0.22, 0.22, 0], {
          extrapolateLeft: "clamp",
          extrapolateRight: "clamp",
        })
      }
    />
  );
};

export const FideloCommercant: React.FC = () => (
  <AbsoluteFill style={{ background: "#000" }}>
    <Musique />
    {SCENES2.filter((s) => VOIX2[s.id]).map((s) => (
      <Sequence
        key={`voix-${s.id}`}
        from={DEBUTS[s.id] + 6}
        durationInFrames={Math.ceil(VOIX2[s.id] * 30) + 2}
      >
        <Audio src={staticFile(`voix2/${s.id}.mp3`)} volume={1} />
      </Sequence>
    ))}
    <TransitionSeries>
      {SCENES2.flatMap((s) => {
        const items = [];
        if (s.t === "fondu") {
          items.push(
            <TransitionSeries.Transition
              key={`t-${s.id}`}
              presentation={fade()}
              timing={linearTiming({ durationInFrames: FONDU })}
            />,
          );
        } else if (s.t) {
          items.push(
            <TransitionSeries.Overlay key={`o-${s.id}`} durationInFrames={FUITE}>
              <LightLeak seed={s.t.seed} hueShift={s.t.hue} />
            </TransitionSeries.Overlay>,
          );
        }
        items.push(
          <TransitionSeries.Sequence key={s.id} name={s.id} durationInFrames={s.d}>
            <s.C />
          </TransitionSeries.Sequence>,
        );
        return items;
      })}
    </TransitionSeries>
  </AbsoluteFill>
);
