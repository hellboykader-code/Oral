# Film 3D Fidelo (Reel 1080×1920, 41,5 s)

1. `npm i --no-save three@0.170` dans ce dossier, puis `python3 -m http.server 8123`.
2. Images : `node rendu.js 0 3`, `node rendu.js 1 3`, `node rendu.js 2 3` en parallèle (dossier `img/` à créer).
3. Son : `python3 mix.py` → `audio.wav`.
4. Assembler `img/%05d.jpg` (30 i/s) et `audio.wav` avec ffmpeg.

`film.js` = scènes et caméras, `objets.js` = personnages et décors, `sous.py` = sous-titres.
Offre affichée : premier mois offert, jusqu'à 20 clients, sans carte bancaire.
