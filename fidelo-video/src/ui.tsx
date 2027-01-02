/* Briques visuelles partagées par les scènes « avantages ». */
import { AbsoluteFill } from "remotion";
import { Logo } from "./Logo";
import { C, FONT, ip } from "./theme";

/** Petit rappel de marque + titre de la scène (apparition au début). */
export const EnTete: React.FC<{
  f: number;
  children: React.ReactNode;
  top?: number;
}> = ({ f, children, top = 230 }) => (
  <>
    <div
      style={{
        position: "absolute",
        top: 110,
        left: 0,
        right: 0,
        display: "flex",
        justifyContent: "center",
        alignItems: "center",
        gap: 16,
      }}
    >
      <Logo size={56} />
      <div
        style={{
          fontFamily: FONT,
          fontSize: 46,
          fontWeight: 800,
          color: C.text,
          letterSpacing: -1,
        }}
      >
        Fidelo
      </div>
    </div>
    <div
      style={{
        position: "absolute",
        top,
        left: 80,
        right: 80,
        textAlign: "center",
        fontFamily: FONT,
        fontSize: 80,
        fontWeight: 700,
        lineHeight: 1.06,
        color: C.text,
        opacity: ip(f, [2, 14], [0, 1]),
        translate: `0px ${ip(f, [2, 18], [36, 0])}px`,
      }}
    >
      {children}
    </div>
  </>
);

export const Vert: React.FC<{ children: React.ReactNode }> = ({ children }) => (
  <span style={{ color: C.accent }}>{children}</span>
);

/** Ligne d'appui en bas de l'écran. */
export const Appui: React.FC<{
  f: number;
  from: number;
  children: React.ReactNode;
}> = ({ f, from, children }) => (
  <div
    style={{
      position: "absolute",
      top: 1690,
      left: 80,
      right: 80,
      textAlign: "center",
      fontFamily: FONT,
      fontSize: 50,
      fontWeight: 600,
      color: C.muted,
      opacity: ip(f, [from, from + 10], [0, 1]),
      translate: `0px ${ip(f, [from, from + 14], [24, 0])}px`,
    }}
  >
    {children}
  </div>
);

/** Téléphone (cadre + écran). Les enfants remplissent l'écran. */
export const Telephone: React.FC<{
  x: number;
  y: number;
  w?: number;
  style?: React.CSSProperties;
  children: React.ReactNode;
}> = ({ x, y, w = 500, style, children }) => (
  <div
    style={{
      position: "absolute",
      left: x,
      top: y,
      width: w,
      height: w * 2,
      borderRadius: w * 0.15,
      background: C.surface,
      padding: w * 0.026,
      boxSizing: "border-box",
      boxShadow: "0 40px 120px rgba(0,214,79,.16)",
      ...style,
    }}
  >
    <div
      style={{
        position: "relative",
        width: "100%",
        height: "100%",
        borderRadius: w * 0.125,
        overflow: "hidden",
        background: "#050505",
        fontFamily: FONT,
      }}
    >
      {children}
      <div
        style={{
          position: "absolute",
          top: w * 0.037,
          left: "50%",
          marginLeft: -w * 0.11,
          width: w * 0.22,
          height: w * 0.063,
          borderRadius: w * 0.032,
          background: "#000",
        }}
      />
    </div>
  </div>
);

/** Icône NFC (ondes). */
export const IconeNfc: React.FC<{ size: number; color: string }> = ({
  size,
  color,
}) => (
  <svg
    width={size}
    height={size}
    viewBox="0 0 24 24"
    fill="none"
    stroke={color}
    strokeWidth={2}
    strokeLinecap="round"
  >
    <path d="M6 8.5a5 5 0 0 1 0 7" />
    <path d="M9.5 6a8.5 8.5 0 0 1 0 12" />
    <path d="M13 3.5a12 12 0 0 1 0 17" />
    <circle cx={3.5} cy={12} r={1.3} fill={color} stroke="none" />
  </svg>
);

/** Badge NFC Fidelo. */
export const BadgeNfc: React.FC<{
  label: string;
  sous: string;
  fond: string;
  encre: string;
  style?: React.CSSProperties;
}> = ({ label, sous, fond, encre, style }) => (
  <div
    style={{
      width: 300,
      height: 300,
      borderRadius: 60,
      background: fond,
      display: "flex",
      flexDirection: "column",
      alignItems: "center",
      justifyContent: "center",
      gap: 6,
      fontFamily: FONT,
      boxShadow: "0 24px 60px rgba(0,0,0,.55)",
      ...style,
    }}
  >
    <IconeNfc size={110} color={encre} />
    <div
      style={{ fontSize: 40, fontWeight: 800, color: encre, letterSpacing: 1 }}
    >
      {label}
    </div>
    <div
      style={{
        fontSize: 21,
        fontWeight: 500,
        color: encre,
        opacity: 0.75,
        textAlign: "center",
        padding: "0 16px",
      }}
    >
      {sous}
    </div>
  </div>
);

/** Ondes concentriques au moment du contact. */
export const Ondes: React.FC<{
  f: number;
  from: number;
  x: number;
  y: number;
}> = ({ f, from, x, y }) => (
  <>
    {[0, 8, 16].map((d) => {
      const p = ip(f, [from + d, from + d + 26], [0, 1]);
      return (
        <div
          key={d}
          style={{
            position: "absolute",
            left: x - 60 - p * 180,
            top: y - 60 - p * 180,
            width: 120 + p * 360,
            height: 120 + p * 360,
            borderRadius: "50%",
            border: `6px solid ${C.accent}`,
            opacity: f < from + d ? 0 : (1 - p) * 0.9,
          }}
        />
      );
    })}
  </>
);

/** Notification façon écran verrouillé (k = facteur d'échelle des tailles). */
export const Notif: React.FC<{
  titre: string;
  texte: string;
  w?: number;
  k?: number;
  style?: React.CSSProperties;
}> = ({ titre, texte, w = 440, k = 1, style }) => (
  <div
    style={{
      width: w,
      borderRadius: 30 * k,
      background: "rgba(42,42,42,.96)",
      padding: 22 * k,
      boxSizing: "border-box",
      fontFamily: FONT,
      boxShadow: "0 20px 60px rgba(0,0,0,.5)",
      ...style,
    }}
  >
    <div style={{ display: "flex", alignItems: "center", gap: 12 * k }}>
      <Logo size={40 * k} />
      <div
        style={{
          fontSize: 22 * k,
          fontWeight: 600,
          color: C.muted,
          letterSpacing: 1,
        }}
      >
        VOTRE COMMERCE
      </div>
      <div style={{ marginLeft: "auto", fontSize: 20 * k, color: C.faint }}>
        maintenant
      </div>
    </div>
    <div
      style={{
        marginTop: 12 * k,
        fontSize: 32 * k,
        fontWeight: 700,
        color: C.text,
      }}
    >
      {titre}
    </div>
    <div
      style={{
        marginTop: 4 * k,
        fontSize: 26 * k,
        color: "#cfcfcf",
        lineHeight: 1.3,
      }}
    >
      {texte}
    </div>
  </div>
);

/** Écran verrouillé (fond + heure). */
export const Verrouille: React.FC<{ children?: React.ReactNode }> = ({
  children,
}) => (
  <AbsoluteFill
    style={{
      background:
        "radial-gradient(120% 80% at 50% 0%, #0c3a1f 0%, #050505 70%)",
      alignItems: "center",
    }}
  >
    <div
      style={{
        marginTop: 120,
        fontSize: 130,
        fontWeight: 600,
        color: C.text,
        letterSpacing: -4,
      }}
    >
      10:42
    </div>
    <div style={{ fontSize: 28, color: C.muted }}>samedi</div>
    {children}
  </AbsoluteFill>
);
