#!/usr/bin/env python3
"""free-voice — voix off GRATUITE et de haute qualité via Google Gemini TTS.

Bibliothèque standard Python uniquement (aucun pip install).

Clé API (jamais affichée ni journalisée), cherchée dans cet ordre :
  1. variable d'environnement GEMINI_API_KEY (ou GOOGLE_API_KEY)
  2. fichier key.txt à côté de ce script
  3. sinon : en-tête factice — dans un environnement cloud Claude Code, le proxy
     injecte la vraie clé si un « Network secret » est enregistré pour
     generativelanguage.googleapis.com (en-tête x-goog-api-key).

Exemples :
  voice.py "Bonjour et bienvenue." -o bonjour.wav
  voice.py "Bonjour" -o bonjour.mp3 --voice Charon --style "Voix chaude et posée, ton de pub"
  voice.py --batch lignes.txt --outdir public/voix --format mp3   # lignes « id|texte »
  voice.py --voices        # liste des voix
  voice.py --check         # teste la clé (sans l'afficher)
"""
import argparse
import base64
import json
import os
import shutil
import subprocess
import sys
import time
import urllib.error
import urllib.request
import wave

ICI = os.path.dirname(os.path.abspath(__file__))
API = "https://generativelanguage.googleapis.com/v1beta/models/{m}:generateContent"
# du meilleur rapport qualité/gratuité au repli ; surchargeable par --model / FREE_VOICE_MODEL
MODELES = [
    "gemini-2.5-flash-preview-tts",
    "gemini-2.5-flash-tts",
    "gemini-2.5-pro-preview-tts",
]
VOIX = {
    # nom : caractère (doc Gemini). Toutes parlent français (et ~24 langues).
    "Kore": "femme, ferme et claire", "Aoede": "femme, aérée, naturelle",
    "Leda": "femme, jeune", "Callirrhoe": "femme, détendue",
    "Autonoe": "femme, lumineuse", "Despina": "femme, douce",
    "Erinome": "femme, nette", "Laomedeia": "femme, enjouée",
    "Achernar": "femme, douce", "Gacrux": "femme, mûre",
    "Pulcherrima": "femme, directe", "Vindemiatrix": "femme, posée",
    "Sulafat": "femme, chaleureuse", "Zephyr": "femme, vive",
    "Puck": "homme, enjoué", "Charon": "homme, informatif, grave",
    "Fenrir": "homme, énergique", "Orus": "homme, ferme",
    "Enceladus": "homme, soufflé", "Iapetus": "homme, clair",
    "Umbriel": "homme, décontracté", "Algieba": "homme, doux",
    "Algenib": "homme, rocailleux", "Rasalgethi": "homme, informatif",
    "Alnilam": "homme, assuré", "Schedar": "homme, égal",
    "Achird": "homme, amical", "Zubenelgenubi": "homme, décontracté",
    "Sadachbia": "homme, vivant", "Sadaltager": "homme, savant",
}
STYLE_DEFAUT = (
    "Voix off de publicité française, naturelle, chaleureuse et convaincante, "
    "rythme dynamique mais posé, articulation claire, aucun accent étranger."
)


def cle():
    for var in ("GEMINI_API_KEY", "GOOGLE_API_KEY"):
        if os.environ.get(var, "").strip():
            return os.environ[var].strip()
    f = os.path.join(ICI, "key.txt")
    if os.path.isfile(f):
        k = open(f, encoding="utf-8").read().strip()
        if k:
            return k
    return "proxy-injected"  # remplacée par le proxy cloud si un secret existe


def appel(modele, corps, k):
    req = urllib.request.Request(
        API.format(m=modele),
        data=json.dumps(corps).encode(),
        headers={"Content-Type": "application/json", "x-goog-api-key": k},
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=180) as r:
        return json.load(r)


def erreur_lisible(e):
    try:
        msg = json.loads(e.read().decode()).get("error", {}).get("message", "")
    except Exception:  # noqa: BLE001
        msg = ""
    k = cle()
    if k and k != "proxy-injected":
        msg = msg.replace(k, "•••")  # ne jamais divulguer la clé
    return f"HTTP {e.code} {msg[:300]}"


def synthese(texte, voix="Kore", style=STYLE_DEFAUT, modele=None, essais=4):
    """Renvoie l'audio PCM 16 bits mono 24 kHz (bytes)."""
    k = cle()
    prompt = f"{style.strip()}\nLis exactement ce texte :\n{texte.strip()}" if style else texte
    corps = {
        "contents": [{"parts": [{"text": prompt}]}],
        "generationConfig": {
            "responseModalities": ["AUDIO"],
            "speechConfig": {"voiceConfig": {"prebuiltVoiceConfig": {"voiceName": voix}}},
        },
    }
    modeles = [modele] if modele else (
        [os.environ["FREE_VOICE_MODEL"]] if os.environ.get("FREE_VOICE_MODEL") else MODELES)
    derniere = "aucun modèle essayé"
    for m in modeles:
        for i in range(essais):
            try:
                rep = appel(m, corps, k)
                parts = rep["candidates"][0]["content"]["parts"]
                data = next(p["inlineData"]["data"] for p in parts if "inlineData" in p)
                return base64.b64decode(data)
            except urllib.error.HTTPError as e:
                derniere = f"{m}: {erreur_lisible(e)}"
                if e.code == 404:
                    break  # modèle inconnu → modèle suivant
                if e.code in (429, 500, 503) and i < essais - 1:
                    time.sleep(min(60, 8 * (i + 1)))  # quota gratuit / surcharge
                    continue
                if e.code in (400, 401, 403):
                    raise SystemExit(f"Clé refusée ou requête invalide — {derniere}")
                break
            except (KeyError, IndexError, StopIteration):
                derniere = f"{m}: réponse sans audio"
                time.sleep(3)
    raise SystemExit(f"Échec de la synthèse — {derniere}")


def ecrire(pcm, sortie, debit=24000):
    os.makedirs(os.path.dirname(os.path.abspath(sortie)), exist_ok=True)
    ext = os.path.splitext(sortie)[1].lower()
    wav = sortie if ext == ".wav" else sortie + ".tmp.wav"
    with wave.open(wav, "wb") as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(debit)
        w.writeframes(pcm)
    if ext != ".wav":
        if not shutil.which("ffmpeg"):
            os.replace(wav, os.path.splitext(sortie)[0] + ".wav")
            print("ffmpeg absent : fichier gardé en .wav", file=sys.stderr)
            return os.path.splitext(sortie)[0] + ".wav"
        subprocess.run(
            ["ffmpeg", "-loglevel", "error", "-y", "-i", wav, "-af",
             "loudnorm=I=-16:TP=-1.5", "-ar", "44100", "-b:a", "192k", sortie],
            check=True)
        os.remove(wav)
    return sortie


def duree(pcm, debit=24000):
    return len(pcm) / 2 / debit


def main():
    ap = argparse.ArgumentParser(description="Voix off gratuite Gemini TTS")
    ap.add_argument("texte", nargs="?", help="texte à dire")
    ap.add_argument("-o", "--out", default="voix.wav", help="fichier .wav ou .mp3")
    ap.add_argument("--voice", default=os.environ.get("FREE_VOICE_VOICE", "Kore"))
    ap.add_argument("--style", default=STYLE_DEFAUT, help="consigne de ton (en clair)")
    ap.add_argument("--model", default=None)
    ap.add_argument("--batch", help="fichier de lignes « id|texte » (une par ligne)")
    ap.add_argument("--outdir", default=".", help="dossier de sortie en mode --batch")
    ap.add_argument("--format", default="mp3", choices=["mp3", "wav"])
    ap.add_argument("--json", help="en --batch : écrit {id: durée_s} dans ce fichier")
    ap.add_argument("--voices", action="store_true", help="liste les voix")
    ap.add_argument("--check", action="store_true", help="teste la clé")
    a = ap.parse_args()

    if a.voices:
        for n, d in VOIX.items():
            print(f"{n:15} {d}")
        return
    if a.check:
        pcm = synthese("Test.", a.voice, "", a.model)
        print(f"OK — clé valide, audio reçu ({duree(pcm):.1f} s)")
        return
    if a.batch:
        durees = {}
        for ligne in open(a.batch, encoding="utf-8"):
            ligne = ligne.strip()
            if not ligne or ligne.startswith("#") or "|" not in ligne:
                continue
            ident, texte = (x.strip() for x in ligne.split("|", 1))
            pcm = synthese(texte, a.voice, a.style, a.model)
            f = ecrire(pcm, os.path.join(a.outdir, f"{ident}.{a.format}"))
            durees[ident] = round(duree(pcm), 3)
            print(f"{ident}: {durees[ident]} s → {f}")
            time.sleep(1)  # ménage le quota gratuit
        if a.json:
            json.dump(durees, open(a.json, "w"), indent=1)
        return
    if not a.texte:
        ap.error("donne un texte, --batch, --voices ou --check")
    pcm = synthese(a.texte, a.voice, a.style, a.model)
    print(f"{ecrire(pcm, a.out)} ({duree(pcm):.1f} s)")


if __name__ == "__main__":
    main()
