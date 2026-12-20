#!/usr/bin/env bash
# Voix off « Vivienne » (Azure Speech, northeurope) — une piste par scène,
# nommée comme l'id de la scène (src/FideloPub.tsx), + src/voix.gen.ts (durées).
# La clé n'est JAMAIS dans ce dépôt : elle est injectée par le proxy de
# l'environnement (secret réseau sur northeurope.tts.speech.microsoft.com,
# en-tête Ocp-Apim-Subscription-Key). Ailleurs : export AZURE_SPEECH_KEY=...
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p public/voix
KEY="${AZURE_SPEECH_KEY:-proxy-injecte}"
URL="https://northeurope.tts.speech.microsoft.com/cognitiveservices/v1"
GEN="export const VOIX: Record<string, number> = {"
dire () { # $1 = id de scène, $2 = SSML interne
  code=$(curl -s -w '%{http_code}' -X POST "$URL" \
    -H "Ocp-Apim-Subscription-Key: $KEY" \
    -H "Content-Type: application/ssml+xml" \
    -H "X-Microsoft-OutputFormat: audio-48khz-192kbitrate-mono-mp3" \
    -H "User-Agent: fidelo-video" \
    --data-binary "<speak version='1.0' xml:lang='fr-FR'><voice name='fr-FR-VivienneMultilingualNeural'><prosody rate='+4%'>$2</prosody></voice></speak>" \
    -o "public/voix/$1.mp3")
  [ "$code" = 200 ] || { echo "Azure a répondu $code pour $1 (clé absente ou invalide ?)"; exit 1; }
  d=$(ffprobe -v error -show_entries format=duration -of csv=p=0 "public/voix/$1.mp3")
  echo "$1 : $d s"
  GEN="$GEN \"$1\": $d,"
}
dire Crochet "Ce client… <break time='300ms'/> vous ne le reverrez jamais."
dire Probleme "Boulangerie, boucherie, restaurant : partout pareil. Sa carte papier ? Perdue. <break time='200ms'/> Et en face, on lui donne une raison de revenir."
dire Intro "Avec Fidelo, chaque passage devient un retour."
dire NfcInscription "Un nouveau client ? Il approche son téléphone du badge : sa carte est créée. Sans application."
dire NfcPoint "À chaque achat, vous approchez votre badge de son téléphone : plus un point. Puis il retourne sous le comptoir."
dire Cadeau "À dix points, son cadeau l'attend. Alors, il revient."
dire MessageStock "Il vous reste de la marchandise ? En un message, tous vos clients sont prévenus."
dire Proximite "Il passe près de votre boutique ? Il reçoit automatiquement votre message."
dire AvisGoogle "Et vos clients fidèles parlent de vous sur Google."
dire Offre "Fidelo : gratuit jusqu'à vingt clients, sans carte bancaire. Rendez-vous sur fidelo point site."
echo "$GEN };" > src/voix.gen.ts
echo "OK → src/voix.gen.ts (ajustez les durées de scène si une voix dépasse)"
