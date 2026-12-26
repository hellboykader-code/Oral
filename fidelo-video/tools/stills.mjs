// Rend plusieurs images de contrôle avec un seul bundle : node tools/stills.mjs 70 110 ...
import { bundle } from "@remotion/bundler";
import { renderStill, selectComposition } from "@remotion/renderer";
import path from "node:path";
import fs from "node:fs";
const serveUrl = await bundle({ entryPoint: path.resolve("src/index.ts") });
const chromiumOptions = { gl: "swangle" };
const composition = await selectComposition({ serveUrl, id: process.env.COMP || "FideloPub", chromiumOptions });
fs.mkdirSync("out/st", { recursive: true });
for (const f of process.argv.slice(2).map(Number)) {
  await renderStill({ serveUrl, composition, frame: f, scale: 0.25, chromiumOptions,
    output: `out/st/${String(f).padStart(4, "0")}.png` });
  console.log("ok", f);
}
