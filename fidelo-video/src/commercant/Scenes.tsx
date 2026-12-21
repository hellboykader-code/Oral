/* Vidéo n° 2 — « Pourquoi Fidelo pour votre commerce » (9:16).
   Point de vue du COMMERÇANT : ce que Fidelo lui apporte, sans chiffre inventé
   (les nombres du bilan sont affichés comme un EXEMPLE). */
import { AbsoluteFill, Img, Sequence, staticFile, useCurrentFrame } from "remotion";
import { arrivee, Etiquette, Mots, Notification, Plan, Sfx, Tel3D } from "../cine";
import { Logo } from "../Logo";
import { BOUNCE, C, FONT, ip } from "../theme";

/* 1 · Accroche */
export const CAccroche: React.FC = () => (
  <AbsoluteFill>
    <Plan clip="41856" zoom={[1.04, 1.18]} sombre={0.25} />
    <Mots texte={"Vous servez\nvos clients."} top={1160} from={6} taille={112} sortie={128} />
    <Mots
      texte={"*Fidelo* les fait\n*revenir.*"}
      top={1420}
      from={52}
      taille={100}
      sortie={128}
    />
    <Sfx a={50} son="whoosh" vol={0.35} />
  </AbsoluteFill>
);

/* 2 · L'habitué fait vivre le commerce */
export const CHabitue: React.FC = () => (
  <AbsoluteFill>
    <Plan clip="41222" zoom={[1.02, 1.14]} sombre={0.3} originX={45} />
    <Mots texte={"Un client de passage,\nc'est bien."} top={250} from={6} taille={80} poids={700} />
    <Mots
      texte={"Un *habitué*,\nc'est ce qui fait\n*vivre* votre commerce."}
      top={1250}
      from={74}
      taille={92}
    />
  </AbsoluteFill>
);

/* 3 · Points → cadeau choisi par le commerçant */
export const CPoints: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 0, 30);
  const b = arrivee(f, 96, 28);
  return (
    <AbsoluteFill>
      <Plan clip="3574" sombre={0.55} flou={10} zoom={[1.15, 1.25]} />
      <Etiquette n="01" texte="Ils reviennent" />
      <Mots texte={"Chaque achat :\n*+1* *point.*"} top={230} from={4} taille={100} />
      <Tel3D
        ecrans={[
          { src: "carte8", a: 0 },
          { src: "s05", a: 40 },
        ]}
        x={330 - (1 - a) * 700}
        y={1160}
        w={390}
        rotY={24 - ip(f, [0, 190], [0, 8])}
        rotZ={-4}
      />
      <Tel3D
        ecrans={[{ src: "s06", a: 0 }]}
        x={760 + (1 - b) * 700}
        y={1230}
        w={390}
        rotY={-24 + ip(f, [96, 190], [0, 6])}
        rotZ={4}
      />
      <Mots texte="Le cadeau ? *Vous* le choisissez." top={1730} from={100} taille={60} poids={700} />
      <Sfx a={40} son="ding" vol={0.4} />
      <Sfx a={96} son="switch" vol={0.45} />
    </AbsoluteFill>
  );
};

/* 4 · Relance automatique des absents */
export const CRelance: React.FC = () => {
  const f = useCurrentFrame();
  return (
    <AbsoluteFill>
      <Plan clip="43270" sombre={0.3} zoom={[1.02, 1.14]} />
      <Etiquette n="02" texte="Relance automatique" />
      <Mots texte={"Un habitué *absent*\ndepuis 30 jours ?"} top={230} from={4} taille={84} sortie={80} />
      <Sequence from={74} layout="none">
        <Notification
          from={0}
          top={260}
          app="VOTRE COMMERCE"
          titre="Vous nous manquez Karim 💚"
          texte="Repassez nous voir — 1 point vous attend sur votre carte 🎁"
        />
        <Sfx a={0} son="ding" vol={0.45} />
      </Sequence>
      <Mots texte={"Relancé\n*tout seul.*"} top={1450} from={110} taille={120} />
      <div
        style={{
          position: "absolute",
          top: 1740,
          left: 0,
          right: 0,
          textAlign: "center",
          fontFamily: FONT,
          fontSize: 36,
          fontWeight: 500,
          color: "#cfcfcf",
          opacity: ip(f, [140, 152], [0, 1]),
        }}
      >
        Une seule fois par absence · avec le cadeau de votre choix
      </div>
    </AbsoluteFill>
  );
};

/* Téléphone affichant le tableau « En 2 étapes » (Wallet puis avis Google). */
const Etape: React.FC<{
  n: number;
  titre: string;
  bouton: string;
  on: number;
  fait: number;
  f: number;
  etoiles?: boolean;
}> = ({ n, titre, bouton, on, fait, f, etoiles }) => {
  const actif = ip(f, [on, on + 8], [0.35, 1]);
  const ok = f >= fait;
  return (
    <div
      style={{
        borderRadius: 26,
        padding: 20,
        background: "#141414",
        border: `2px solid ${actif > 0.9 && !ok ? C.accent : "#262626"}`,
        opacity: actif,
        marginTop: 14,
      }}
    >
      <div style={{ display: "flex", alignItems: "center", gap: 14 }}>
        <div
          style={{
            width: 40,
            height: 40,
            borderRadius: 20,
            background: ok ? C.accent : "#2a2a2a",
            color: ok ? "#000" : "#fff",
            display: "flex",
            alignItems: "center",
            justifyContent: "center",
            fontSize: 22,
            fontWeight: 800,
          }}
        >
          {ok ? "✓" : n}
        </div>
        <div style={{ fontSize: 24, fontWeight: 700, color: "#fff" }}>{titre}</div>
      </div>
      {etoiles ? (
        <div style={{ marginTop: 10, fontSize: 34, color: "#fbbc04", letterSpacing: 4 }}>
          ★★★★★
        </div>
      ) : null}
      <div
        style={{
          marginTop: 12,
          borderRadius: 999,
          padding: "14px 0",
          textAlign: "center",
          background: ok ? "#1f1f1f" : C.accent,
          color: ok ? C.accent : "#000",
          fontSize: 22,
          fontWeight: 800,
          scale: f >= fait - 6 && f < fait ? 0.95 : 1,
        }}
      >
        {ok ? "C'est fait ✓" : bouton}
      </div>
    </div>
  );
};

/* 5 · Avis Google (sans contrepartie) */
export const CAvis: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 6, 30);
  const w = 470;
  return (
    <AbsoluteFill>
      <Plan clip="41174" sombre={0.45} flou={6} zoom={[1.0, 1.1]} originX={40} />
      <Etiquette n="03" texte="Avis Google" />
      <Mots texte={"Plus de fidèles,\nplus d'*avis* *Google.*"} top={230} from={4} taille={92} />
      <div
        style={{
          position: "absolute",
          left: 540 - w / 2,
          top: 520 + (1 - a) * 1300,
          width: w,
          height: w * 2.05,
          borderRadius: w * 0.15,
          background: "linear-gradient(140deg, #3a3a3a, #121212 40%, #262626)",
          padding: 14,
          boxSizing: "border-box",
          boxShadow: "0 60px 120px rgba(0,0,0,.7), 0 0 90px rgba(0,214,79,.18)",
          rotate: `${ip(f, [6, 190], [-3, 2])}deg`,
          scale: 1.18,
          transformOrigin: "50% 0%",
        }}
      >
        <div
          style={{
            position: "relative",
            width: "100%",
            height: "100%",
            borderRadius: w * 0.125,
            overflow: "hidden",
            background: "#000",
            fontFamily: FONT,
          }}
        >
          <Img
            src={staticFile("ecrans/carte10.jpg")}
            style={{
              position: "absolute",
              inset: 0,
              width: "100%",
              height: "100%",
              objectFit: "cover",
              opacity: 0.45,
            }}
          />
          <div
            style={{
              position: "absolute",
              left: 0,
              right: 0,
              bottom: 0,
              borderRadius: "34px 34px 0 0",
              background: "#0b0b0b",
              padding: "26px 22px 34px",
              translate: `0px ${ip(f, [30, 50], [500, 0], BOUNCE)}px`,
            }}
          >
            <div style={{ width: 60, height: 6, borderRadius: 3, background: "#333", margin: "0 auto 18px" }} />
            <div style={{ fontSize: 34, fontWeight: 800, color: "#fff" }}>
              +1 point, Sarah ! 🎉
            </div>
            <div style={{ fontSize: 21, color: C.muted, marginTop: 4 }}>
              2 petites choses…
            </div>
            <Etape n={1} titre="Gardez votre carte" bouton="Ajouter à Google Wallet" on={40} fait={92} f={f} />
            <Etape
              n={2}
              titre="Dites-nous ce que vous en pensez"
              bouton="Laisser un avis Google"
              on={96}
              fait={150}
              f={f}
              etoiles
            />
          </div>
        </div>
      </div>
      <div
        style={{
          position: "absolute",
          top: 1760,
          left: 0,
          right: 0,
          textAlign: "center",
          fontFamily: FONT,
          fontSize: 34,
          fontWeight: 500,
          color: "#cfcfcf",
          opacity: ip(f, [120, 132], [0, 1]),
        }}
      >
        Toujours sans contrepartie — comme le veut Google.
      </div>
      <Sfx a={92} son="mouse-click" vol={0.5} />
      <Sfx a={150} son="ding" vol={0.4} />
    </AbsoluteFill>
  );
};

/* 6 · Bilan mensuel par e-mail */
const TUILES: [string, number, boolean][] = [
  ["passages", 312, true],
  ["nouveaux clients", 41, false],
  ["revenus grâce\nà la relance", 9, false],
  ["avis Google\nouverts", 27, false],
];

export const CBilan: React.FC = () => {
  const f = useCurrentFrame();
  const a = arrivee(f, 10, 30);
  return (
    <AbsoluteFill
      style={{
        background: "radial-gradient(70% 45% at 50% 60%, rgba(0,214,79,.2) 0%, #000 70%)",
      }}
    >
      <Etiquette n="04" texte="Bilan mensuel" />
      <Mots texte={"Chaque mois,\n*votre bilan.*"} top={230} from={4} taille={104} />
      <div
        style={{
          position: "absolute",
          left: 90,
          right: 90,
          top: 620 + (1 - a) * 900,
          borderRadius: 48,
          background: "#0d0d0d",
          border: "2px solid #1f1f1f",
          padding: 44,
          fontFamily: FONT,
          boxShadow: "0 50px 120px rgba(0,0,0,.6)",
          rotate: `${ip(f, [10, 190], [2, -1])}deg`,
        }}
      >
        <div style={{ display: "flex", alignItems: "center", gap: 16 }}>
          <Logo size={56} />
          <div style={{ fontSize: 34, fontWeight: 800, color: "#fff" }}>Fidelo</div>
          <div
            style={{
              marginLeft: "auto",
              fontSize: 24,
              fontWeight: 700,
              color: "#000",
              background: "#fff",
              borderRadius: 999,
              padding: "6px 18px",
            }}
          >
            EXEMPLE
          </div>
        </div>
        <div style={{ fontSize: 46, fontWeight: 800, color: "#fff", marginTop: 26 }}>
          Votre mois de novembre
        </div>
        <div
          style={{
            display: "grid",
            gridTemplateColumns: "1fr 1fr",
            gap: 20,
            marginTop: 28,
          }}
        >
          {TUILES.map(([lib, val, fort], i) => {
            const d = 40 + i * 12;
            const v = Math.round(ip(f, [d, d + 36], [0, val]));
            return (
              <div
                key={lib}
                style={{
                  borderRadius: 30,
                  padding: "26px 26px 22px",
                  background: fort ? C.accent : "#1b1b1b",
                  color: fort ? "#000" : "#fff",
                  opacity: ip(f, [d, d + 8], [0, 1]),
                  scale: ip(f, [d, d + 14], [0.9, 1], BOUNCE),
                }}
              >
                <div style={{ fontSize: 76, fontWeight: 800, lineHeight: 1 }}>{v}</div>
                <div
                  style={{
                    fontSize: 26,
                    fontWeight: 600,
                    marginTop: 8,
                    whiteSpace: "pre-line",
                    opacity: fort ? 0.75 : 0.6,
                  }}
                >
                  {lib}
                </div>
              </div>
            );
          })}
        </div>
      </div>
      <Mots
        texte={"Vous savez ce que\nFidelo vous *rapporte.*"}
        top={1700}
        from={120}
        taille={56}
        poids={700}
      />
      <Sfx a={40} son="page-turn" vol={0.4} />
    </AbsoluteFill>
  );
};

/* 7 · Simple : sans appli, sans commission */
const POINTS = [
  "Aucune appli pour vos clients",
  "Sans commission sur vos ventes",
  "Un QR code sur le comptoir",
];

export const CSimple: React.FC = () => {
  const f = useCurrentFrame();
  return (
    <AbsoluteFill>
      <Plan clip="813" sombre={0.6} flou={8} zoom={[1.1, 1.2]} />
      <Mots texte={"Et pour vous ?\nRien de *compliqué.*"} top={300} from={4} taille={96} />
      <div style={{ position: "absolute", top: 800, left: 90, right: 90 }}>
        {POINTS.map((t, i) => {
          const d = 30 + i * 40;
          return (
            <div
              key={t}
              style={{
                display: "flex",
                alignItems: "center",
                gap: 30,
                marginBottom: 46,
                opacity: ip(f, [d, d + 10], [0, 1]),
                translate: `${ip(f, [d, d + 18], [-60, 0])}px 0px`,
              }}
            >
              <div
                style={{
                  width: 92,
                  height: 92,
                  flex: "none",
                  borderRadius: 46,
                  background: C.accent,
                  color: "#000",
                  display: "flex",
                  alignItems: "center",
                  justifyContent: "center",
                  fontFamily: FONT,
                  fontSize: 54,
                  fontWeight: 800,
                  scale: ip(f, [d, d + 16], [0.4, 1], BOUNCE),
                }}
              >
                ✓
              </div>
              <div style={{ fontFamily: FONT, fontSize: 58, fontWeight: 700, color: "#fff", lineHeight: 1.1 }}>
                {t}
              </div>
            </div>
          );
        })}
      </div>
      <Sfx a={30} son="switch" vol={0.35} />
      <Sfx a={70} son="switch" vol={0.35} />
      <Sfx a={110} son="switch" vol={0.35} />
    </AbsoluteFill>
  );
};
