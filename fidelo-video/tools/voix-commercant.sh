#!/usr/bin/env bash
# Voix off de la vidéo « Pourquoi Fidelo pour votre commerce » (Piper local,
# voix « siwis », CC-BY 4.0). Pistes dans public/voix2/, durées dans
# src/commercant/voix.gen.ts. Même principe que tools/voix-piper.sh.
set -euo pipefail
cd "$(dirname "$0")/.."
PIPER_DIR=${PIPER_DIR:-/tmp/piper}
MODELE="$PIPER_DIR/fr_FR-siwis-medium.onnx"
mkdir -p public/voix2 src/commercant
GEN="export const VOIX2: Record<string, number> = {"
dire () { # $1 = id de scène, $2 = texte, $3 = vitesse
  echo "$2" | piper -m "$MODELE" --length-scale "${3:-0.9}" --sentence-silence 0.25 -f "/tmp/voix2-$1.wav" 2>/dev/null
  ffmpeg -loglevel error -y -i "/tmp/voix2-$1.wav" \
    -af "highpass=f=70,acompressor=threshold=-20dB:ratio=3:attack=5:release=80,loudnorm=I=-16:TP=-1.5" \
    -ar 44100 -c:a libmp3lame -b:a 160k "public/voix2/$1.mp3"
  d=$(ffprobe -v error -show_entries format=duration -of csv=p=0 "public/voix2/$1.mp3")
  echo "$1 : $d s"
  GEN="$GEN \"$1\": $d,"
}
dire CAccroche "Vous, vous servez vos clients. Fidelo, lui, les fait revenir."
dire CHabitue "Un client de passage, c'est bien. Un habitué qui revient chaque semaine, c'est ce qui fait vivre un commerce." 0.88
dire CPoints "Chaque achat lui rapporte un point. Au bout, un cadeau que vous choisissez. Alors, il revient." 0.88
dire CRelance "Un habitué ne vient plus depuis un mois ? Fidelo lui envoie un message, avec un petit cadeau. Tout seul." 0.88
dire CAvis "Après chaque passage, sa carte l'invite à laisser un avis Google. Plus de fidèles, plus d'avis." 0.88
dire CBilan "Et chaque mois, votre bilan arrive par e-mail : passages, nouveaux clients, clients revenus." 0.88
dire CSimple "Vos clients n'ont aucune application à installer. Pas de commission sur vos ventes. Un QR code sur le comptoir suffit." 0.88
dire CKit "Téléchargez l'application Fidelo, et recevez votre badge et votre carte de comptoir. Dix-neuf euros, livraison offerte." 0.88
dire COffre "Fidelo : gratuit jusqu'à vingt clients. Rendez-vous sur fidelo point site." 0.88
echo "$GEN };" > src/commercant/voix.gen.ts
echo "OK → src/commercant/voix.gen.ts"
