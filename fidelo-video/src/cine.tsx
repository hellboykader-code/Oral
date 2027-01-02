/* Boîte à outils « cinématique » : plans réels, téléphone 3D, texte cinétique,
   light leaks. Tout est piloté par useCurrentFrame() (rendu déterministe). */
import { lightLeak } from "@remotion/effects/light-leak";
import { Audio, Video } from "@remotion/media";
import {
  AbsoluteFill,
  Img,
  Sequence,
  interpolate,
  Solid,
  staticFile,
  useCurrentFrame,
  useVideoConfig,
} from "remotion";
import { Logo } from "./Logo";
import { BOUNCE, C, EASE_OUT, FONT, ip } from "./theme";

/** Plan réel plein écran avec lent zoom (Ken Burns) et étalonnage sombre. */
export const Plan: React.FC<{
  clip: string;
  zoom?: [number, number];
  sombre?: number;
  flou?: number;
  originX?: number;
  debut?: number;
  duree?: number;
}> = ({
  clip,
  zoom = [1.04, 1.16],
  sombre = 0.25,
  flou = 0,
  originX = 50,
  debut = 0,
  duree,
}) => {
  const f = useCurrentFrame();
  const { durationInFrames } = useVideoConfig();
  const s = interpolate(f, [0, duree ?? durationInFrames], zoom, {
    extrapolateRight: "clamp",
  });
  return (
    <AbsoluteFill style={{ background: "#000", overflow: "hidden" }}>
      <Video
        src={staticFile(`clips/${clip}.mp4`)}
        muted
        loop
        trimBefore={debut}
        objectFit="cover"
        style={{
          width: "100%",
          height: "100%",
          transform: `scale(${s})`,
          transformOrigin: `${originX}% 50%`,
          filter: `brightness(${1 - sombre}) contrast(1.08) saturate(1.12)${flou ? ` blur(${flou}px)` : ""}`,
        }}
      />
      {/* étalonnage : vignette + dégradés haut/bas pour le texte */}
      <AbsoluteFill
        style={{
          background:
            "linear-gradient(180deg, rgba(0,0,0,.72) 0%, rgba(0,0,0,0) 30%, rgba(0,0,0,0) 58%, rgba(0,0,0,.85) 100%)",
        }}
      />
      <AbsoluteFill
        style={{
          background:
            "radial-gradient(120% 90% at 50% 50%, rgba(0,0,0,0) 55%, rgba(0,0,0,.55) 100%)",
        }}
      />
    </AbsoluteFill>
  );
};

/** Texte cinétique : chaque mot monte, se défloute et apparaît.
    Mots entre *astérisques* = couleur d'accent. */
export const Mots: React.FC<{
  texte: string;
  from?: number;
  taille?: number;
  top: number;
  pas?: number;
  sortie?: number;
  align?: "center" | "left";
  poids?: number;
  couleur?: string;
}> = ({
  texte,
  from = 0,
  taille = 104,
  top,
  pas = 3,
  sortie,
  align = "center",
  poids = 800,
  couleur = C.text,
}) => {
  const f = useCurrentFrame();
  const out = sortie === undefined ? 1 : ip(f, [sortie, sortie + 8], [1, 0]);
  const lignes = texte.split("\n");
  let n = 0;
  return (
    <div
      style={{
        position: "absolute",
        top,
        left: 70,
        right: 70,
        textAlign: align,
        fontFamily: FONT,
        fontSize: taille,
        fontWeight: poids,
        lineHeight: 1.02,
        letterSpacing: -taille * 0.035,
        color: couleur,
        opacity: out,
        textShadow: "0 6px 40px rgba(0,0,0,.55)",
        translate: `0px ${(1 - out) * -30}px`,
      }}
    >
      {lignes.map((l, li) => (
        <div key={li}>
          {l.split(" ").map((m, mi) => {
            const d = from + n++ * pas;
            const accent = m.startsWith("*");
            const mot = m.replace(/\*/g, "");
            return (
              <span
                key={mi}
                style={{
                  display: "inline-block",
                  marginRight: taille * 0.24,
                  color: accent ? C.accent : undefined,
                  opacity: ip(f, [d, d + 7], [0, 1]),
                  translate: `0px ${ip(f, [d, d + 14], [taille * 0.55, 0])}px`,
                  filter: `blur(${ip(f, [d, d + 10], [14, 0])}px)`,
                }}
              >
                {mot}
              </span>
            );
          })}
        </div>
      ))}
    </div>
  );
};

/** Téléphone en 3D (perspective CSS) affichant de VRAIES captures de l'app.
    Les écrans se fondent l'un dans l'autre (ecrans[i].a = image d'apparition). */
export const Tel3D: React.FC<{
  ecrans: { src: string; a: number }[];
  x: number;
  y: number;
  w?: number;
  rotY?: number;
  rotX?: number;
  rotZ?: number;
  echelle?: number;
  opacite?: number;
}> = ({ ecrans, x, y, w = 520, rotY = 0, rotX = 0, rotZ = 0, echelle = 1, opacite = 1 }) => {
  const f = useCurrentFrame();
  const h = w * 2.164; // ratio des captures 1170×2532
  const pad = w * 0.032;
  // reflet qui glisse selon la rotation
  const reflet = 50 + rotY * 2.2;
  return (
    <div
      style={{
        position: "absolute",
        left: x - w / 2,
        top: y - h / 2,
        width: w,
        height: h,
        perspective: 2600,
        opacity: opacite,
      }}
    >
      <div
        style={{
          width: "100%",
          height: "100%",
          transformStyle: "preserve-3d",
          transform: `rotateX(${rotX}deg) rotateY(${rotY}deg) rotateZ(${rotZ}deg) scale(${echelle})`,
          borderRadius: w * 0.16,
          background: "linear-gradient(140deg, #3a3a3a, #121212 40%, #262626)",
          padding: pad,
          boxSizing: "border-box",
          boxShadow: `${-rotY * 1.4}px 60px 120px rgba(0,0,0,.7), ${-rotY * 0.25}px 0 0 2px #444, 0 0 90px rgba(0,214,79,.18)`,
        }}
      >
        <div
          style={{
            position: "relative",
            width: "100%",
            height: "100%",
            borderRadius: w * 0.13,
            overflow: "hidden",
            background: "#000",
          }}
        >
          {ecrans.map((e, i) => {
            const fin = ecrans[i + 1]?.a;
            const op =
              i === 0
                ? 1
                : ip(f, [e.a, e.a + 8], [0, 1]);
            if (fin !== undefined && f > fin + 10) return null;
            return (
              <Img
                key={e.src}
                src={staticFile(`ecrans/${e.src}.jpg`)}
                style={{
                  position: "absolute",
                  inset: 0,
                  width: "100%",
                  height: "100%",
                  objectFit: "cover",
                  opacity: op,
                  scale: i === 0 ? 1 : ip(f, [e.a, e.a + 12], [1.04, 1]),
                }}
              />
            );
          })}
          {/* île dynamique */}
          <div
            style={{
              position: "absolute",
              top: w * 0.03,
              left: "50%",
              marginLeft: -w * 0.13,
              width: w * 0.26,
              height: w * 0.07,
              borderRadius: w * 0.035,
              background: "#000",
            }}
          />
          {/* reflet vitre */}
          <div
            style={{
              position: "absolute",
              inset: 0,
              background: `linear-gradient(115deg, rgba(255,255,255,0) ${reflet - 18}%, rgba(255,255,255,.16) ${reflet}%, rgba(255,255,255,0) ${reflet + 14}%)`,
              mixBlendMode: "screen",
            }}
          />
        </div>
      </div>
    </div>
  );
};

/** Badge NFC Fidelo (objet physique du kit). */
export const Badge: React.FC<{
  label: string;
  fond: string;
  encre: string;
  x: number;
  y: number;
  taille?: number;
  rot?: number;
  style?: React.CSSProperties;
}> = ({ label, fond, encre, x, y, taille = 260, rot = 0, style }) => (
  <div
    style={{
      position: "absolute",
      left: x - taille / 2,
      top: y - taille / 2,
      width: taille,
      height: taille,
      borderRadius: taille * 0.22,
      background: fond,
      display: "flex",
      flexDirection: "column",
      alignItems: "center",
      justifyContent: "center",
      gap: taille * 0.03,
      fontFamily: FONT,
      transform: `rotate(${rot}deg)`,
      boxShadow:
        "0 30px 70px rgba(0,0,0,.6), inset 0 2px 0 rgba(255,255,255,.25)",
      ...style,
    }}
  >
    <svg
      width={taille * 0.36}
      height={taille * 0.36}
      viewBox="0 0 24 24"
      fill="none"
      stroke={encre}
      strokeWidth={2}
      strokeLinecap="round"
    >
      <path d="M6 8.5a5 5 0 0 1 0 7" />
      <path d="M9.5 6a8.5 8.5 0 0 1 0 12" />
      <path d="M13 3.5a12 12 0 0 1 0 17" />
      <circle cx={3.5} cy={12} r={1.3} fill={encre} stroke="none" />
    </svg>
    <div
      style={{
        fontSize: taille * 0.12,
        fontWeight: 800,
        color: encre,
        letterSpacing: 2,
      }}
    >
      {label}
    </div>
    <div
      style={{
        fontSize: taille * 0.07,
        fontWeight: 600,
        color: encre,
        opacity: 0.7,
      }}
    >
      Fidelo
    </div>
  </div>
);

/** Ondes NFC au contact. */
export const Contact: React.FC<{ from: number; x: number; y: number }> = ({
  from,
  x,
  y,
}) => {
  const f = useCurrentFrame();
  return (
    <>
      {[0, 7, 14].map((d) => {
        const p = ip(f, [from + d, from + d + 28], [0, 1]);
        const r = 70 + p * 300;
        return (
          <div
            key={d}
            style={{
              position: "absolute",
              left: x - r,
              top: y - r,
              width: r * 2,
              height: r * 2,
              borderRadius: "50%",
              border: `5px solid ${C.accent}`,
              opacity: f < from + d ? 0 : (1 - p) * 0.9,
              boxShadow: `0 0 40px ${C.accent}`,
            }}
          />
        );
      })}
    </>
  );
};

/** Notification iOS (verre dépoli) envoyée par le commerce. */
export const Notification: React.FC<{
  from: number;
  titre: string;
  texte: string;
  top: number;
  app?: string;
}> = ({ from, titre, texte, top, app = "CAFÉ LUMIÈRE" }) => {
  const f = useCurrentFrame();
  const p = ip(f, [from, from + 18], [0, 1], BOUNCE);
  return (
    <div
      style={{
        position: "absolute",
        top: top + (1 - p) * -260,
        left: 50,
        right: 50,
        opacity: ip(f, [from, from + 6], [0, 1]),
        scale: 0.9 + p * 0.1,
        borderRadius: 52,
        background: "rgba(40,40,40,.72)",
        backdropFilter: "blur(30px)",
        border: "1px solid rgba(255,255,255,.12)",
        padding: "34px 38px",
        fontFamily: FONT,
        boxShadow: "0 30px 90px rgba(0,0,0,.55)",
      }}
    >
      <div style={{ display: "flex", alignItems: "center", gap: 18 }}>
        <Logo size={64} />
        <div
          style={{
            fontSize: 30,
            fontWeight: 700,
            color: "#d6d6d6",
            letterSpacing: 1.5,
          }}
        >
          {app}
        </div>
        <div style={{ marginLeft: "auto", fontSize: 28, color: "#9a9a9a" }}>
          maintenant
        </div>
      </div>
      <div
        style={{ marginTop: 16, fontSize: 46, fontWeight: 700, color: "#fff" }}
      >
        {titre}
      </div>
      <div
        style={{
          marginTop: 6,
          fontSize: 38,
          color: "#e2e2e2",
          lineHeight: 1.28,
        }}
      >
        {texte}
      </div>
    </div>
  );
};

/** Pastille d'étiquette (« 01 · Inscription NFC »). */
export const Etiquette: React.FC<{ n: string; texte: string; from?: number }> = ({
  n,
  texte,
  from = 0,
}) => {
  const f = useCurrentFrame();
  return (
    <div
      style={{
        position: "absolute",
        top: 120,
        left: 0,
        right: 0,
        display: "flex",
        justifyContent: "center",
        opacity: ip(f, [from, from + 10], [0, 1]),
        translate: `0px ${ip(f, [from, from + 14], [-20, 0])}px`,
      }}
    >
      <div
        style={{
          display: "flex",
          alignItems: "center",
          gap: 16,
          padding: "14px 28px 14px 16px",
          borderRadius: 999,
          background: "rgba(0,0,0,.55)",
          backdropFilter: "blur(16px)",
          border: "1px solid rgba(255,255,255,.14)",
          fontFamily: FONT,
          fontSize: 32,
          fontWeight: 700,
          color: "#fff",
        }}
      >
        <span
          style={{
            background: C.accent,
            color: "#000",
            borderRadius: 999,
            padding: "4px 14px",
            fontWeight: 800,
          }}
        >
          {n}
        </span>
        {texte}
      </div>
    </div>
  );
};

/** Light leak (WebGL) pour les coupes. */
export const LightLeak: React.FC<{ seed?: number; hueShift?: number }> = ({
  seed = 0,
  hueShift = 0,
}) => {
  const frame = useCurrentFrame();
  const { durationInFrames, height, width } = useVideoConfig();
  return (
    <Solid
      width={width}
      height={height}
      effects={[
        lightLeak({
          seed,
          hueShift,
          progress: interpolate(frame, [0, durationInFrames - 1], [0, 1], {
            extrapolateLeft: "clamp",
            extrapolateRight: "clamp",
          }),
        }),
      ]}
    />
  );
};

/** Courbe d'arrivée du téléphone : bascule 3D → face. */
export const arrivee = (f: number, from: number, dur = 26) =>
  ip(f, [from, from + dur], [0, 1], EASE_OUT);

/** Effet sonore ponctuel. */
export const Sfx: React.FC<{ a: number; son: string; vol?: number }> = ({
  a,
  son,
  vol = 0.5,
}) => (
  <Sequence from={a} layout="none">
    <Audio src={staticFile(`sfx/${son}.wav`)} volume={vol} />
  </Sequence>
);
