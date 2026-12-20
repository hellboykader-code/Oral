#!/usr/bin/env bash
# Voix off « Vivienne » (Azure Speech, northeurope) — une piste par scène.
# La clé n'est JAMAIS dans ce dépôt : elle est injectée par le proxy de
# l'environnement (secret réseau sur northeurope.tts.speech.microsoft.com,
# en-tête Ocp-Apim-Subscription-Key). Ailleurs : export AZURE_SPEECH_KEY=...
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p public/voix
KEY="${AZURE_SPEECH_KEY:-proxy-injecte}"
URL="https://northeurope.tts.speech.microsoft.com/cognitiveservices/v1"
dire () { # $1 = fichier, $2 = SSML interne (prosodie incluse)
  curl -sf -X POST "$URL" \
    -H "Ocp-Apim-Subscription-Key: $KEY" \
    -H "Content-Type: application/ssml+xml" \
    -H "X-Microsoft-OutputFormat: audio-48khz-192kbitrate-mono-mp3" \
    -H "User-Agent: fidelo-video" \
    --data-binary "<speak version='1.0' xml:lang='fr-FR'><voice name='fr-FR-VivienneMultilingualNeural'>$2</voice></speak>" \
    -o "public/voix/$1.mp3"
  echo "$1 : $(ffprobe -v error -show_entries format=duration -of csv=p=0 public/voix/$1.mp3) s"
}
dire s1 "<prosody rate='-5%'>Ce client… <break time='250ms'/> vous ne le reverrez jamais.</prosody>"
dire s2 "Boulangerie, boucherie, restaurant : partout, la même histoire. Sa carte papier ? Perdue. <break time='200ms'/> Et en face, on lui donne une raison de revenir."
dire s3 "Avec Fidelo, chaque passage devient un retour. Vous scannez sa carte. Il gagne des points. Il revient pour son cadeau. Et ceux qui ne reviennent plus ? Vous les relancez."
dire s4 "Fidelo, c'est gratuit jusqu'à vingt clients, sans carte bancaire. Rendez-vous sur fidelo point site."
