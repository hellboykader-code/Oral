# Fidelo — vidéo publicitaire (Remotion)

Pub verticale 9:16 (Reels / TikTok / Stories), ~29 s, design « Cash » de l'app :
crochet → problème → solution (4 écrans de l'app) → offre « Gratuit jusqu'à 20 clients ».

```bash
npm install
mkdir -p public/sfx && for s in whoosh ding mouse-click page-turn switch; do \
  curl -sfL -o public/sfx/$s.wav https://remotion.media/$s.wav; done
python3 tools/musique.py public/musique.wav 53.737 11 45.667  # musique (durée, entrée Fidelo, offre en s)
./tools/voix.sh                               # voix off Vivienne (clé Azure requise)
npm run dev                                   # Remotion Studio
npx remotion render FideloPub out/fidelo-pub-9x16.mp4 --crf=20
```

- `src/theme.ts` : couleurs, police Outfit (locale, `public/fonts/`), easings.
- `src/scenes/` : `Hook`, `Probleme`, `Solution`, `Offre` (chacune aussi en composition seule).
- `src/FideloPub.tsx` : enchaînement + transitions.
