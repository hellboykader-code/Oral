"""Musique originale de la pub Fidelo (synthèse procédurale, libre de droits).

Partie A (0 → 10,67 s) : tension en la mineur (nappe grave, pulsation, arpège, montée).
Partie B (10,67 → 29,33 s) : « drop » positif en do majeur à 120 BPM (C–G–Am–F).
Usage : python3 tools/musique.py public/musique.wav
"""
import sys
import numpy as np
from scipy.signal import butter, fftconvolve, sosfilt
from scipy.io import wavfile

SR = 44100
# usage : musique.py sortie.wav [total_s drop_s offre_s] (voir src/FideloPub.tsx)
TOTAL = float(sys.argv[2]) if len(sys.argv) > 2 else 29.4
DROP = float(sys.argv[3]) if len(sys.argv) > 3 else 320 / 30  # entrée de Fidelo
OFFRE = float(sys.argv[4]) if len(sys.argv) > 4 else 670 / 30
rng = np.random.default_rng(7)
L = np.zeros(int(TOTAL * SR))
R = np.zeros_like(L)


def hz(n):  # n = numéro MIDI
    return 440.0 * 2 ** ((n - 69) / 12)


def place(sig, t, gain=1.0, pan=0.0):
    i = int(t * SR)
    if i >= len(L):
        return
    sig = sig[: len(L) - i] * gain
    L[i:i + len(sig)] += sig * np.sqrt(0.5 * (1 - pan))
    R[i:i + len(sig)] += sig * np.sqrt(0.5 * (1 + pan))


def tt(d):
    return np.arange(int(d * SR)) / SR


def filt(sig, kind, f):
    return sosfilt(butter(2, f, kind, fs=SR, output="sos"), sig)


def kick(d=0.45):
    t = tt(d)
    f = 45 + 110 * np.exp(-t * 32)
    ph = 2 * np.pi * np.cumsum(f) / SR
    return np.sin(ph) * np.exp(-t * 7) + 0.3 * np.exp(-t * 300) * rng.standard_normal(len(t)) * 0.2


def clap():
    t = tt(0.3)
    n = filt(rng.standard_normal(len(t)), "bandpass", [900, 3200])
    env = np.zeros_like(t)
    for o in (0, 0.012, 0.024):
        env += (t >= o) * np.exp(-np.maximum(t - o, 0) * (60 if o < 0.02 else 14))
    return n * env * 0.5


def hat(d=0.06):
    t = tt(d)
    return filt(rng.standard_normal(len(t)), "highpass", 7500) * np.exp(-t * 70)


def pluck(n, d=0.5, bright=1.0):
    t = tt(d)
    f0 = hz(n)
    s = np.zeros_like(t)
    for k in range(1, 14):
        if f0 * k > 12000:
            break
        s += np.sin(2 * np.pi * f0 * k * t) / k * np.exp(-t * (4 + k * 2.2 / bright))
    return s * (1 - np.exp(-t * 400))


def pad(notes, d, att=0.6, rel=0.8):
    t = tt(d)
    s = np.zeros_like(t)
    for n in notes:
        for det in (-0.08, 0.08):
            f0 = hz(n + det)
            for k in range(1, 8):
                s += np.sin(2 * np.pi * f0 * k * t + rng.random() * 6) / k ** 1.6
    env = np.minimum(1, t / att) * np.minimum(1, (d - t) / rel)
    return s * np.clip(env, 0, 1) / (len(notes) * 3)


def bass(n, d):
    t = tt(d)
    f0 = hz(n)
    s = np.sin(2 * np.pi * f0 * t) + 0.25 * np.sin(4 * np.pi * f0 * t)
    return s * np.minimum(1, t * 200) * np.exp(-t * 2.2)


def riser(d):
    t = tt(d)
    n = rng.standard_normal(len(t))
    out = np.zeros_like(t)
    seg = int(0.05 * SR)
    for i in range(0, len(t), seg):
        fc = 300 + 7000 * (i / len(t)) ** 2
        out[i:i + seg] = filt(n[i:i + seg], "bandpass", [fc * 0.7, fc * 1.3])
    return out * (t / d) ** 2 * 0.5


# ---------- Partie A : tension (la mineur) ----------
place(pad([45, 52, 60], DROP + 0.4, att=1.2, rel=0.5), 0, 0.55)
for b in np.arange(0.0, DROP - 0.6, 1.0):  # pulsation « cœur »
    place(kick(0.35), b, 0.55)
    place(kick(0.3), b + 0.22, 0.25)
arp = [57, 60, 64, 60, 57, 60, 64, 67, 53, 57, 60, 57, 55, 59, 62, 59]
start = 95 / 30
for i, t0 in enumerate(np.arange(start, DROP - 0.5, 0.25)):
    place(pluck(arp[i % len(arp)] + 12, 0.4, 0.8), t0, 0.16, pan=0.3 if i % 2 else -0.3)
for t0 in np.arange(start, DROP - 0.5, 0.5):
    place(hat(0.04), t0 + 0.25, 0.08)
place(riser(1.6), DROP - 1.6, 0.6)

# ---------- Partie B : drop (do majeur, 120 BPM) ----------
BEAT = 0.5
PROG = [(48, [60, 64, 67]), (43, [59, 62, 67]), (45, [57, 60, 64]), (41, [57, 60, 65])]
fin = TOTAL - 1.4
nbar = int((fin - DROP) / (4 * BEAT)) + 1
kicks = []
for bar in range(nbar):
    t_bar = DROP + bar * 4 * BEAT
    root, chord = PROG[bar % 4]
    if t_bar >= fin:
        break
    place(pad(chord, 4 * BEAT + 0.3, att=0.05, rel=0.3), t_bar, 0.35)
    for b in range(4):
        tb = t_bar + b * BEAT
        if tb >= fin:
            break
        place(kick(), tb, 0.9)
        kicks.append(tb)
        if b in (1, 3):
            place(clap(), tb, 0.55)
        place(hat(), tb + BEAT / 2, 0.22, pan=0.2)
        place(hat(0.03), tb + BEAT * 0.75, 0.08, pan=-0.2)
        # basse en croches décalées
        place(bass(root, 0.22), tb + BEAT / 2, 0.55)
        place(bass(root + 12 if b == 3 else root, 0.22), tb + BEAT * 0.75, 0.3)
    # accords plaqués syncopés
    for off in (0, 0.75, 1.5, 2.5, 3.25):
        to = t_bar + off * BEAT
        if to < fin:
            for n in chord:
                place(pluck(n + 12, 0.35, 1.4), to, 0.09, pan=0.15)
# accent sur l'offre et accord final
place(riser(1.2), OFFRE - 1.2, 0.35)
place(pad([48, 55, 60, 64, 67], TOTAL - fin + 0.1, att=0.02, rel=1.2), fin, 0.6)
place(kick(0.6), fin, 0.9)

# ---------- sidechain sur la partie B ----------
duck = np.ones_like(L)
for k in kicks:
    i = int(k * SR)
    seg = tt(0.25)
    duck[i:i + len(seg)] = np.minimum(duck[i:i + len(seg)], 0.45 + 0.55 * (seg / 0.25) ** 0.7)

# ---------- réverbe légère + master ----------
ir_t = tt(1.4)
ir = rng.standard_normal(len(ir_t)) * np.exp(-ir_t * 4)
ir = filt(ir, "lowpass", 5000)
ir /= np.sqrt(np.sum(ir ** 2))
out = []
for ch in (L, R):
    wet = fftconvolve(ch, ir)[: len(ch)]
    out.append((ch + 0.22 * wet) * duck ** 0.5)
mix = np.stack(out, axis=1)
mix = np.tanh(mix / np.max(np.abs(mix)) * 1.6) / np.tanh(1.6)
fade = np.minimum(1, (TOTAL - tt(TOTAL)) / 0.6)[: len(mix)]
mix *= fade[:, None] * 0.89
wavfile.write(sys.argv[1], SR, (mix * 32767).astype(np.int16))
print("ok", sys.argv[1], round(len(mix) / SR, 2), "s")
