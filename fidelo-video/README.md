# Fidelo — vidéo publicitaire (Remotion)

Pub verticale 9:16 (Reels / TikTok / Stories), ~58 s, style « cinématique » :
vrais plans de commerces et de clients, **vraies captures de l'app** dans un
téléphone 3D, texte cinétique mot par mot, light leaks aux coupes, voix off + musique.

Crochet → problème → Fidelo → 5 avantages (badge NFC d'inscription, badge NFC de
points, message groupé « stock », message de proximité, avis Google sans
contrepartie) → offre « Gratuit jusqu'à 20 clients ».

```bash
npm install
mkdir -p public/sfx && for s in whoosh ding mouse-click page-turn switch; do \
  curl -sfL -o public/sfx/$s.wav https://remotion.media/$s.wav; done
./tools/clips.sh                 # plans réels Mixkit (licence « videoFree », pub autorisée)
python3 tools/musique.py public/musique.wav 59.833 14.133 52.5  # durée, entrée Fidelo, offre (s)
# voix off : skill free-voice (Gemini TTS, voix « Sulafat ») sur out/voixg/texte.txt,
#   puis découpe en public/voix/<scène>.mp3 + src/voix.gen.ts (durées)
./tools/voix-piper.sh            # repli : voix locale Piper « siwis » (CC-BY 4.0)
# ou ./tools/voix.sh             # voix Azure « Vivienne » (clé Azure requise)
npm run dev                      # Remotion Studio
npx remotion render FideloPub out/fidelo-pub-9x16.mp4 --crf=20
node tools/stills.mjs 70 600 1500   # images de contrôle (out/st/)
```

- `src/cine.tsx` : `Plan` (vidéo + Ken Burns + étalonnage), `Tel3D` (téléphone 3D
  avec écrans réels), `Mots` (texte cinétique), `Badge`, `Notification`, `LightLeak`.
- `public/ecrans/` : captures réelles (app commerçant + carte client).
- `src/scenes/` : une scène par avantage (chacune aussi en composition seule).
- `src/FideloPub.tsx` : enchaînement, fondus / light leaks, calage voix + musique.
- `src/fidele/FideloFidele.tsx` : vidéo n° 3 « La fidélité qui se cultive » (43 s),
  une cliente du premier croissant au retour. Une seule narration
  (`public/voix3/narration.mp3`), plans calés en secondes sur la voix.
  Rendu : `npx remotion render FideloFidele out/fidelo-fidele-9x16.mp4 --gl=swangle`.
- Light leaks = WebGL : rendu logiciel `swangle` (voir `remotion.config.ts`).

Crédits : vidéos Mixkit (licence gratuite) ; voix « siwis » — SIWIS French Speech
Synthesis Database, University of Edinburgh (CC-BY 4.0) via Piper.
