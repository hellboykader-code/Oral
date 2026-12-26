---
name: free-voice
description: Generate FREE high-quality AI voiceovers (Google Gemini TTS, 30 voices, French and ~24 languages) — use whenever the user asks for a voiceover, voix off, narration, TTS, "صوت", or to add a voice to a video (Remotion etc.).
---

# free-voice — voix off gratuite Gemini TTS

Script : `voice.py` dans ce dossier (bibliothèque standard Python, aucun pip).

## Clé
`voice.py` lit `GEMINI_API_KEY`, sinon `key.txt` (ce dossier), sinon laisse le
proxy cloud injecter le « Network secret » de `generativelanguage.googleapis.com`
(en-tête `x-goog-api-key`). **Ne jamais afficher, imprimer, journaliser ni committer
la clé.** Vérifier avec `python3 voice.py --check` (n'affiche jamais la clé).
Si la clé manque : demander au propriétaire de l'ajouter (Network secret ci-dessus,
ou une clé gratuite sur aistudio.google.com → « Create API key »).

## Utilisation
```bash
V=<ce dossier>/voice.py
python3 $V "Texte à dire." -o sortie.mp3 --voice Kore
python3 $V --batch lignes.txt --outdir public/voix --format mp3 --json durees.json
python3 $V --voices            # 30 voix (Kore/Aoede/Sulafat = femmes ; Charon/Puck/Orus = hommes)
```
- `lignes.txt` : une ligne `id|texte` par phrase (une par scène de vidéo).
- `--style "…"` : consigne de ton en clair (défaut : voix off de pub française,
  chaleureuse, dynamique). Le texte peut contenir des pauses naturelles (« … »).
- Quota gratuit limité (requêtes/minute et /jour) : le script réessaie seul sur 429.
- Sortie PCM 24 kHz mono → .wav (stdlib) ; .mp3 via ffmpeg s'il existe.

## Pour une vidéo Remotion
1. Écrire les phrases (une par scène) dans `lignes.txt`, générer en `--batch` avec `--json`.
2. Caler chaque scène sur la durée de sa phrase (+ ~0,4 s) ; `<Audio>` dans un
   `<Sequence from=…>` ; baisser la musique sous la voix (~0.2).
3. Proposer 2-3 voix au propriétaire (courts extraits) avant le rendu final.
4. Je ne peux pas écouter : vérifier au moins la durée et la forme d'onde, et
   demander l'avis de l'utilisateur.
