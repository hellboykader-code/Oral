/* Fidelo — jetons du design « Cash » (identiques à l'app mobile). */
import { loadFont } from "@remotion/fonts";
import { Easing, interpolate, staticFile } from "remotion";

export const C = {
  bg: "#000000",
  surface: "#1b1b1b",
  card: "#111111",
  text: "#ffffff",
  muted: "#8b8b8b",
  faint: "#5a5a5a",
  line: "#1c1c1c",
  track: "#2a2a2a",
  accent: "#00d64f",
  danger: "#ff5a4f",
  paper: "#f1e7d3",
};

export const FONT = "Outfit";

const POIDS: [string, string][] = [
  ["400", "Outfit_400Regular.ttf"],
  ["500", "Outfit_500Medium.ttf"],
  ["600", "Outfit_600SemiBold.ttf"],
  ["700", "Outfit_700Bold.ttf"],
  ["800", "Outfit_800ExtraBold.ttf"],
];

export const fontsPrets = Promise.all(
  POIDS.map(([weight, file]) =>
    loadFont({ family: FONT, url: staticFile(`fonts/${file}`), weight }),
  ),
);

export const EASE_OUT = Easing.bezier(0.16, 1, 0.3, 1);
export const EASE_IN = Easing.bezier(0.7, 0, 0.84, 0);
export const EASE_IN_OUT = Easing.bezier(0.65, 0, 0.35, 1);
export const SPRING = Easing.spring({ damping: 200 });
export const BOUNCE = Easing.spring({ damping: 12, stiffness: 140 });

/** interpolate() borné des deux côtés, easing de sortie par défaut. */
export const ip = (
  frame: number,
  input: number[],
  output: number[],
  easing: (t: number) => number = EASE_OUT,
) =>
  interpolate(frame, input, output, {
    extrapolateLeft: "clamp",
    extrapolateRight: "clamp",
    easing,
  });
