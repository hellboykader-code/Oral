/* Publicité Fidelo — 9:16 : crochet → problème → Fidelo → 6 avantages → offre. */
import { Audio } from "@remotion/media";
import { linearTiming, TransitionSeries } from "@remotion/transitions";
import { fade } from "@remotion/transitions/fade";
import { slide } from "@remotion/transitions/slide";
import { AbsoluteFill, Sequence, staticFile } from "remotion";
import { AvisGoogle } from "./scenes/AvisGoogle";
import { Cadeau } from "./scenes/Cadeau";
import { Hook } from "./scenes/Hook";
import { Intro } from "./scenes/Intro";
import { MessageStock } from "./scenes/MessageStock";
import { NfcInscription } from "./scenes/NfcInscription";
import { NfcPoint } from "./scenes/NfcPoint";
import { Offre } from "./scenes/Offre";
import { Probleme } from "./scenes/Probleme";
import { Proximite } from "./scenes/Proximite";
import { VOIX } from "./voix.gen";

export const TRANSITION = 10;

/** Ordre, durée (images) et transition d'entrée de chaque scène. */
export const SCENES = [
  { id: "Crochet", C: Hook, d: 105, t: null },
  { id: "Probleme", C: Probleme, d: 245, t: "fade" },
  { id: "Intro", C: Intro, d: 110, t: "fade" },
  { id: "NfcInscription", C: NfcInscription, d: 200, t: "slide" },
  { id: "NfcPoint", C: NfcPoint, d: 165, t: "slide" },
  { id: "Cadeau", C: Cadeau, d: 130, t: "slide" },
  { id: "MessageStock", C: MessageStock, d: 180, t: "slide" },
  { id: "Proximite", C: Proximite, d: 185, t: "slide" },
  { id: "AvisGoogle", C: AvisGoogle, d: 140, t: "slide" },
  { id: "Offre", C: Offre, d: 240, t: "up" },
] as const;

export const DUREE_TOTALE =
  SCENES.reduce((s, x) => s + x.d, 0) - (SCENES.length - 1) * TRANSITION;

/** Image de début de chaque scène dans la vidéo finale (pour caler voix/musique). */
export const DEBUTS: Record<string, number> = {};
SCENES.reduce((acc, s, i) => {
  DEBUTS[s.id] = acc;
  return acc + s.d - (i < SCENES.length - 1 ? TRANSITION : 0);
}, 0);

const presentation = (t: string) =>
  t === "fade"
    ? fade()
    : t === "up"
      ? slide({ direction: "from-bottom" })
      : slide({ direction: "from-right" });

export const FideloPub: React.FC = () => (
  <AbsoluteFill>
    {/* musique originale : tools/musique.py */}
    <Audio
      src={staticFile("musique.wav")}
      volume={Object.keys(VOIX).length ? 0.22 : 0.45}
    />
    {/* voix off Vivienne (tools/voix.sh), calée 6 images après le début de chaque scène */}
    {SCENES.filter((s) => VOIX[s.id]).map((s) => (
      <Sequence
        key={`voix-${s.id}`}
        from={DEBUTS[s.id] + 6}
        durationInFrames={Math.ceil(VOIX[s.id] * 30) + 2}
      >
        <Audio src={staticFile(`voix/${s.id}.mp3`)} volume={1} />
      </Sequence>
    ))}
    <TransitionSeries>
      {SCENES.flatMap((s) => {
        const items = [];
        if (s.t) {
          items.push(
            <TransitionSeries.Transition
              key={`t-${s.id}`}
              presentation={presentation(s.t)}
              timing={linearTiming({ durationInFrames: TRANSITION })}
            />,
          );
        }
        items.push(
          <TransitionSeries.Sequence
            key={s.id}
            name={s.id}
            durationInFrames={s.d}
          >
            <s.C />
          </TransitionSeries.Sequence>,
        );
        return items;
      })}
    </TransitionSeries>
  </AbsoluteFill>
);
