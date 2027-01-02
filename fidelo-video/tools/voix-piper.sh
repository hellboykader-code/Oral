#!/usr/bin/env bash
# Voix off LOCALE et gratuite (Piper, voix féminine « siwis », licence CC-BY 4.0 :
# usage commercial autorisé avec attribution — dataset SIWIS, Univ. d'Édimbourg).
# Alternative à tools/voix.sh (Azure Vivienne) quand la clé Azure n'est pas dispo.
# Prérequis : pip install piper-tts ; modèle fr_FR-siwis-medium.onnx(+.json)
# (huggingface.co/rhasspy/piper-voices, fr/fr_FR/siwis/medium) dans $PIPER_DIR.
set -euo pipefail
cd "$(dirname "$0")/.."
PIPER_DIR=${PIPER_DIR:-/tmp/piper}
MODELE="$PIPER_DIR/fr_FR-siwis-medium.onnx"
mkdir -p public/voix
GEN="export const VOIX: Record<string, number> = {"
dire () { # $1 = id de scène, $2 = texte
  echo "$2" | piper -m "$MODELE" --length-scale "${3:-0.9}" --sentence-silence 0.25 -f "/tmp/voix-$1.wav" 2>/dev/null
  ffmpeg -loglevel error -y -i "/tmp/voix-$1.wav" \
    -af "highpass=f=70,acompressor=threshold=-20dB:ratio=3:attack=5:release=80,loudnorm=I=-16:TP=-1.5" \
    -ar 44100 -c:a libmp3lame -b:a 160k "public/voix/$1.mp3"
  d=$(ffprobe -v error -show_entries format=duration -of csv=p=0 "public/voix/$1.mp3")
  echo "$1 : $d s"
  GEN="$GEN \"$1\": $d,"
}
dire Crochet "Ce client… vous ne le reverrez jamais."
dire Probleme "Boulangerie, café, coiffeur, épicerie : partout, la même histoire. Sa carte papier ? Perdue. Et en face, on lui donne une raison de revenir." 0.86
dire Intro "Avec Fidelo, chaque passage devient un retour."
dire NfcInscription "Un nouveau client ? Il approche son téléphone du badge : sa carte est créée. Sans application."
dire NfcPoint "À chaque achat, approchez votre badge de son téléphone : plus un point. Puis, le badge retourne sous le comptoir." 0.86
dire Cadeau "À dix points, son cadeau l'attend. Alors, il revient."
dire MessageStock "Il vous reste du stock ? En un message, tous vos clients sont prévenus."
dire Proximite "Il passe près de votre boutique ? Il reçoit votre message, automatiquement."
dire AvisGoogle "Et vos clients fidèles parlent de vous sur Google."
dire Offre "Fidelo : gratuit jusqu'à vingt clients, sans carte bancaire. Rendez-vous sur fidelo point site."
echo "$GEN };" > src/voix.gen.ts
echo "OK → src/voix.gen.ts"
