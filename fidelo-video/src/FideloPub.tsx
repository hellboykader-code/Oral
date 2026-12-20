/* Publicité Fidelo — 9:16, ~29 s : crochet → problème → solution → offre. */
import { Audio } from "@remotion/media";
import { linearTiming, TransitionSeries } from "@remotion/transitions";
import { fade } from "@remotion/transitions/fade";
import { slide } from "@remotion/transitions/slide";
import { Hook } from "./scenes/Hook";
import { Offre } from "./scenes/Offre";
import { Probleme } from "./scenes/Probleme";
import { Solution } from "./scenes/Solution";
import { AbsoluteFill, staticFile } from "remotion";

export const DUREES = { hook: 105, probleme: 235, solution: 360, offre: 210 };
export const TRANSITION = 10;
export const DUREE_TOTALE =
  DUREES.hook +
  DUREES.probleme +
  DUREES.solution +
  DUREES.offre -
  3 * TRANSITION;

export const FideloPub: React.FC = () => (
  <AbsoluteFill>
    {/* musique originale : tools/musique.py */}
    <Audio src={staticFile("musique.wav")} volume={0.5} />
    <TransitionSeries>
      <TransitionSeries.Sequence name="Crochet" durationInFrames={105}>
        <Hook />
      </TransitionSeries.Sequence>
      <TransitionSeries.Transition
        presentation={fade()}
        timing={linearTiming({ durationInFrames: 10 })}
      />
      <TransitionSeries.Sequence name="Problème" durationInFrames={235}>
        <Probleme />
      </TransitionSeries.Sequence>
      <TransitionSeries.Transition
        presentation={fade()}
        timing={linearTiming({ durationInFrames: 10 })}
      />
      <TransitionSeries.Sequence name="Solution" durationInFrames={360}>
        <Solution />
      </TransitionSeries.Sequence>
      <TransitionSeries.Transition
        presentation={slide({ direction: "from-bottom" })}
        timing={linearTiming({ durationInFrames: 10 })}
      />
      <TransitionSeries.Sequence name="Offre" durationInFrames={210}>
        <Offre />
      </TransitionSeries.Sequence>
    </TransitionSeries>
  </AbsoluteFill>
);
