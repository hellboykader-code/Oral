#!/usr/bin/env bash
# Télécharge et prépare les plans réels (Mixkit, licence « videoFree » =
# usage publicitaire autorisé ; vérifiée sur chaque page d'article).
# Les fichiers ne sont pas versionnés (pas de redistribution brute du stock).
set -euo pipefail
cd "$(dirname "$0")/.."
RAW=${RAW:-/tmp/fidelo-raw}; mkdir -p "$RAW" public/clips
conv() { # id debut duree [decalage_x]
  local i=$1 ss=$2 d=$3 xo=${4:-0.5} w vf
  [ -s "$RAW/$i.mp4" ] || curl -sSfL "https://assets.mixkit.co/videos/$i/$i-1080.mp4" -o "$RAW/$i.mp4"
  w=$(ffprobe -v error -select_streams v -show_entries stream=width -of csv=p=0 "$RAW/$i.mp4")
  if [ "$w" = 1920 ]; then vf="scale=-2:1920,crop=1080:1920:(iw-1080)*$xo:0"; else vf="scale=1080:1920"; fi
  ffmpeg -loglevel error -y -ss "$ss" -t "$d" -i "$RAW/$i.mp4" -vf "$vf,fps=30" -an \
    -c:v libx264 -crf 24 -preset medium -pix_fmt yuv420p -movflags +faststart "public/clips/$i.mp4"
  echo "clips/$i.mp4"
}
conv 982 1 6        # passants avec sacs de courses
conv 4350 2 7       # terrasse de café, nuit
conv 42467 5 4      # boulanger qui pétrit
conv 3574 1 4       # barista, lait / expresso
conv 43232 2 4      # coiffeur-barbier
conv 4653 0 4       # primeur (tomates)
conv 41222 1 8 0.45 # deux amies au comptoir d'un café
conv 41856 0 7.5 0.6 # barista à la machine
conv 43270 0 7.5    # femme qui regarde son téléphone
conv 40746 0 8      # ville la nuit
conv 41174 0 7.2    # homme souriant avec son téléphone
conv 813 0 9        # bar à café
# vidéo n° 3 (FideloFidele) — licence relevée le 26/12 : data-license="videoFree"
# sur la page de chaque plan ; écarter tout ce qui porte « videoRestricted ».
conv 43248 0.2 7 0.42   # la cliente au café
conv 43385 1.2 6.8 0.55 # la même cliente, le soir, sur son téléphone
conv 43394 0 8.4        # la même cliente, chez elle
conv 3082 2.9 5 0.24    # croissant partagé en deux
conv 3429 0 8 0.75      # rue au crépuscule
conv 4663 0 7.5 0.5     # gâteau d'anniversaire
conv 43702 0 9 0.5      # jeune plante rempotée
