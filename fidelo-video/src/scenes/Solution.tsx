/* Scène 3 — la solution : Fidelo, démontré en 4 écrans. */
import { AbsoluteFill, Sequence, staticFile, useCurrentFrame } from "remotion";
import { Audio } from "@remotion/media";
import { Logo } from "../Logo";
import { BOUNCE, C, EASE_IN, FONT, SPRING, ip } from "../theme";

// fenêtres des 4 écrans du téléphone (images de la scène)
const A = 70; // scan
const B = 150; // +1 point
const CC = 228; // carte cadeau
const D = 300; // relance
const FIN = 360;

/** opacité d'un écran visible entre [from, to[ avec fondu de 8 images. */
const fenetre = (f: number, from: number, to: number) =>
  ip(f, [from, from + 8], [0, 1]) * (to >= FIN ? 1 : ip(f, [to, to + 8], [1, 0]));

// motif QR déterministe (21×21)
const QR = Array.from({ length: 21 * 21 }, (_, i) => {
  const x = i % 21;
  const y = Math.floor(i / 21);
  const coin = (cx: number, cy: number) =>
    x >= cx && x < cx + 7 && y >= cy && y < cy + 7 &&
    (x === cx || x === cx + 6 || y === cy || y === cy + 6 ||
      (x >= cx + 2 && x <= cx + 4 && y >= cy + 2 && y <= cy + 4));
  if (coin(0, 0) || coin(14, 0) || coin(0, 14)) return true;
  if ((x < 8 && y < 8) || (x > 12 && y < 8) || (x < 8 && y > 12)) return false;
  return ((x * 7 + y * 13 + x * y) % 5) < 2;
});

const EcranScan: React.FC<{ f: number }> = ({ f }) => {
  const ligne = ip(f, [A + 10, A + 60], [0, 1], (t) => t);
  const flash = ip(f, [A + 62, A + 66, A + 76], [0, 0.9, 0]);
  return (
    <AbsoluteFill style={{ background: "#050505", alignItems: "center" }}>
      <div style={{ marginTop: 110, fontSize: 44, fontWeight: 700, color: C.text }}>Scanner</div>
      <div style={{ marginTop: 10, fontSize: 28, color: C.muted }}>Visez la carte du client</div>
      <div style={{ position: "relative", marginTop: 90, width: 400, height: 400 }}>
        {/* carte client sous la caméra */}
        <div
          style={{
            position: "absolute",
            inset: 50,
            background: "#fff",
            borderRadius: 18,
            padding: 22,
            display: "grid",
            gridTemplateColumns: "repeat(21, 1fr)",
            rotate: "-3deg",
          }}
        >
          {QR.map((on, i) => (
            <div key={i} style={{ background: on ? "#000" : "transparent" }} />
          ))}
        </div>
        {/* coins verts du viseur */}
        {[0, 1, 2, 3].map((k) => (
          <div
            key={k}
            style={{
              position: "absolute",
              width: 80,
              height: 80,
              [k < 2 ? "top" : "bottom"]: 0,
              [k % 2 === 0 ? "left" : "right"]: 0,
              borderColor: C.accent,
              borderStyle: "solid",
              borderWidth: 0,
              [k < 2 ? "borderTopWidth" : "borderBottomWidth"]: 10,
              [k % 2 === 0 ? "borderLeftWidth" : "borderRightWidth"]: 10,
              borderRadius: 18,
            }}
          />
        ))}
        <div
          style={{
            position: "absolute",
            left: 24,
            right: 24,
            top: 30 + ligne * 340,
            height: 6,
            borderRadius: 3,
            background: C.accent,
            boxShadow: `0 0 30px ${C.accent}`,
            opacity: f < A + 62 ? 1 : 0,
          }}
        />
      </div>
      <AbsoluteFill style={{ background: "#fff", opacity: flash }} />
    </AbsoluteFill>
  );
};

const EcranPoint: React.FC<{ f: number }> = ({ f }) => (
  <AbsoluteFill style={{ background: C.accent, alignItems: "center", justifyContent: "center" }}>
    <div
      style={{
        width: 190,
        height: 190,
        borderRadius: 95,
        background: "#000",
        display: "flex",
        alignItems: "center",
        justifyContent: "center",
        scale: ip(f, [B, B + 16], [0.2, 1], BOUNCE),
      }}
    >
      <svg width={100} height={100} viewBox="0 0 24 24">
        <path
          d="M5 12.5l4.5 4.5L19 7.5"
          fill="none"
          stroke={C.accent}
          strokeWidth={3}
          strokeLinecap="round"
          strokeLinejoin="round"
          strokeDasharray={24}
          strokeDashoffset={ip(f, [B + 6, B + 18], [24, 0])}
        />
      </svg>
    </div>
    <div
      style={{
        marginTop: 50,
        fontSize: 120,
        fontWeight: 800,
        color: "#000",
        letterSpacing: -3,
        translate: `0px ${ip(f, [B + 4, B + 18], [40, 0])}px`,
        opacity: ip(f, [B + 4, B + 14], [0, 1]),
      }}
    >
      +1 point
    </div>
    <div style={{ fontSize: 40, fontWeight: 600, color: "#000", opacity: 0.75 }}>Sarah</div>
    <div style={{ width: 380, marginTop: 50 }}>
      <div style={{ height: 22, borderRadius: 11, background: "rgba(0,0,0,.18)", overflow: "hidden" }}>
        <div
          style={{
            height: "100%",
            borderRadius: 11,
            background: "#000",
            width: `${ip(f, [B + 14, B + 34], [80, 90])}%`,
          }}
        />
      </div>
      <div style={{ marginTop: 16, textAlign: "center", fontSize: 32, fontWeight: 700, color: "#000" }}>
        9 / 10 avant le cadeau
      </div>
    </div>
  </AbsoluteFill>
);

const EcranCarte: React.FC<{ f: number }> = ({ f }) => {
  const remplis = f < CC + 12 ? 9 : 10;
  const banniere = ip(f, [CC + 26, CC + 40], [0, 1], SPRING);
  return (
    <AbsoluteFill style={{ background: "#050505", alignItems: "center" }}>
      <div style={{ marginTop: 110, fontSize: 28, color: C.muted, letterSpacing: 3 }}>MA CARTE</div>
      <div
        style={{
          marginTop: 30,
          width: 440,
          borderRadius: 40,
          background: C.surface,
          padding: 36,
          boxSizing: "border-box",
        }}
      >
        <div style={{ display: "flex", alignItems: "center", gap: 18 }}>
          <Logo size={64} />
          <div>
            <div style={{ fontSize: 34, fontWeight: 700, color: C.text }}>Votre commerce</div>
            <div style={{ fontSize: 24, color: C.muted }}>Carte de fidélité</div>
          </div>
        </div>
        <div style={{ display: "grid", gridTemplateColumns: "repeat(5, 1fr)", gap: 16, marginTop: 36 }}>
          {Array.from({ length: 10 }).map((_, i) => {
            const nouveau = i === 9;
            return (
              <div
                key={i}
                style={{
                  aspectRatio: "1",
                  borderRadius: "50%",
                  background: i < remplis ? C.accent : C.track,
                  scale: nouveau && remplis === 10 ? ip(f, [CC + 12, CC + 24], [0.3, 1], BOUNCE) : 1,
                }}
              />
            );
          })}
        </div>
        <div style={{ marginTop: 26, fontSize: 30, fontWeight: 700, color: C.text }}>
          {remplis} / 10 points
        </div>
      </div>
      <div
        style={{
          marginTop: 40,
          width: 440,
          borderRadius: 32,
          background: C.accent,
          padding: "30px 32px",
          boxSizing: "border-box",
          opacity: banniere,
          translate: `0px ${(1 - banniere) * 80}px`,
        }}
      >
        <div style={{ fontSize: 42, fontWeight: 800, color: "#000" }}>Cadeau débloqué{"\u00a0"}!</div>
        <div style={{ fontSize: 28, fontWeight: 500, color: "#000", opacity: 0.75, marginTop: 6 }}>
          Montrez votre carte en caisse
        </div>
      </div>
    </AbsoluteFill>
  );
};

const EcranRelance: React.FC<{ f: number }> = ({ f }) => {
  const notif = ip(f, [D + 8, D + 24], [0, 1], BOUNCE);
  return (
    <AbsoluteFill
      style={{
        background: "radial-gradient(120% 80% at 50% 0%, #0c3a1f 0%, #050505 70%)",
        alignItems: "center",
      }}
    >
      <div style={{ marginTop: 130, fontSize: 150, fontWeight: 600, color: C.text, letterSpacing: -4 }}>
        10:42
      </div>
      <div style={{ fontSize: 32, color: C.muted }}>samedi</div>
      <div
        style={{
          marginTop: 70,
          width: 470,
          borderRadius: 34,
          background: "rgba(40,40,40,.92)",
          padding: 26,
          boxSizing: "border-box",
          opacity: notif,
          translate: `0px ${(1 - notif) * -260}px`,
        }}
      >
        <div style={{ display: "flex", alignItems: "center", gap: 14 }}>
          <Logo size={44} />
          <div style={{ fontSize: 24, fontWeight: 600, color: C.muted, letterSpacing: 1 }}>
            VOTRE COMMERCE
          </div>
          <div style={{ marginLeft: "auto", fontSize: 22, color: C.faint }}>maintenant</div>
        </div>
        <div style={{ marginTop: 16, fontSize: 36, fontWeight: 700, color: C.text }}>
          On vous attend !
        </div>
        <div style={{ marginTop: 6, fontSize: 28, color: "#cfcfcf", lineHeight: 1.3 }}>
          Votre café est offert cette semaine.
        </div>
      </div>
    </AbsoluteFill>
  );
};

const ETAPES = [
  { from: A, n: "1", t: "Vous scannez sa carte." },
  { from: B, n: "2", t: "Il gagne des points." },
  { from: CC, n: "3", t: "Il revient pour son cadeau." },
  { from: D, n: "4", t: "Vous relancez les absents." },
];

export const Solution: React.FC = () => {
  const f = useCurrentFrame();
  // 0-60 : prise de pouvoir verte, puis retour au noir avec le téléphone
  const vert = ip(f, [0, 16], [0, 1]) * ip(f, [48, 64], [1, 0], EASE_IN);

  return (
    <AbsoluteFill style={{ background: C.bg, fontFamily: FONT }}>
      {/* en-tête marque + titre */}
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
          opacity: ip(f, [58, 70], [0, 1]),
        }}
      >
        <Logo size={76} />
        <div style={{ fontSize: 64, fontWeight: 800, color: C.text, letterSpacing: -1.5 }}>Fidelo</div>
      </div>
      <div
        style={{
          position: "absolute",
          top: 250,
          left: 80,
          right: 80,
          textAlign: "center",
          fontSize: 84,
          fontWeight: 700,
          lineHeight: 1.05,
          color: C.text,
          opacity: ip(f, [64, 76], [0, 1]),
          translate: `0px ${ip(f, [64, 80], [30, 0])}px`,
        }}
      >
        Chaque passage devient <span style={{ color: C.accent }}>un retour.</span>
      </div>

      {/* téléphone */}
      <div
        style={{
          position: "absolute",
          top: 500,
          left: 270,
          width: 540,
          height: 1080,
          borderRadius: 80,
          background: C.surface,
          padding: 14,
          boxSizing: "border-box",
          opacity: ip(f, [62, 76], [0, 1]),
          translate: `0px ${ip(f, [62, 84], [220, 0])}px`,
          boxShadow: `0 40px 120px rgba(0,214,79,.18)`,
        }}
      >
        <div style={{ position: "relative", width: "100%", height: "100%", borderRadius: 66, overflow: "hidden", background: "#050505" }}>
          <AbsoluteFill style={{ opacity: fenetre(f, A, B) }}>
            <EcranScan f={f} />
          </AbsoluteFill>
          <AbsoluteFill style={{ opacity: fenetre(f, B, CC) }}>
            <EcranPoint f={f} />
          </AbsoluteFill>
          <AbsoluteFill style={{ opacity: fenetre(f, CC, D) }}>
            <EcranCarte f={f} />
          </AbsoluteFill>
          <AbsoluteFill style={{ opacity: fenetre(f, D, FIN) }}>
            <EcranRelance f={f} />
          </AbsoluteFill>
          {/* encoche */}
          <div style={{ position: "absolute", top: 20, left: 196, width: 120, height: 34, borderRadius: 17, background: "#000" }} />
        </div>
      </div>

      {/* légendes des étapes */}
      {ETAPES.map((e, i) => {
        const to = i < ETAPES.length - 1 ? ETAPES[i + 1].from : FIN + 10;
        return (
          <div
            key={e.n}
            style={{
              position: "absolute",
              top: 1660,
              left: 80,
              right: 80,
              display: "flex",
              justifyContent: "center",
              alignItems: "center",
              gap: 24,
              opacity: ip(f, [e.from + 4, e.from + 14], [0, 1]) * ip(f, [to - 2, to + 6], [1, 0]),
              translate: `0px ${ip(f, [e.from + 4, e.from + 18], [30, 0])}px`,
            }}
          >
            <div
              style={{
                width: 76,
                height: 76,
                flex: "none",
                borderRadius: 38,
                background: C.accent,
                color: "#000",
                fontSize: 42,
                fontWeight: 800,
                display: "flex",
                alignItems: "center",
                justifyContent: "center",
              }}
            >
              {e.n}
            </div>
            <div style={{ fontSize: 54, fontWeight: 600, color: C.text }}>{e.t}</div>
          </div>
        );
      })}

      {/* prise de pouvoir verte */}
      <AbsoluteFill
        style={{
          background: C.accent,
          clipPath: `circle(${vert * 120}% at 50% 50%)`,
          alignItems: "center",
          justifyContent: "center",
        }}
      >
        <div
          style={{
            fontSize: 230,
            fontWeight: 800,
            color: "#000",
            letterSpacing: -8,
            scale: ip(f, [8, 26], [0.6, 1], BOUNCE),
          }}
        >
          Fidelo
        </div>
        <div style={{ fontSize: 56, fontWeight: 600, color: "#000", opacity: ip(f, [20, 30], [0, 0.8]) }}>
          la carte de fidélité moderne
        </div>
      </AbsoluteFill>

      <Sequence durationInFrames={20}>
        <Audio src={staticFile("sfx/whoosh.wav")} volume={0.6} />
      </Sequence>
      <Sequence from={A + 62} durationInFrames={20}>
        <Audio src={staticFile("sfx/mouse-click.wav")} volume={0.8} />
      </Sequence>
      <Sequence from={B} durationInFrames={60}>
        <Audio src={staticFile("sfx/ding.wav")} volume={0.45} />
      </Sequence>
      <Sequence from={CC + 12} durationInFrames={20}>
        <Audio src={staticFile("sfx/switch.wav")} volume={0.6} />
      </Sequence>
      <Sequence from={D + 8} durationInFrames={60}>
        <Audio src={staticFile("sfx/ding.wav")} volume={0.35} />
      </Sequence>
    </AbsoluteFill>
  );
};
