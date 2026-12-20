/* Publicité Fidelo v3 « cinématique » — 9:16.
   Vrais plans (Mixkit, licence libre pub), vrais écrans de l'app en téléphone 3D,
   texte cinétique, light leaks aux coupes. */
import { Audio } from "@remotion/media";
import { linearTiming, TransitionSeries } from "@remotion/transitions";
import { fade } from "@remotion/transitions/fade";
import { AbsoluteFill, Sequence, staticFile } from "remotion";
import { LightLeak } from "./cine";
import { AvisGoogle } from "./scenes/AvisGoogle";
import { Cadeau } from "./scenes/Cadeau";
import { Crochet } from "./scenes/Crochet";
import { Intro } from "./scenes/Intro";
import { MessageStock } from "./scenes/MessageStock";
import { NfcInscription } from "./scenes/NfcInscription";
import { NfcPoint } from "./scenes/NfcPoint";
import { Offre } from "./scenes/Offre";
import { Probleme } from "./scenes/Probleme";
import { Proximite } from "./scenes/Proximite";
import { VOIX } from "./voix.gen";

export const FONDU = 10;
const FUITE = 20;

type Entree = null | "fondu" | { seed: number; hue: number };

/** Ordre, durée (images) et raccord d'entrée de chaque scène.
    Un light leak (objet) se pose SUR la coupe sans raccourcir la timeline. */
export const SCENES: { id: string; C: React.FC; d: number; t: Entree }[] = [
  { id: "Crochet", C: Crochet, d: 100, t: null },
  { id: "Probleme", C: Probleme, d: 296, t: "fondu" },
  { id: "Intro", C: Intro, d: 130, t: { seed: 3, hue: 0 } },
  { id: "NfcInscription", C: NfcInscription, d: 205, t: "fondu" },
  { id: "NfcPoint", C: NfcPoint, d: 215, t: { seed: 5, hue: 0 } },
  { id: "Cadeau", C: Cadeau, d: 125, t: "fondu" },
  { id: "MessageStock", C: MessageStock, d: 196, t: { seed: 8, hue: 10 } },
  { id: "Proximite", C: Proximite, d: 170, t: "fondu" },
  { id: "AvisGoogle", C: AvisGoogle, d: 140, t: { seed: 2, hue: 20 } },
  { id: "Offre", C: Offre, d: 220, t: { seed: 6, hue: 0 } },
];

const estFondu = (t: Entree) => t === "fondu";

export const DUREE_TOTALE =
  SCENES.reduce((s, x) => s + x.d, 0) -
  SCENES.filter((s) => estFondu(s.t)).length * FONDU;

/** Image de début de chaque scène dans la vidéo finale (voix/musique). */
export const DEBUTS: Record<string, number> = {};
SCENES.reduce((acc, s, i) => {
  const debut = acc - (estFondu(s.t) ? FONDU : 0);
  DEBUTS[s.id] = i === 0 ? 0 : debut;
  return debut + s.d;
}, 0);

export const FideloPub: React.FC = () => (
  <AbsoluteFill style={{ background: "#000" }}>
    {/* musique originale : tools/musique.py */}
    <Audio
      src={staticFile("musique.wav")}
      volume={Object.keys(VOIX).length ? 0.22 : 0.45}
    />
    {/* voix off Vivienne (tools/voix.sh), 6 images après le début de chaque scène */}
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
