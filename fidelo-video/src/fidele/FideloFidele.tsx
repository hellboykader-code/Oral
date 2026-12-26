/* Vidéo n° 3 — « La fidélité qui se cultive » (9:16).
   L'histoire d'une cliente, du premier croissant au retour. Même style que les
   deux premières : vrais plans, vrais écrans de l'app en 3D, texte mot par mot.
   Une seule narration : tout est calé en secondes sur la voix. */
import { Audio } from "@remotion/media";
import { AbsoluteFill, Img, interpolate, Sequence, staticFile, useCurrentFrame } from "remotion";
import { arrivee, Contact, LightLeak, Mots, Notification, Plan, Sfx, Tel3D } from "../cine";
import { CarteComptoir } from "../commercant/Scenes";
import { Logo } from "../Logo";
import { BOUNCE, C, FONT, ip } from "../theme";

const s = (t: number) => Math.round(t * 30);
export const DUREE3 = s(43.4);
const FONDU = 8;
const FUITE = 22;

/* 1 · Elle vient acheter un croissant */
const Croissant: React.FC = () => (
  <AbsoluteFill>
    <Sequence durationInFrames={s(1.3)}>
      <Plan clip="43248" zoom={[1.02, 1.08]} sombre={0.12} duree={s(1.3)} />
    </Sequence>
    <Sequence from={s(1.3)}>
      <Plan clip="3082" zoom={[1.06, 1.16]} sombre={0.18} duree={40} />
    </Sequence>
    <Mots texte={"Elle vient\nacheter\nun *croissant.*"} top={1290} from={2} taille={124} pas={7} />
  </AbsoluteFill>
);

/* 2 · Demain, ailleurs */
const Ailleurs: React.FC = () => (
  <AbsoluteFill>
    <Plan clip="982" zoom={[1.02, 1.14]} sombre={0.35} />
    <Mots texte={"Demain, elle ira\npeut-être"} top={1230} from={4} taille={104} pas={8} />
    <Mots texte="*ailleurs.*" top={1450} from={s(1.17)} taille={190} />
    <Sfx a={s(1.1)} son="whoosh" vol={0.35} />
  </AbsoluteFill>
);

/* 3 · Votre carte de fidélité */
const Carte: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 4, 32);
  return (
    <AbsoluteFill>
      <Plan clip="4350" sombre={0.55} flou={12} zoom={[1.1, 1.2]} />
      <Mots texte={"Sauf si elle repart"} top={200} from={6} taille={92} pas={6} poids={700} />
      <Mots texte={"avec *votre* *carte*\n*de* *fidélité.*"} top={310} from={s(0.95)} taille={112} pas={8} />
      <Tel3D
        ecrans={[{ src: "carte8", a: 0 }]}
        x={540}
        y={1240 + (1 - a) * 1100}
        w={500}
        rotY={-34 + ip(f, [4, 100], [0, 52])}
        rotX={10 - ip(f, [4, 100], [0, 8])}
        rotZ={-3}
      />
      <Sfx a={2} son="whoosh" vol={0.4} />
    </AbsoluteFill>
  );
};

/* 4-5 · Le code au comptoir, puis la carte dans le téléphone (un seul plan) */
const T_APPLI = s(2.3);
const T_CARTE = s(4.3);
const Scan: React.FC = () => {
  const f = useCurrentFrame();
  const c = arrivee(f, 0, 26);
  const t = arrivee(f, 12, 30);
  const g = ip(f, [T_APPLI - 4, T_APPLI + 26], [0, 1]); // le téléphone prend le centre
  const contact = s(1.15);
  return (
    <AbsoluteFill>
      <Plan clip="41222" sombre={0.5} flou={9} zoom={[1.08, 1.2]} originX={45} />
      <Mots texte={"Elle scanne\nle *code* au comptoir."} top={230} from={3} taille={98} pas={6} sortie={T_APPLI - 6} />
      <Mots texte={"*Aucune* *application*\nà télécharger :"} top={230} from={T_APPLI + 2} taille={98} pas={7} sortie={T_CARTE - 6} />
      <Mots texte={"sa carte est déjà\ndans son *téléphone.*"} top={230} from={T_CARTE} taille={98} pas={6} />
      <div
        style={{
          position: "absolute",
          left: 90 - g * 700,
          top: 860,
          opacity: 1 - g,
          transform: `perspective(1800px) translateX(${(1 - c) * -600}px) rotateY(${22 - c * 6}deg) rotateZ(-4deg) scale(1.3)`,
          transformOrigin: "0% 0%",
        }}
      >
        <CarteComptoir />
      </div>
      {f < T_APPLI + 10 ? <Contact from={contact} x={600} y={1240} /> : null}
      <Tel3D
        ecrans={[
          { src: "rejoindre", a: 0 },
          { src: "bienvenue", a: T_CARTE - 10 },
        ]}
        x={790 - g * 250 + (1 - t) * 700}
        y={1200 + g * 60}
        w={400}
        echelle={1 + g * 0.27}
        rotY={-28 + ip(f, [12, 200], [0, 44])}
        rotX={6}
        rotZ={6 - g * 6}
      />
      <Sfx a={contact} son="mouse-click" vol={0.5} />
      <Sfx a={T_CARTE - 8} son="ding" vol={0.4} />
    </AbsoluteFill>
  );
};

/* 6 · Un point à chaque visite */
const Points: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 0, 26);
  const n = f < s(1.1) ? 8 : 9;
  return (
    <AbsoluteFill>
      <Plan clip="3574" sombre={0.5} flou={7} zoom={[1.1, 1.22]} />
      <Mots texte={"À chaque *visite,*"} top={220} from={3} taille={106} pas={6} />
      <Mots texte={"*+1* *point.*"} top={345} from={s(1.15)} taille={150} />
      <Tel3D
        ecrans={[
          { src: "carte8", a: 0 },
          { src: "s05", a: s(1.1) },
        ]}
        x={540}
        y={1180 + (1 - a) * 900}
        w={470}
        rotY={24 - ip(f, [0, 80], [0, 38])}
        rotX={5}
        echelle={ip(f, [s(1.1) - 4, s(1.1) + 4, s(1.1) + 16], [1, 1.06, 1])}
      />
      <div style={{ position: "absolute", top: 1765, left: 0, right: 0, display: "flex", justifyContent: "center", gap: 18 }}>
        {Array.from({ length: 10 }, (_, i) => {
          const d = i === 8 ? s(1.1) : 6 + i * 2;
          return (
            <div
              key={i}
              style={{
                width: 58,
                height: 58,
                borderRadius: 29,
                background: i < n ? C.accent : "rgba(255,255,255,.16)",
                scale: ip(f, [d, d + 14], [0.2, 1], BOUNCE),
                boxShadow: i < n ? "0 0 30px rgba(0,214,79,.45)" : "none",
              }}
            />
          );
        })}
      </div>
      <Sfx a={s(1.1)} son="ding" vol={0.45} />
    </AbsoluteFill>
  );
};

/* 7 · Elle repasse dans votre rue */
const Rue: React.FC = () => {
  const f = useCurrentFrame();
  const pin = ip(f, [6, 24], [0, 1], BOUNCE);
  const T = s(1.75);
  return (
    <AbsoluteFill>
      <Plan clip="3429" sombre={0.12} zoom={[1.02, 1.16]} originX={70} />
      <Mots texte={"Elle repasse\ndans votre *rue* *?*"} top={240} from={3} taille={112} pas={6} sortie={T - 6} />
      {[0, 20, 40].map((d) => {
        const t = ((f + d) % 60) / 60;
        return (
          <div
            key={d}
            style={{
              position: "absolute",
              left: 540 - 60 - t * 300,
              top: 1180 - 60 - t * 300,
              width: 120 + t * 600,
              height: 120 + t * 600,
              borderRadius: "50%",
              border: `4px solid ${C.accent}`,
              background: "rgba(0,214,79,.06)",
              opacity: pin * (1 - t) * 0.8,
            }}
          />
        );
      })}
      <div style={{ position: "absolute", left: 470, top: 1110, scale: pin, filter: `drop-shadow(0 0 40px ${C.accent})` }}>
        <Logo size={140} />
      </div>
      <Notification from={T} top={250} titre="Vous êtes tout près 📍" texte="Votre café vous attend chez Café Lumière." />
      <Mots texte={"Sa carte\nse *rappelle* à elle."} top={1560} from={T + 2} taille={104} pas={5} />
      <Sfx a={T} son="ding" vol={0.45} />
    </AbsoluteFill>
  );
};

/* 8 · Trois semaines sans la voir */
const Absente: React.FC = () => {
  const T = s(1.7);
  return (
    <AbsoluteFill>
      <Plan clip="43385" sombre={0.08} zoom={[1.02, 1.12]} originX={60} />
      <Mots texte={"*Trois* *semaines*\nsans la voir ?"} top={230} from={3} taille={112} pas={6} sortie={T - 6} />
      <Notification
        from={T}
        top={250}
        titre="Vous nous manquez 💚"
        texte="Repassez nous voir chez Café Lumière. 1 point vous attend 🎁"
      />
      <Mots texte={"Fidelo lui écrit,"} top={1500} from={T + 1} taille={92} pas={6} poids={700} />
      <Mots texte={"*tout* *seul.*"} top={1610} from={s(2.95)} taille={150} pas={4} />
      <Sfx a={T} son="ding" vol={0.45} />
    </AbsoluteFill>
  );
};

/* 9 · Son anniversaire */
const Anniversaire: React.FC = () => {
  const T = s(2.2);
  return (
    <AbsoluteFill>
      <Plan clip="4663" sombre={0.05} zoom={[1.02, 1.1]} />
      <Mots texte={"Et le jour de son\n*anniversaire,*"} top={1600} from={3} taille={108} pas={5} sortie={T - 5} />
      <Notification from={T} top={800} titre="Joyeux anniversaire 🎂" texte="Un point cadeau de la part de Café Lumière !" />
      <Mots texte={"un point *offert.*"} top={1690} from={T} taille={120} pas={4} />
      <Sfx a={T} son="ding" vol={0.45} />
    </AbsoluteFill>
  );
};

/* 10 · Dix points : le cadeau */
const Cadeau: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 0, 24);
  const b = arrivee(f, s(0.75), 24);
  return (
    <AbsoluteFill>
      <Plan clip="813" sombre={0.5} flou={10} zoom={[1.1, 1.2]} />
      <Mots texte={"*Dix* *points* :"} top={210} from={2} taille={140} pas={6} />
      <Mots texte={"c'est *vous* qui offrez."} top={375} from={s(0.9)} taille={84} pas={4} poids={700} />
      <Tel3D
        ecrans={[{ src: "carte10", a: 0 }]}
        x={330 - (1 - a) * 700}
        y={1140}
        w={430}
        rotY={26 - ip(f, [0, 70], [0, 10])}
        rotZ={-4}
      />
      <Tel3D
        ecrans={[{ src: "s06", a: 0 }]}
        x={765 + (1 - b) * 700}
        y={1240}
        w={430}
        rotY={-26 + ip(f, [20, 70], [0, 8])}
        rotZ={4}
      />
      <Sfx a={2} son="whoosh" vol={0.35} />
      <Sfx a={s(0.75)} son="switch" vol={0.45} />
    </AbsoluteFill>
  );
};

/* 11 · Et elle revient */
const Revient: React.FC = () => (
  <AbsoluteFill>
    <Plan clip="43248" zoom={[1.12, 1.02]} sombre={0.1} debut={30} />
    <Mots texte={"Et elle *revient,*"} top={1390} from={2} taille={128} pas={5} />
    <Mots texte={"encore."} top={1540} from={s(0.85)} taille={128} />
  </AbsoluteFill>
);

/* 12 · La fidélité qui se cultive */
const Cultive: React.FC = () => {
  const f = useCurrentFrame();
  return (
    <AbsoluteFill>
      <Plan clip="43702" zoom={[1.02, 1.16]} sombre={0.28} />
      <div
        style={{
          position: "absolute",
          top: 330,
          left: 0,
          right: 0,
          display: "flex",
          justifyContent: "center",
          alignItems: "center",
          gap: 28,
          opacity: ip(f, [2, 12], [0, 1]),
          scale: ip(f, [2, 22], [0.7, 1], BOUNCE),
          filter: "drop-shadow(0 10px 40px rgba(0,0,0,.5))",
        }}
      >
        <Logo size={150} />
        <div style={{ fontFamily: FONT, fontSize: 150, fontWeight: 800, color: "#fff", letterSpacing: -5 }}>Fidelo</div>
      </div>
      <Mots texte={"la fidélité\nqui se *cultive.*"} top={1430} from={s(1.25)} taille={130} pas={7} />
    </AbsoluteFill>
  );
};

/* 13 · Offre (plan final) */
const Fin: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 0, 32);
  const cta = s(1.75);
  const pouls = 1 + Math.sin(Math.max(0, f - cta - 30) / 6) * 0.03 * ip(f, [cta + 30, cta + 40], [0, 1]);
  return (
    <AbsoluteFill>
      <Plan clip="43394" sombre={0.5} flou={9} zoom={[1.1, 1.2]} />
      <div
        style={{
          position: "absolute",
          top: 120,
          left: 0,
          right: 0,
          display: "flex",
          justifyContent: "center",
          alignItems: "center",
          gap: 20,
        }}
      >
        <Logo size={88} />
        <div style={{ fontFamily: FONT, fontSize: 80, fontWeight: 800, color: C.text, letterSpacing: -2 }}>Fidelo</div>
      </div>
      <Tel3D
        ecrans={[{ src: "s03", a: 0 }]}
        x={540}
        y={730 + (1 - a) * 1000}
        w={390}
        rotY={-22 + ip(f, [0, 230], [0, 38])}
        rotX={9}
      />
      <Mots texte={"*1er* *mois* *offert*"} top={1200} from={s(0.4)} taille={134} pas={6} />
      <Mots texte={"jusqu'à 20 clients · sans carte bancaire"} top={1362} from={s(1)} taille={46} poids={600} pas={2} />
      <div
        style={{
          position: "absolute",
          top: 1470,
          left: 0,
          right: 0,
          display: "flex",
          flexDirection: "column",
          alignItems: "center",
          gap: 34,
          opacity: ip(f, [cta, cta + 12], [0, 1]),
          translate: `0px ${ip(f, [cta, cta + 18], [40, 0])}px`,
        }}
      >
        <div
          style={{
            scale: pouls,
            background: C.accent,
            color: "#000",
            fontFamily: FONT,
            fontSize: 72,
            fontWeight: 800,
            padding: "26px 70px",
            borderRadius: 999,
            boxShadow: "0 0 80px rgba(0,214,79,.5)",
          }}
        >
          fidelo.site →
        </div>
        <Img src={staticFile("ecrans/google-play.png")} style={{ width: 330 }} />
      </div>
      <Sfx a={6} son="whoosh" vol={0.4} />
      <Sfx a={cta} son="ding" vol={0.45} />
    </AbsoluteFill>
  );
};

/* Montage : début absolu (s) calé sur la voix ; fuite = coupe en light leak. */
const PLANS: { id: string; C: React.FC; a: number; fuite?: [number, number] }[] = [
  { id: "Croissant", C: Croissant, a: 0 },
  { id: "Ailleurs", C: Ailleurs, a: 2.42 },
  { id: "Carte", C: Carte, a: 4.88, fuite: [3, 0] },
  { id: "Scan", C: Scan, a: 8.06 },
  { id: "Points", C: Points, a: 14.85 },
  { id: "Rue", C: Rue, a: 17.55, fuite: [5, 0] },
  { id: "Absente", C: Absente, a: 21.33 },
  { id: "Anniversaire", C: Anniversaire, a: 25.2, fuite: [8, 10] },
  { id: "Cadeau", C: Cadeau, a: 28.88 },
  { id: "Revient", C: Revient, a: 31.1 },
  { id: "Cultive", C: Cultive, a: 33.02, fuite: [6, 0] },
  { id: "Fin", C: Fin, a: 36.2 },
];

const Fondu: React.FC<{ actif: boolean; children: React.ReactNode }> = ({ actif, children }) => {
  const f = useCurrentFrame();
  return <AbsoluteFill style={{ opacity: actif ? ip(f, [0, FONDU], [0, 1]) : 1 }}>{children}</AbsoluteFill>;
};

export const FideloFidele: React.FC = () => (
  <AbsoluteFill style={{ background: "#000" }}>
    <Audio
      src={staticFile("musique.wav")}
      volume={(f) =>
        interpolate(f, [0, 10, DUREE3 - 40, DUREE3], [0, 0.22, 0.22, 0], {
          extrapolateLeft: "clamp",
          extrapolateRight: "clamp",
        })
      }
    />
    <Audio src={staticFile("voix3/narration.mp3")} volume={1} />
    {PLANS.map((p, i) => {
      const debut = s(p.a);
      const fin = i + 1 < PLANS.length ? s(PLANS[i + 1].a) + FONDU : DUREE3;
      return (
        <Sequence key={p.id} name={p.id} from={debut} durationInFrames={fin - debut}>
          <Fondu actif={i > 0 && !p.fuite}>
            <p.C />
          </Fondu>
        </Sequence>
      );
    })}
    {PLANS.filter((p) => p.fuite).map((p) => (
      <Sequence key={`fuite-${p.id}`} from={s(p.a) - FUITE / 2} durationInFrames={FUITE}>
        <LightLeak seed={p.fuite![0]} hueShift={p.fuite![1]} />
      </Sequence>
    ))}
  </AbsoluteFill>
);
